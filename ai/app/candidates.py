"""
Stage 2 — DB hard-filter.

Turns the gatekeeper's structured criteria into a cheap Postgres query that
narrows the rolling active-lots index down to a small candidate set. The
expensive LLM ranker (Stage 3) only ever sees this shortlist, keeping token
cost bounded (see Documentation/03-ai-pipeline.md).
"""
import re
import psycopg
from psycopg.rows import dict_row

from .config import settings
from .schemas import SearchCriteria

# Ordinal severity so "max_damage" can filter to "this bad or better".
DAMAGE_RANK = {"none": 0, "minor": 1, "moderate": 2, "severe": 3}

# The gatekeeper may emit free-text damage words; map them onto our scale.
DAMAGE_ALIASES = {
    "low": "minor", "light": "minor", "slight": "minor", "cosmetic": "minor",
    "medium": "moderate", "mid": "moderate", "average": "moderate",
    "high": "severe", "heavy": "severe", "major": "severe",
}

# Full US state name -> USPS abbreviation (DB stores 2-letter codes).
US_STATES = {
    "alabama": "AL", "alaska": "AK", "arizona": "AZ", "arkansas": "AR",
    "california": "CA", "colorado": "CO", "connecticut": "CT", "delaware": "DE",
    "florida": "FL", "georgia": "GA", "hawaii": "HI", "idaho": "ID",
    "illinois": "IL", "indiana": "IN", "iowa": "IA", "kansas": "KS",
    "kentucky": "KY", "louisiana": "LA", "maine": "ME", "maryland": "MD",
    "massachusetts": "MA", "michigan": "MI", "minnesota": "MN", "mississippi": "MS",
    "missouri": "MO", "montana": "MT", "nebraska": "NE", "nevada": "NV",
    "new hampshire": "NH", "new jersey": "NJ", "new mexico": "NM", "new york": "NY",
    "north carolina": "NC", "north dakota": "ND", "ohio": "OH", "oklahoma": "OK",
    "oregon": "OR", "pennsylvania": "PA", "rhode island": "RI",
    "south carolina": "SC", "south dakota": "SD", "tennessee": "TN", "texas": "TX",
    "utah": "UT", "vermont": "VT", "virginia": "VA", "washington": "WA",
    "west virginia": "WV", "wisconsin": "WI", "wyoming": "WY",
}

# Body type is fuzzy — "SUV" and "crossover" overlap heavily and the gatekeeper
# guesses one or the other. Treat them as one family so a body-type filter never
# silently excludes the obvious matches.
BODY_FAMILIES = {
    "suv": ["suv", "crossover"],
    "crossover": ["crossover", "suv"],
}


TOTAL_EXPR = "(current_bid + estimated_fees + COALESCE(estimated_repair, 0))"


def build_filters(criteria: SearchCriteria, *, include_budget: bool = True) -> tuple[str, dict]:
    """Build the shared WHERE clause + params from criteria.

    `include_budget=False` drops the budget ceiling — used by the price math so
    we can report the real cheapest price for the vehicle the user asked for.
    """
    # Rolling active index (D-004). Relaxed in eval because the eval API token
    # returns mostly historical lots; a live authorized feed keeps this on.
    clauses = ["auction_ends_at > now()"] if settings.active_only else ["1=1"]
    params: dict = {}

    if include_budget and criteria.budget_total:
        clauses.append(f"{TOTAL_EXPR} <= %(budget)s")
        params["budget"] = criteria.budget_total

    # Body type is fuzzy; only hard-filter on it when no exact make+model is
    # given, and treat SUV/crossover as one family.
    if criteria.body_type and not (criteria.make and criteria.model):
        bt = criteria.body_type.lower()
        params["body_types"] = BODY_FAMILIES.get(bt, [bt])
        clauses.append("lower(body_type) = ANY(%(body_types)s)")

    if criteria.make:
        clauses.append("lower(make) = %(make)s")
        params["make"] = criteria.make.lower()

    if criteria.model:
        # Fuzzy model match: ignore spaces/hyphens/case so "CH-R", "C-HR" and
        # "chr" all match, and "RAV4" matches the feed's "RAV 4".
        clauses.append(
            "regexp_replace(lower(model), '[^a-z0-9]', '', 'g') = %(model_norm)s"
        )
        params["model_norm"] = re.sub(r"[^a-z0-9]", "", criteria.model.lower())

    if criteria.year_min:
        clauses.append("year >= %(year_min)s")
        params["year_min"] = criteria.year_min

    if criteria.year_max:
        clauses.append("year <= %(year_max)s")
        params["year_max"] = criteria.year_max

    if criteria.location:
        loc = criteria.location.strip().lower()
        # Match either the city/state text or a resolved state abbreviation, so
        # "Texas", "TX", and "Houston" all work.
        abbrev = US_STATES.get(loc)
        if abbrev:
            clauses.append(
                "(location_state = %(loc_abbr)s "
                "OR location_city ILIKE %(loc_like)s "
                "OR location_state ILIKE %(loc_like)s)"
            )
            params["loc_abbr"] = abbrev
        else:
            clauses.append(
                "(location_city ILIKE %(loc_like)s "
                "OR location_state ILIKE %(loc_like)s)"
            )
        params["loc_like"] = f"%{criteria.location}%"

    if criteria.drive:
        d = criteria.drive.lower()
        # 4x4 / 4wd / awd are commonly conflated as "all/four-wheel drive".
        if d in ("4x4", "4wd", "awd", "4 wheel drive", "four wheel drive", "all wheel drive"):
            params["drives"] = ["4wd", "4x4", "awd"]
            clauses.append("lower(drive) = ANY(%(drives)s)")
        else:
            params["drive"] = d
            clauses.append("lower(drive) = %(drive)s")

    if criteria.must_run_and_drive:
        clauses.append("runs_and_drives = true")

    if criteria.max_damage:
        md = criteria.max_damage.lower()
        rank = DAMAGE_RANK.get(md)
        if rank is None:
            rank = DAMAGE_RANK.get(DAMAGE_ALIASES.get(md, ""))
        if rank is not None:
            params["dmg"] = [k for k, v in DAMAGE_RANK.items() if v <= rank]
            clauses.append("damage_severity = ANY(%(dmg)s)")

    return " AND ".join(clauses), params


