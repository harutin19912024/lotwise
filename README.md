# lotwise

AI-assisted car auction search. Instead of forcing users to filter auction
inventory (Copart / IAAI) by `make + model + year + trim`, lotwise lets them
describe what they actually care about in natural language:

> "I have $8,000 total including fees, I want a reliable family crossover,
> low damage, runs and drives, near Texas"

…and an AI advisor finds, ranks, and explains the lots that best fit — including
realistic budget math (lot price + fees + transport + repair estimate).

---

## Architecture

Two services + shared infrastructure:

```
                         ┌────────────────────────────────────────┐
                         │                Browser                  │
                         └───────────────────┬────────────────────┘
                                             │
                ┌────────────────────────────▼─────────────────────────┐
                │  api/  — Laravel (PHP 8.4)                            │
                │  • Web UI + public API (GraphQL/REST in front of DB)  │
                │  • Auth, users, saved searches                        │
                │  • Feed sync jobs (queue + scheduler):                │
                │      Copart/IAAI authorized feed ──▶ Postgres         │
                │  • Calls the AI service for search                    │
                └───────┬───────────────────────────────────┬──────────┘
                        │                                   │
          ┌─────────────▼────────────┐         ┌────────────▼─────────────┐
          │  Postgres 16 + pgvector  │         │  ai/  — Python (FastAPI) │
          │  • active lots (rolling) │◀────────│  • gatekeeper (Haiku)    │
          │  • embeddings for        │  reads  │  • intent extraction     │
          │    semantic search       │ candid. │  • ranking + explain     │
          └──────────────────────────┘         │    (Opus)                │
                                                │  • embeddings            │
          ┌──────────────────────────┐         └──────────────────────────┘
          │  Redis — queues + cache  │
          └──────────────────────────┘
```

### Why two services
- **Laravel** owns the data plane: feed sync, persistence, auth, the public
  API. Its queue + scheduler are a natural fit for periodic feed syncing.
- **Python (FastAPI)** owns the AI plane: cheap gatekeeping, intent parsing,
  ranking, and embeddings. Isolated so the ML layer can scale and deploy
  independently of the web app.

---

## The search pipeline

```
User message
     │
     ▼
[1] Gatekeeper (Claude Haiku — cheap, runs on every query)
     │   • Is this a valid car search? (reject off-topic / abuse)
     │   • Extract structured criteria (budget, body type, location, …)
     │   • Feasibility flag (e.g. "2024 Range Rover for $3k" → unrealistic)
     │
     ├─ invalid ───────▶ ask user to rephrase (no search run)
     ├─ unrealistic ───▶ explain + suggest adjusting criteria
     │
     ▼ valid
[2] DB hard-filter (Postgres) — budget ceiling, body type, location, title
     │   → narrows millions of lots to a small candidate set
     │
     ▼
[3] Ranking (Claude Opus) — soft scoring + "why this fits" explanations
     │   over the candidate set only (keeps token cost bounded)
     │
     ▼
Results to user
```

**Cost control:** the cheap Haiku gatekeeper protects the expensive Opus
ranking — Opus only runs on queries that are valid and worth ranking.

**Storage strategy:** we keep a **thin, rolling index of *active* lots only**
(auctions not yet ended), not a permanent archive of every car. Old rows are
pruned as auctions close. This keeps the DB bounded while giving us fast
filtering + our own value-scoring + semantic search that the upstream API can't
do.

---

## Data sourcing — IMPORTANT

The AI layer is 100% ours and clean. The **data source** is the one place that
must be legitimate:

- ✅ **Use** an *authorized* source: a Copart/IAAI official partner/integration
  data feed, or a properly **licensed** aggregator.
- ⚠️ **Avoid** scraper-based reseller "APIs" — paying them does **not** grant
  you rights to the data; the supply is fragile and ToS-gray.
- The decider isn't "am I paying?" — it's **"does this source have the right to
  give me this data?"** Always ask a provider: *authorized/licensed, or scraped?*

Neither Copart nor IAAI offers a native GraphQL API — upstream access is
REST/JSON or bulk feeds. Any GraphQL lotwise exposes lives in front of *our own*
DB, not theirs.

---

## Services

| Path   | Stack                | Responsibility                         |
|--------|----------------------|----------------------------------------|
| `api/` | Laravel 13 / PHP 8.4 | Web UI, public API, auth, feed sync     |
| `ai/`  | FastAPI / Python 3.12| Gatekeeper, intent, ranking, embeddings |

Infra: Postgres 16 + pgvector, Redis.

## Getting started

```bash
cp .env.example .env          # set ANTHROPIC_API_KEY etc.
docker compose up -d --build
```

- API:        http://localhost:8080
- AI service: http://localhost:8001  (docs at /docs)

## AI models

| Stage       | Model                          | Why                         |
|-------------|--------------------------------|-----------------------------|
| Gatekeeper  | `claude-haiku-4-5-20251001`    | Fast + cheap, every query   |
| Ranking     | `claude-opus-4-8`              | Best reasoning on shortlist |
| Embeddings  | (TBD — see ai/ for provider)   | Semantic search over lots   |
