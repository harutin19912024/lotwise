# 04 — Roadmap

Phased build plan. Update checkboxes as work lands; mirror big status changes
into `SESSION-HISTORY.md`.

## Phase 0 — Foundation  ✅ (done 2026-06-26)
- [x] Project folder `lotwise/`
- [x] Stack chosen: Laravel API + separate Python AI service
- [x] Laravel 13 app scaffolded in `api/`
- [x] FastAPI AI service skeleton in `ai/` (gatekeeper implemented)
- [x] docker-compose (postgres+pgvector, redis, api, ai)
- [x] Documentation + CLAUDE.md + session history

## Phase 1 — Data foundation
- [ ] **Resolve data source** — secure an authorized Copart/IAAI feed or
      licensed aggregator (see `02-data-sourcing.md`). BLOCKS real data.
- [ ] Determine feed type: bulk active-lots pull vs. per-VIN lookups
- [x] `lots` schema (Laravel migration): make, model, year, body_type, damage,
      odometer, title, location, price, fees, photo URLs, source, ends_at (2026-06-27)
- [x] Feed sync job (scheduler): upsert lots, prune ended ones — `AuctionSyncService`
      + `lots:sync` command + `scheduler` container (2026-06-28, D-019). Source is
      auctionsapi (eval/paid reseller) pending an authorized feed.
- [x] Seed/mock data so AI + UI can be built before the feed contract lands
      (`LotFactory` + `LotSeeder`, 123 lots incl. hand-tuned demo lots) (2026-06-27)

## Phase 2 — AI search end-to-end
- [x] Stage 2: DB candidate fetch from criteria (Postgres hard-filter)
      (`ai/app/candidates.py`, 2026-06-27)
- [x] Stage 3: Opus ranking + "why this fits" explanations
      (`ai/app/ranker.py`, 2026-06-27)
- [~] Budget math: lot + fees + repair (transport still TODO)
- [x] Real-price-backed feasibility — deterministic `price_stats` SQL is
      authoritative over LLM intuition; skips Opus when infeasible (2026-06-27)
- [x] Laravel `/search` endpoint → proxies to AI service
      (`SearchController`, `routes/api.php`, 2026-06-27)

## Phase 3 — Semantic + conversational
- [ ] Embeddings over lot descriptions (pgvector) — NEXT. Use a small LOCAL
      embedding model (the high-value "small local AI"; not a local chat-LLM).
- [ ] Hybrid search (hard filter + semantic)
- [x] Conversational advisor: clarifying questions + chips, stateless
      multi-turn, then search (gatekeeper `status`/`questions` + Alpine widget +
      `/advisor` endpoint, 2026-06-27)
- [ ] Post-results refinement ("cheaper", "less damage", "closer") re-rank

## Phase 4 — Product
- [x] Web UI — storefront (grid + filters + NL AI search) on `lotwise.local`,
      admin panel on `admin.lotwise.local`, Blade+Tailwind (2026-06-27)
- [x] Subdomain architecture: storefront / `api.`/v1 / `admin.` (+ Adminer) (2026-06-27)
- [x] Admin auth (separate guard, login, `is_admin` gate) + dashboard charts (2026-06-27)
- [ ] Saved searches + alerts (auth scaffolding now exists)
- [ ] Optional GraphQL layer in front of our own DB
- [ ] Cost/latency observability on AI calls
- [ ] Admin settings made functional (feed provider, sync schedule, model caps)

## Known open questions
1. Which authorized data provider? (decides everything downstream)
2. Feed shape: bulk vs. per-lookup?
3. Embeddings provider for semantic search?
4. Repair-cost estimation source for budget math?
