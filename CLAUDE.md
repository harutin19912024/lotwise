# CLAUDE.md — lotwise

> **START HERE every session.** This file is auto-loaded. Before doing anything,
> read `Documentation/SESSION-HISTORY.md` (top entry = where we left off) and
> skim `Documentation/04-roadmap.md` for current phase/status.

## What lotwise is
Intent-first car-auction search. Users describe what they want in natural
language ("$8k total, reliable crossover, low damage, near Texas"); an AI advisor
finds, ranks, and explains the auction lots that best fit. Replaces dropdown
filtering with NL matching + ranking + "why this fits". Full context in
`Documentation/00-overview.md`.

## Architecture (see Documentation/01-architecture.md)
- `api/` — **Laravel 13 / PHP 8.4**: web UI, public API, auth, **feed sync**
  (queue + scheduler), persistence. The data plane.
- `ai/` — **FastAPI / Python 3.12**: gatekeeper → DB filter → ranking,
  embeddings. The AI plane.
- Infra: **Postgres 16 + pgvector**, **Redis**. Orchestrated by `docker-compose.yml`.

## AI pipeline (see Documentation/03-ai-pipeline.md)
1. **Gatekeeper** — Claude Haiku `claude-haiku-4-5-20251001`, runs on EVERY
   query: validate + extract criteria + feasibility flag. Cheap; protects the ranker.
2. **DB hard-filter** — Postgres narrows to a candidate set.
3. **Ranking** — Claude Opus `claude-opus-4-8`, soft scoring + explanations on
   the shortlist only.
> Confirm current Anthropic model ids/pricing via the `claude-api` skill before
> changing models — don't trust memory.

## Hard rules
- **Data source must be AUTHORIZED** (official Copart/IAAI feed or licensed
  aggregator). NEVER build on scraper-reseller APIs or self-scraping. The decider
  is "does this source have the right to give me this data?", not "am I paying?".
  See `Documentation/02-data-sourcing.md`. No native GraphQL exists upstream.
- Store a **rolling index of active lots only**, not a full archive.
- Keep `api/` and `ai/` concerns separate (data plane vs. AI plane).

## Working agreement
- Proceed autonomously; the user prefers not to be paused for routine permission.
- **Keep the docs current.** When you make a meaningful decision, append to
  `Documentation/05-decisions.md`. When you finish a working session, add a top
  entry to `Documentation/SESSION-HISTORY.md` (what changed · current state ·
  exact next step · blockers). Update `04-roadmap.md` checkboxes.

## Local ports
api 8080 · ai 8001 · postgres **5434** (host PG16 holds 5433) · redis 6380 ·
adminer 8082. Hostnames (after `deploy/apache/setup-vhosts.sh`): lotwise.local,
admin.lotwise.local.

## Quickstart
```bash
cp .env.example .env        # set ANTHROPIC_API_KEY
docker compose up -d --build
# AI docs: http://localhost:8001/docs   ·   API: http://localhost:8080
```

## Current status (high level — details in SESSION-HISTORY.md)
**Runs end-to-end on REAL synced data** (Session 10, 2026-06-28). 7 containers
(db, redis, api, ai, adminer, scheduler, worker). Mock retired. Data comes from
**auctionsapi.com** (paid reseller, eval token — D-016/D-020): a **synced local
mirror** (`lots:sync` + `scheduler`, ~2.4k lots) + **background on-demand top-up**
(`TopUpLots` queued job + `worker`). Full pipeline works: conversational gatekeeper
(asks a narrowing round) → DB filter (fuzzy make/model) → Opus rank; no-results
returns tap-to-search relaxations; storefront cards link to detail + real "bid"
link. Integration corrected per official Swagger (`/manufacturers/cars`,
`/models/{id}/cars`, `from_year/to_year`, body_type/drive IDs, `name=`, `model_id`,
`exclude_expired_auctions=1`). **Next:** fix $0-bid budget math, flip
`ACTIVE_ONLY=true`, larger sync, then Phase 3 pgvector embeddings. Still: upstream
data-rights are a reseller (business call); hostnames need one-time sudo
`deploy/apache/setup-vhosts.sh`.
