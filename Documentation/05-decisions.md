# 05 — Decision Log

Append-only record of choices and *why*. Newest at the bottom.

## D-001 — Product is intent-first, not filter-first
**2026-06-26.** lotwise's differentiation is natural-language search + AI ranking
+ "why this fits", replacing manual dropdown filtering. This is the whole reason
the product exists; everything serves it.

## D-002 — Stack: Laravel API + separate Python AI service
**2026-06-26.** Chosen by user over single-stack options.
- Laravel (data plane): web/API, auth, feed sync via queue + scheduler.
- Python/FastAPI (AI plane): gatekeeper, intent, ranking, embeddings — isolated
  so the ML layer scales/deploys independently.
- Postgres 16 + **pgvector** for semantic search; Redis for queues/cache.
Matches the user's existing Laravel + Docker experience while keeping AI separate.

## D-003 — Data source must be AUTHORIZED, not just paid for
**2026-06-26.** Use only an official Copart/IAAI partner feed or a licensed
aggregator. Reject scraper-reseller "APIs" even if paid — paying them does not
grant rights to the data. Decider: "does this source have the right to give me
this data?" See `02-data-sourcing.md`. (No native GraphQL exists upstream; any
GraphQL is in front of our own DB.)

## D-004 — Rolling active-lots index, not a full archive
**2026-06-26.** Store only active lots (auction not ended); prune closed ones.
Keeps DB bounded while enabling fast DB filtering, our own value-scoring, and
semantic search the upstream API can't do.

## D-005 — Cheap gatekeeper protects the expensive ranker
**2026-06-26.** Every query hits a cheap Haiku gatekeeper (validate + extract
criteria + feasibility flag). Only valid, realistic, shortlisted queries reach
the Opus ranker. The "unrealistic budget" advice is a feature, not just a guard.

## D-006 — Postgres host port moved 5433 → 5434
**2026-06-27.** Host already runs a system PostgreSQL 16 cluster on
127.0.0.1:5433. To avoid the collision, lotwise's docker db publishes on **5434**
(internal still 5432). Updated docker-compose + api/.env. In-container the app
uses host `db`; from the host, Postgres is at localhost:5434.

## D-007 — Adminer (not phpMyAdmin) for DB UI
**2026-06-27.** phpMyAdmin only speaks MySQL/MariaDB; our DB is Postgres. Use
**Adminer** (image `adminer:5`, host port 8082, default server `db`) as the
database admin UI. pgAdmin is the heavier alternative if a richer UI is needed.

## D-008 — Three subdomains via host Apache reverse proxy
**2026-06-27.** Clean separation by hostname, all served by ONE Laravel container
via subdomain routing (`config/lotwise.php` + `bootstrap/app.php`):
- `lotwise.local` → **storefront** (public car grid + filters + NL AI search)
- `api.lotwise.local/v1/` → **versioned JSON API**
- `admin.lotwise.local` → **admin panel**; `/adminer` proxied to Adminer (8082)
Apache `mod_proxy` vhosts live in `deploy/apache/` (3 confs + `setup-vhosts.sh`,
which also adds the `api.lotwise.local` hosts entry). Requires one-time sudo.
Laravel matches the Host ignoring port, so `*.lotwise.local:8080` also works
pre-proxy. Frontend = Blade + Tailwind (CDN), no build step.

## D-010 — Conversational advisor (clarifying questions) instead of one-shot
**2026-06-27.** The gatekeeper now returns a `status` (`ready` / `needs_info` /
`invalid`) and, when ambiguous/vague/infeasible, a list of `questions` (each with
suggested option chips). The browser accumulates the Q&A **statelessly** (sends
the whole `conversation[]` each turn) until `ready`, then we filter + rank.
Storefront hero is an Alpine.js widget; Laravel `POST /advisor` proxies JSON to
the AI. Example: "Range Rover" → asks which model + budget before searching.
The widget supports **batch answering**: the gatekeeper asks 2-3 complementary
questions at once (budget/year/body/damage/location), the user toggles chips
across all of them (multi-select) + optional free text, then **"Continue"**
submits everything as one turn. Loading shows a spinner + cycling status text
("Checking available cars…", "Ranking the best fits…").

