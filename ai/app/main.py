"""
lotwise AI service — FastAPI.

Owns the AI plane: gatekeeper/advisor, intent extraction, ranking, embeddings.
The Laravel API calls /search; this service gatekeeps (Stage 1), asks clarifying
questions when needed, runs a DETERMINISTIC price check against our own data,
then ranks the candidates with the strong model (Stage 3).
See Documentation/03-ai-pipeline.md.

Division of labour:
  • The LLM (Haiku) handles language + ambiguity ("which Range Rover?").
  • PLAIN MATH over our DB handles price/feasibility — the LLM's price intuition
    is unreliable (it guessed a Highlander floor of $5k when ours is $1.7k), and
    the math costs zero ranking tokens.
"""
from fastapi import FastAPI

from .advisor_help import run_advisor_help
from .candidates import fetch_candidates, price_stats
from .config import settings
from .gatekeeper import run_gatekeeper
from .ranker import rank
from .topup import topup
from .schemas import (
    AdviseRequest,
    AdviseResponse,
    ClarifyQuestion,
    SearchCriteria,
    SearchRequest,
    SearchResponse,
)

app = FastAPI(title="lotwise AI service", version="0.3.0")


@app.get("/health")
def health() -> dict:
    return {"status": "ok"}


@app.post("/advise", response_model=AdviseResponse)
def advise(req: AdviseRequest) -> AdviseResponse:
    """Explain/recommend an answer to a clarifying question (no search)."""
    return run_advisor_help(req.conversation, req.question, req.topic, req.lots)


def _query_label(c: SearchCriteria) -> str:
    """Human, self-contained restatement of a criteria set (for a relax chip)."""
    parts: list[str] = []
    if c.make:
        parts.append(c.make)
    if c.model:
        parts.append(c.model)
    elif c.body_type:
        parts.append(c.body_type)
    if c.year_min or c.year_max:
        parts.append(f"{c.year_min or ''}-{c.year_max or ''}".strip("-"))
    if c.drive:
        parts.append(c.drive)
    if c.budget_total:
        parts.append(f"up to ${c.budget_total:,}")
    if c.max_damage:
        parts.append(f"{c.max_damage} damage")
    if c.location:
        parts.append(f"near {c.location}")
    return ", ".join(parts) or "any car"


def _no_results(criteria: SearchCriteria) -> SearchResponse:
    """Instead of a dead end: relax one constraint at a time, count what's really
    available, and offer the variants that DO have lots as tap-to-search chips.

    Counts run against what _search_and_rank already topped up (no extra API call,
    so this stays fast)."""
    variants: list[SearchCriteria] = []
    if criteria.budget_total:
        b2 = int(round(criteria.budget_total * 1.8 / 500) * 500)
        variants.append(criteria.model_copy(update={"budget_total": b2}))
    if criteria.year_min or criteria.year_max:
        variants.append(criteria.model_copy(update={"year_min": None, "year_max": None}))
    if criteria.max_damage and criteria.max_damage.lower() != "severe":
        variants.append(criteria.model_copy(update={"max_damage": None}))
    if criteria.drive:
        variants.append(criteria.model_copy(update={"drive": None}))
    if criteria.model:
        variants.append(criteria.model_copy(update={"model": None}))
    # Broadest fallback on the same make: make (or body) + a generous budget.
    variants.append(criteria.model_copy(update={
        "model": None, "year_min": None, "year_max": None, "max_damage": None, "drive": None,
        "budget_total": (criteria.budget_total * 2) if criteria.budget_total else None,
    }))
    # Drop the make too — same body style, generous budget (a real alternative).
    if criteria.make and criteria.body_type:
        variants.append(criteria.model_copy(update={
            "make": None, "preferred_make": None, "model": None,
            "year_min": None, "year_max": None, "max_damage": None, "drive": None,
            "budget_total": (criteria.budget_total * 2) if criteria.budget_total else None,
        }))

    seen: set[str] = set()
    options: list[str] = []
    for v in variants:
        label = _query_label(v)
        if label in seen:
            continue
        seen.add(label)
        n = len(fetch_candidates(v))
        if n > 0:
            options.append(f"{label} ({n} found)")
        if len(options) >= 4:
            break

    if not options:
        return SearchResponse(
            accepted=True, status="ready", criteria=criteria,
            user_message="I couldn't find that even in the live source. Try a "
            "different make, a higher budget, or wider years.",
            results=[],
        )

    return SearchResponse(
        accepted=False, status="needs_info", criteria=criteria,
        user_message="No exact match for that — but here's what IS available. Tap one to search:",
        questions=[ClarifyQuestion(key="relax", prompt="Closest options:", options=options)],
    )


