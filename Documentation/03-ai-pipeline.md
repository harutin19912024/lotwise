# 03 — AI Pipeline

## The search flow
```
User message
     │
     ▼
[1] Gatekeeper (Claude Haiku — cheap, runs on EVERY query)
     │   • Is this a valid car search? (reject off-topic / abuse / injection)
     │   • Extract structured criteria (budget, body type, location, …)
     │   • Feasibility flag (e.g. "2024 Range Rover for $3k" → unrealistic)
     │
     ├─ invalid ───────▶ ask user to rephrase   (NO search run)
     ├─ unrealistic ───▶ explain + suggest alt.  (NO ranker run)
     │
     ▼ valid + realistic
[2] DB hard-filter (Postgres) — budget ceiling, body type, location, title
     │   → narrows millions of lots to a small candidate set
     │
     ▼
[3] Ranking (Claude Opus) — soft scoring + "why this fits" over candidates only
     │
     ▼
Results to user  →  conversational refinement ("cheaper", "less damage") re-ranks
```

## Why a separate cheap gatekeeper
- Runs on **every** request, so it must be cheap → **Claude Haiku**
  (`claude-haiku-4-5-20251001`).
- Protects the expensive ranker: **Opus** (`claude-opus-4-8`) only runs on
  queries that are valid AND realistic AND already narrowed to a shortlist.
- Catches two classes of waste:
  1. **Invalid / off-topic / abusive** input → reject cheaply.
  2. **Valid but financially unrealistic** → advise (a feature, not just a
     guard): "A 2024 Range Rover won't appear near $3k; for ~$3k you're looking
     at older sedans with repairable damage — want those instead?"

## Why DB filters before the LLM ranks
Don't make the LLM scan thousands of raw lots per query (slow + costly). The DB
does cheap **hard** filtering (budget ceiling, body, location); the LLM does the
**soft** ranking + explanation on the small candidate set. Keeps tokens bounded.

## Feasibility accuracy
The LLM's price intuition is a fast first filter, but back it with **real price
data** from indexed lots (e.g. median sale for body type / year range). LLM
flags instantly; our data makes the rejection trustworthy.

## Models
| Stage      | Model                        | Why                              |
|------------|------------------------------|----------------------------------|
| Gatekeeper | `claude-haiku-4-5-20251001`  | Fast + cheap, every query        |
| Ranking    | `claude-opus-4-8`            | Best reasoning on the shortlist  |
| Embeddings | TBD (provider choice open)   | Semantic search over lot text    |

> Always confirm current model ids / pricing via the `claude-api` skill before
> finalizing — don't hardcode from memory.

## Implementation status
- [x] Stage 1 gatekeeper/advisor — `ai/app/gatekeeper.py`. Now conversational:
      returns `status` (ready/needs_info/invalid) + clarifying `questions[]`.
- [x] **Deterministic price math** — `ai/app/candidates.py::price_stats`. Real
      DB prices decide feasibility (authoritative over the LLM); skips Opus when
      the cheapest real match exceeds budget. See D-011.
- [x] Stage 2 DB candidate fetch — `ai/app/candidates.py` (shared `build_filters`)
- [x] Stage 3 Opus ranking + explanations — `ai/app/ranker.py`
- [x] Conversational loop — stateless `conversation[]`; Alpine widget +
      Laravel `/advisor`. See D-010.
- [ ] Embeddings / semantic search (pgvector)
- [ ] Post-results refinement ("cheaper / closer") re-rank

## Feasibility accuracy — RESOLVED via math (D-011)
The LLM's price intuition proved unreliable (guessed a Highlander floor of ~$5k
when our real cheapest is $1.7k). So feasibility is now a plain SQL aggregate
(`price_stats`) over our own active lots — instant, free, and trustworthy. The
LLM handles language/ambiguity; the database handles money.
