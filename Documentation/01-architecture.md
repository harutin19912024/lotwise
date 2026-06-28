# 01 — Architecture

Two services + shared infrastructure (chosen stack: **Laravel API + separate
Python AI service**, see `05-decisions.md` D-002).

```
                         ┌────────────────────────────────────────┐
                         │                Browser                  │
                         └───────────────────┬────────────────────┘
                                             │
                ┌────────────────────────────▼─────────────────────────┐
                │  api/  — Laravel 13 (PHP 8.4)                         │
                │  • Web UI + public API (GraphQL/REST in front of DB)  │
                │  • Auth, users, saved searches                        │
                │  • Feed sync jobs (queue + scheduler):                │
                │      Copart/IAAI authorized feed ──▶ Postgres         │
                │  • Calls the AI service for /search                   │
                └───────┬───────────────────────────────────┬──────────┘
                        │                                   │
          ┌─────────────▼────────────┐         ┌────────────▼─────────────┐
          │  Postgres 16 + pgvector  │         │  ai/  — FastAPI (3.12)   │
          │  • active lots (rolling) │◀────────│  • gatekeeper (Haiku)    │
          │  • embeddings (semantic) │  reads  │  • intent extraction     │
          └──────────────────────────┘ candid. │  • ranking + explain     │
                                                │    (Opus)                │
          ┌──────────────────────────┐         │  • embeddings            │
          │  Redis — queues + cache  │         └──────────────────────────┘
          └──────────────────────────┘
```

## Service responsibilities

| Path   | Stack                | Owns                                    |
|--------|----------------------|-----------------------------------------|
| `api/` | Laravel 13 / PHP 8.4 | Web UI, public API, auth, **feed sync**  |
| `ai/`  | FastAPI / Python 3.12| Gatekeeper, intent, **ranking**, embeddings |

- **Laravel** = data plane. Its queue + scheduler are ideal for periodic feed
  syncing; it persists lots, serves the UI/API, and proxies search to `ai/`.
- **Python** = AI plane. Isolated so the ML layer scales/deploys independently.

## Storage strategy — rolling active index
We do **not** archive every car ever. We keep a **thin, rolling index of active
lots only** (auctions not yet ended); closed lots are pruned. This keeps the DB
bounded while enabling fast DB filtering, our own value-scoring, and semantic
search the upstream API can't provide. See `03-ai-pipeline.md`.

## Local ports (docker-compose)
| Service     | Container | Host  |
|-------------|-----------|-------|
| api (web)   | 8000      | 8080  |
| ai service  | 8001      | 8001  |
| postgres    | 5432      | 5433  |
| redis       | 6379      | 6380  |

Host ports are offset to avoid colliding with other local projects.