def price_stats(criteria: SearchCriteria) -> dict:
    """Deterministic price math for the requested vehicle, ignoring budget.

    Lets us judge feasibility from REAL data (cheapest/median all-in for that
    make/model/body/etc.) WITHOUT spending any ranking tokens. Returns
    {n, min_total, median_total, max_total}.
    """
    where, params = build_filters(criteria, include_budget=False)
    sql = f"""
        SELECT COUNT(*) AS n,
               MIN({TOTAL_EXPR}) AS min_total,
               PERCENTILE_CONT(0.5) WITHIN GROUP (ORDER BY {TOTAL_EXPR}) AS median_total,
               MAX({TOTAL_EXPR}) AS max_total
        FROM lots
        WHERE {where}
    """
    with psycopg.connect(settings.database_url, row_factory=dict_row) as conn:
        with conn.cursor() as cur:
            cur.execute(sql, params)
            row = cur.fetchone() or {}
    return {
        "n": int(row.get("n") or 0),
        "min_total": float(row["min_total"]) if row.get("min_total") is not None else None,
        "median_total": float(row["median_total"]) if row.get("median_total") is not None else None,
        "max_total": float(row["max_total"]) if row.get("max_total") is not None else None,
    }


def inventory_facts() -> str:
    """A compact, real snapshot of active inventory to ground advisory answers."""
    with psycopg.connect(settings.database_url, row_factory=dict_row) as conn:
        with conn.cursor() as cur:
            cur.execute(
                f"""SELECT location_state s, COUNT(*) c, AVG({TOTAL_EXPR}) a
                    FROM lots
                    WHERE auction_ends_at > now() AND location_state IS NOT NULL
                    GROUP BY 1 ORDER BY 2 DESC LIMIT 6"""
            )
            states = cur.fetchall()
            cur.execute(
                """SELECT body_type b, COUNT(*) c FROM lots
                   WHERE auction_ends_at > now() GROUP BY 1 ORDER BY 2 DESC"""
            )
            bodies = cur.fetchall()

    states_str = ", ".join(
        f"{r['s']} ({r['c']} lots, avg ${float(r['a']):,.0f})" for r in states
    )
    bodies_str = ", ".join(f"{r['b']} {r['c']}" for r in bodies)
    return f"Active inventory by state: {states_str}. By body type: {bodies_str}."


def fetch_candidates(criteria: SearchCriteria, limit: int = 40) -> list[dict]:
    """Return active lots matching the hard constraints, cheapest-total first."""
    where, params = build_filters(criteria, include_budget=True)
    sql = f"""
        SELECT id, source, lot_number, title, make, model, year, body_type, trim,
               drive, damage_primary, damage_severity, odometer, title_status,
               runs_and_drives, location_city, location_state,
               current_bid, estimated_fees, estimated_repair, retail_value,
               buy_now_price, photo_urls, auction_ends_at,
               (current_bid + estimated_fees + COALESCE(estimated_repair, 0))
                   AS estimated_total
        FROM lots
        WHERE {where}
        ORDER BY estimated_total ASC
        LIMIT %(limit)s
    """
    params["limit"] = limit

    # TODO: pool connections instead of connecting per request.
    with psycopg.connect(settings.database_url, row_factory=dict_row) as conn:
        with conn.cursor() as cur:
            cur.execute(sql, params)
            rows = cur.fetchall()

    # Normalize types that don't JSON-serialize cleanly (Decimal, datetime).
    for r in rows:
        for k in ("current_bid", "estimated_fees", "estimated_repair",
                  "retail_value", "buy_now_price", "estimated_total"):
            if r.get(k) is not None:
                r[k] = float(r[k])
        if r.get("auction_ends_at") is not None:
            r["auction_ends_at"] = r["auction_ends_at"].isoformat()
        r["id"] = str(r["id"])
    return rows