def _search_and_rank(criteria: SearchCriteria) -> SearchResponse:
    """Stage 2 (DB hard-filter) + Stage 3 (Opus ranking).

    Cache-through: if the local DB yields too few matches, ask the data plane to
    top up from the source API on demand, then re-query.
    """
    candidates = fetch_candidates(criteria)

    # Cache-through: only hit the (slow) source API when local matches are thin,
    # so warm/common queries stay fast. The cache grows with demand; the data
    # plane throttles repeats.
    if len(candidates) < settings.topup_threshold:
        topup(criteria)                       # best-effort; grows the DB cache
        candidates = fetch_candidates(criteria)

    if not candidates:
        return _no_results(criteria)          # suggest relaxations, don't dead-end

    results = rank(criteria, candidates)
    return SearchResponse(accepted=True, status="ready", criteria=criteria, results=results)


def _budget_advice(criteria: SearchCriteria, stats: dict) -> SearchResponse:
    """Infeasible by REAL data: advise with concrete numbers, spend no tokens."""
    cheapest = stats["min_total"]
    median = stats["median_total"] or cheapest
    chips = sorted({f"${round(cheapest / 500) * 500:,.0f}", f"${round(median / 500) * 500:,.0f}"})
    return SearchResponse(
        accepted=False, status="needs_info",
        user_message=(
            f"The cheapest match we actually have is about ${cheapest:,.0f} all-in "
            f"(typically ${median:,.0f}). Your ${criteria.budget_total:,} budget is "
            f"below that — raise it, or change the vehicle?"
        ),
        criteria=criteria,
        questions=[ClarifyQuestion(
            key="budget_total",
            prompt="Adjust your budget?",
            options=chips + ["Change the vehicle"],
        )],
    )


def _default_questions(crit: SearchCriteria) -> list[ClarifyQuestion]:
    """Standard narrowing questions, skipping fields the buyer already gave."""
    qs = [ClarifyQuestion(
        key="preferred_make", prompt="Any brand preference?",
        options=["Toyota", "Honda", "Ford", "Chevrolet", "No preference"],
    )]
    if not (crit.year_min or crit.year_max):
        qs.append(ClarifyQuestion(
            key="year", prompt="How new?",
            options=["2018 or newer", "2014–2018", "2010–2014", "Any year"],
        ))
    if not crit.max_damage:
        qs.append(ClarifyQuestion(
            key="max_damage", prompt="Damage tolerance?",
            options=["None / minor", "Moderate is OK", "Any"],
        ))
    if not crit.location:
        qs.append(ClarifyQuestion(
            key="location", prompt="Any preferred state? (transport cost)",
            options=["Near me", "Texas", "California", "Florida", "Anywhere"],
        ))
    return qs[:3]


@app.post("/search", response_model=SearchResponse)
def search(req: SearchRequest) -> SearchResponse:
    turns = req.turns()
    # Stage 1 — cheap gatekeeper/advisor (runs on every turn).
    gate = run_gatekeeper(turns)
    crit = gate.criteria

    # Off-topic / abusive: reject cheaply.
    if not gate.is_valid_car_search:
        return SearchResponse(
            accepted=False, status="invalid",
            user_message=gate.user_message
            or "Could you describe the car you're looking for?",
            criteria=crit,
        )

    # Deterministic narrowing on a BROAD opening query (the model often skips
    # asking). On the first turn with no make/model named, ask one round — unless
    # this is a direct pick (e.g. a "relax" suggestion chip), which just searches.
    if len(turns) == 1 and not req.direct and not (crit.make or crit.preferred_make or crit.model):
        # Canned English chips for English queries; for other languages use the
        # gatekeeper's own in-language questions (it already ran), so we never
        # show English chips to a non-English buyer.
        english = not crit.language or crit.language.lower().startswith("english")
        return SearchResponse(
            accepted=False, status="needs_info",
            user_message=("A couple quick questions to narrow it down:" if english
                          else (gate.user_message or "")),
            criteria=crit,
            questions=_default_questions(crit) if english else (gate.questions or _default_questions(crit)),
        )

    # Deterministic price math — AUTHORITATIVE over the LLM's feasibility guess.
    # Whenever we have a budget and a concrete-enough vehicle, judge feasibility
    # from real prices instead of trusting the model (and skip Opus if hopeless).
    if crit.budget_total and (crit.make or crit.body_type):
        stats = price_stats(crit)
        if stats["n"] > 0:
            if stats["min_total"] and stats["min_total"] > crit.budget_total:
                return _budget_advice(crit, stats)
            # Affordable matches exist → search, even if the LLM cried "unrealistic".
            return _search_and_rank(crit)
        # stats["n"] == 0 → that exact vehicle isn't in inventory; fall through.

    # Otherwise honour the advisor's conversational decision (ambiguous/vague).
    if gate.status in ("needs_info", "invalid"):
        return SearchResponse(
            accepted=False, status="needs_info",
            user_message=gate.user_message,
            criteria=crit,
            questions=gate.questions,
        )

    # Ready: enough to search.
    return _search_and_rank(crit)