## D-011 — Feasibility from DETERMINISTIC math, not LLM intuition
**2026-06-27.** The LLM's price guesses are unreliable (it claimed a Highlander
floor of ~$5k; our real cheapest is $1.7k). So feasibility is decided by a plain
SQL query over our own lots (`price_stats`: min/median/max all-in for the exact
vehicle, budget excluded), and this MATH is authoritative over the model's guess.
If the cheapest real match exceeds budget → advise with real numbers and **skip
the Opus ranker entirely** (no wasted tokens). Runs before Stage 3.
All-in = current_bid + fees + repair (transport still TODO).

## D-014 — Schema mirrors Copart fields; member export ≠ data license
**2026-06-27.** User found Copart's member CSV "Export" (896-row sample in
`Documentation/LotSearchresults__2026 June 27.csv`) and the `cs.copart.com` image
CDN, and asked why we don't just use them. Decision: **we do not** — the export &
CDN are member conveniences under Copart's ToU (no bulk extraction / no powering
a commercial service / no redistribution; images are licensed). Access ≠ rights
(reaffirms D-003). BUT we aligned our `lots` schema + `LotFactory` to the export's
real columns (engine "2.0L 4", cylinders, title_code vocab, ACTUAL/NOT ACTUAL/
EXEMPT, sale_name yard, AutoGrade, sale_color, announcements, etc.) so the
authorized feed is a near drop-in. Added admin **"Feed fields"** page documenting
every datum + its CSV source. Official authorized routes recorded in
`02-data-sourcing.md`: Copart `helpWithLicensing` + partner API; IAA
`b2b-portal.iaai.com`.

## D-020 — Corrected AuctionAPI integration (per official Swagger docs) + background jobs
**2026-06-28.** Support shared the full docs, revealing we'd been calling the API
wrong (silently-ignored filters):
- Endpoints: **`/manufacturers/cars`** (all ~424 makes; we used `/manufacturers`
  → only 3) and **`/models/{manufacturer_id}/cars`** (model ids; we used a query
  param → 404). `AuctionApiClient::manufacturerId()` fixed; added `modelId()`.
- Params: **`from_year`/`to_year`** (not year_from/to); **`body_type`** is an
  integer ID (SUV=5, sedan=1…) not a name; **`drive_wheel`** ID (all=3); budget →
  `bid_price_to`; **`name=`** searches the title (e.g. C-HR); **`model_id`** for
  precise model. All applied in `TopUpLots` + sync.
- **`exclude_expired_auctions=1`** → ACTIVE inventory (fixes the "historical data"
  problem); added to `syncAll()` and top-up. Once data flows, `ACTIVE_ONLY` can
  go back true.
- **Background processing** (user request): on-demand top-up is now a queued
  **`TopUpLots`** job dispatched off the request path (search returns instantly);
  new **`worker`** compose service runs `queue:work`. Fuzzy model match in
  `candidates.py` (CH-R↔C-HR, RAV4↔RAV 4).
- Correct Toyota C-HR query: `/cars?manufacturer_id=140&name=C-HR&exclude_expired_auctions=1`.
- ⚠️ Implemented but UNVERIFIED live — eval token is rate-limited (429) from
  debugging; validate once it cools down.

## D-019 — Synced local mirror (feed sync job + scheduler) + on-demand fallback
**2026-06-28.** AuctionAPI support confirmed we may **bulk-collect all cars into
our DB** (paid 100€ plan, limit increasable), rate limit **2–3 req/sec**, and they
have **no GraphQL** ("maybe later"). So the architecture flips from on-demand-only
to a **synced local mirror** (the rolling index, D-004), with the on-demand
top-up kept as a gap-filler.
- `AuctionSyncService::pull()` paginates `/cars` (per_page 50, the API caps it),
  upserts via `AuctionApiMapper`, throttled 500ms (~2 req/sec). `syncAll()` =
  bulk; `syncRecent(minutes)` uses `/cars?minutes=N` for incremental; `prune()`
  drops ended lots (opt-in).
