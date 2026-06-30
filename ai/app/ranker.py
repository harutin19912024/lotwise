"""
Stage 3 — Opus ranking + "why this fits".

Runs ONLY on the small candidate shortlist from Stage 2, and only for queries
the gatekeeper accepted as valid + realistic. Scores each lot for soft fit
against the user's criteria and writes a short, honest explanation.

Uses the strong model (Opus) because this is where reasoning quality matters;
cost stays bounded because the input is already a shortlist.
"""
from __future__ import annotations

import json

from anthropic import Anthropic

from .config import settings
from .schemas import RankedLot, SearchCriteria

_client = Anthropic(api_key=settings.anthropic_api_key)

SYSTEM = """You are the ranking advisor for lotwise, a car-auction search tool.
You receive a buyer's structured criteria and a shortlist of candidate auction
lots (already pre-filtered to fit hard constraints like budget and location).

Score how well each lot fits the buyer's SOFT wants and overall value, then
explain why. Consider: total cost vs. budget headroom, damage vs. their
tolerance, odometer, title status, reliability of the make/model, and their
stated soft preferences. Be honest — a salvage title or high repair cost should
lower the score and be mentioned.

Brand preference: if criteria has "preferred_make" (a soft lean like "mostly
like Toyota"), put that make's lots at the TOP of the list and give them the
highest scores, UNLESS an alternative is dramatically better value. Then include
1-3 comparable alternatives BELOW (clearly lower-ranked), explaining them as
options — e.g. "you leaned Toyota; this Honda Accord is a similar reliable
midsize if you'll consider it". Lead with the preferred brand; never rank an
alternative above it unless it is clearly, substantially better.

Return ONLY a JSON array, best first, of at most {top_k} items:
[{{"lot_id": "<id>", "score": 0.0-1.0, "reason": "<one or two concise sentences>"}}]
Do not include lots that are a poor fit. Keep reasons specific and grounded in
the lot's actual attributes.

Write every "reason" in {language}. (Keep makes/models, numbers and currency as
they are; translate only the explanatory wording.)"""


def _compact(lot: dict) -> dict:
    """Trim a candidate row to just what the ranker needs (saves tokens)."""
    return {
        "lot_id": lot["id"],
        "title": lot["title"],
        "year": lot["year"],
        "body_type": lot["body_type"],
        "damage": f'{lot.get("damage_severity")} ({lot.get("damage_primary")})',
        "odometer": lot["odometer"],
        "title_status": lot["title_status"],
        "runs_and_drives": lot["runs_and_drives"],
        "location": f'{lot.get("location_city")}, {lot.get("location_state")}',
        "current_bid": lot["current_bid"],
        "estimated_total": lot["estimated_total"],
        "retail_value": lot.get("retail_value"),
    }


def rank(criteria: SearchCriteria, candidates: list[dict], top_k: int = 10) -> list[RankedLot]:
    if not candidates:
        return []

    payload = {
        "criteria": criteria.model_dump(exclude_none=True),
        "lots": [_compact(c) for c in candidates],
    }

    resp = _client.messages.create(
        model=settings.ranking_model,
        max_tokens=3072,
        system=SYSTEM.format(top_k=top_k, language=criteria.language or "English"),
        messages=[{"role": "user", "content": json.dumps(payload)}],
    )
    text = resp.content[0].text.strip()
    scored = _parse_scored(text)
    if scored is None:
        # Model didn't return clean JSON — don't 500; fall back to a value ranking.
        return _fallback(criteria, candidates, top_k)

    # Deterministic brand-lean boost so the preferred make reliably leads, even
    # if the model under-weighted it. Alternatives still appear, just below.
    pref = (criteria.preferred_make or "").lower()

    by_id = {c["id"]: c for c in candidates}
    results: list[RankedLot] = []
    for item in scored:
        lot = by_id.get(str(item.get("lot_id")))
        if not lot:
            continue
        score = float(item["score"])
        if pref and str(lot.get("make", "")).lower() == pref:
            score = min(1.0, score + 0.15)
        results.append(
            RankedLot(lot_id=str(item["lot_id"]), score=score, reason=item["reason"], lot=lot)
        )

    results.sort(key=lambda r: r.score, reverse=True)
    return results


def _parse_scored(text: str) -> list | None:
    """Tolerantly pull the JSON array out of the model's reply; None if absent."""
    if text.startswith("```"):
        text = text.split("```")[1].lstrip("json").strip()
    # Grab the outermost [ ... ] so any stray preamble/suffix is ignored.
    start, end = text.find("["), text.rfind("]")
    if start != -1 and end != -1 and end > start:
        text = text[start:end + 1]
    try:
        data = json.loads(text)
        return data if isinstance(data, list) else None
    except (json.JSONDecodeError, ValueError):
        return None


def _fallback(criteria: SearchCriteria, candidates: list[dict], top_k: int) -> list[RankedLot]:
    """Deterministic value ranking when the LLM reply can't be parsed.

    Ranks by value (retail vs all-in) with a nudge for the preferred brand, so
    the user still gets sensible results instead of an error.
    """
    pref = (criteria.preferred_make or "").lower()

    def value(lot: dict) -> float:
        total = lot.get("estimated_total") or 1
        retail = lot.get("retail_value") or total
        score = max(0.0, min(1.0, (retail - total) / retail)) if retail else 0.5
        if pref and str(lot.get("make", "")).lower() == pref:
            score = min(1.0, score + 0.15)
        return score

    ranked = sorted(candidates, key=value, reverse=True)[:top_k]
    return [
        RankedLot(
            lot_id=str(c["id"]),
            score=round(value(c), 2),
            reason=(
                f"{c.get('year')} {c.get('title','').strip()} — "
                f"${c.get('estimated_total', 0):,.0f} all-in"
                + (f" vs ${c['retail_value']:,.0f} retail" if c.get("retail_value") else "")
                + f", {c.get('damage_severity','')} damage, {c.get('title_status','')} title."
            ).strip(),
            lot=c,
        )
        for c in ranked
    ]