- Command `php artisan lots:sync [--recent=N] [--max-pages=M] [--prune]`.
- Scheduled in `routes/console.php`: incremental every 30 min, full sweep daily
  03:00 — run by a new **`scheduler`** compose service (`php artisan schedule:work`).
- Admin "API source → Sync now" routed through the service.
- Make→id resolution now scans `/cars` (the eval `/manufacturers` lists only 3),
  so make-filtered fetches actually work (Toyota=140, Honda=56, …).
- Verified: bulk sync grew the DB to 332 lots / 34 makes, throttled.
- Eval note: keep `ACTIVE_ONLY=false` (eval data historical); on the live plan,
  set it true + enable `--prune`.

## D-018 — Ask a narrowing round; real-data storefront (mock retired, eval)
**2026-06-27.** Two fixes from user feedback ("no question was asked"; "only DB
data, want API data"):
- **Deterministic narrowing** (`ai/app/main.py::_default_questions`): on a broad
  FIRST turn with no make/model, always ask 2-3 questions (brand, year, damage,
  location) — the Haiku gatekeeper was skipping it. Also added `drive` (4x4/AWD)
  to criteria + a lenient DB filter.
- **Top-up now fires for any specific query** (not just <5 local), and maps our
  body taxonomy to the API's (`crossover`→`suv`) so it stops missing matches.
- **Mock retired** (user choice): deleted the 123 mock lots; `DatabaseSeeder` no
  longer seeds them. Storefront now runs on REAL on-demand API data (cache grows
  with searches). Labels updated off "mock".
- **`active_only` toggle** (config `lotwise.active_only` / AI `settings.active_only`,
  default FALSE in eval): the eval API token returns mostly HISTORICAL lots, so
  the rolling-active rule (D-004) would hide them. Off for eval; a live authorized
  feed sets it true. Caveat: prices show low because many historical lots have
  current_bid=$0.

## D-017 — Cache-through: on-demand top-up on a DB miss (lean DB)
**2026-06-27.** We do NOT mirror the whole catalogue. The DB is a cache that
grows with demand: when a search yields < 5 local matches, the AI plane asks the
data plane to fetch more from the source API for that criteria, upsert, and
re-query. Flow: gatekeeper (gather criteria) → DB filter → if thin, top-up → rank.
- AI `ai/app/topup.py` calls Laravel `POST /internal/source/top-up` (httpx) when
  `len(candidates) < settings.topup_threshold` (=5), then re-fetches.
- Internal route (no public domain, shared-secret `X-Internal-Token`) →
  `Internal/SourceController` resolves make→`manufacturer_id` (cached 24h) and
  maps criteria → `/cars?manufacturer_id&body_type&price_to&year_from/to`, upserts
  via `AuctionApiMapper` (source=auctionsapi). 30-min throttle per criteria so we
  don't re-hit the API.
- Verified: "Lexus SUV under $20k" with 0 local → fetched 51, returned 3 ranked.
- Keeps D-003/D-016 caveat: source is still auctionsapi (eval). Swappable to an
  authorized feed; for production, per-query lookups depend on that feed's terms.

## D-016 — auctionsapi.com integrated for DEV/EVAL (NOT authorized)
**2026-06-27.** User supplied an `auctionsapi.com` token to evaluate. Investigated:
it's a **third-party reseller**, explicitly **not affiliated/authorized** by
Copart/IAAI ("data obtained from sources other than" their sites) — so it does
NOT satisfy D-003; image rights aren't granted. Proceeding **DEV/EVAL only** at
the user's direction, with the caveat surfaced in the admin UI and config.
- API: base `https://auctionsapi.com/api`, header `x-api-key`, 100 req/min.
  Endpoints: `/cars` (paginated active), `/search-lot/{lot}[/copart_com|iaai_com]`,
  `/search-vin/{vin}`, `/manufacturers`, `/models`. Data is RICH (body_type,
  primary+secondary damage, odometer, estimate_repair_price, actual_cash_value,
  images, location, keys, condition) — covers our schema + more.
- Built provider-agnostic `AuctionApiClient` + `AuctionApiMapper` (→ our `lots`,
  upsert by source=`auctionsapi`) + admin **"API source"** page (fetch by lot#/VIN,
  sync N pages of active feed). Verified live: fetched + synced real lots with
  photos. Swappable onto an authorized feed later.
- Hardened `ai/app/ranker.py`: tolerant JSON parse (extract `[...]`) + value-based
  fallback so a non-JSON model reply no longer 500s the search.

## D-015 — Admin CSV import + lot management (delete, advanced search)
**2026-06-27.** Admin can upload a Copart/IAAI-style CSV → `LotCsvImporter`
(`app/Services`) auto-maps columns (EN/RU header aliases) to our schema, derives
title_status (from title_code), damage_severity, location (from sale_name), and
**body_type from the model** via `app/Support/BodyType` (the CSV has NO body-style
column — only an authorized feed does; derivation cut "other" from 897→~139 on
the sample). Upserts by `source + lot_number`; rows tagged with a source label.
Provider-agnostic tool — UI carries the D-014 "authorized data only" notice.
Admin Cars page now has advanced filters (q/make/model/body/title/damage/state/
source/year range) + per-row delete + bulk "delete selected" + "delete all
matching filter". The car's Copart `lot_url` is stored & shown as "Source listing".

## D-012 — Soft vs hard make/model; preferred brand leads, alternatives follow
**2026-06-27.** Naming a brand shouldn't wall off everything else, NOR bury the
preferred brand below alternatives. The gatekeeper distinguishes a HARD
requirement ("only Ford", "Ford Escape") from a SOFT lean (hedged: "like Ford",
"mostly like Toyota"). Soft brands are NOT `make`/`model` (no hard filter) — they
go into structured `preferred_make`/`preferred_model` (added to both the criteria
schema AND the gatekeeper's JSON example, else the model stuffs them into
`soft_preferences` as text). The ranker prompt leads with the preferred brand,
AND a DETERMINISTIC +0.15 score boost on `preferred_make` lots + re-sort
guarantees they top the list, with comparable alternatives shown below + the
substitution explained. Same failure class as the SUV/crossover body-type fix:
don't over-filter (or under-weight) loosely-stated criteria.

## D-013 — "Which is best & why?" advisor help (grounded, no search)
**2026-06-27.** When a user can't answer a clarifying question, each question has
a "Not sure? Which is best & why?" link → `POST /advise` (Laravel) →
`ai/app/advisor_help.py` (cheap Haiku). It explains trade-offs + recommends,
grounded in REAL inventory facts (`candidates.py::inventory_facts`: top states
with counts+avg all-in, body-type counts). E.g. location → "pick closest for
transport; TX/CA have most selection; NJ cheapest but thin." Advice renders in
the transcript; questions stay so the user can then choose. Runs no search.

## D-009 — Admin auth: separate `admin` guard, gated on `users.is_admin`
**2026-06-27.** Mirrors the arias pattern. Dedicated `admin` session guard
(isolated from any future storefront auth), login by email+password
(`Admin/Auth/LoginController`), `canAccessPanel()` checks `is_admin`. Unauthed
admin requests redirect to `admin.login` (`redirectGuestsTo` in bootstrap).
Seeded admin: **admin@lotwise.local / password** (`is_admin=true`). Dashboard has
KPI cards + CSS/conic-gradient charts (by body type, damage donut, top makes/
states/title) — no JS chart lib.
