# Session History  ·  lotwise

> **Continuity log.** If a session breaks or a new day starts, read this top-to-
> bottom first, then `CLAUDE.md`. Newest session at the TOP. At the end of any
> working session, add an entry: what changed, current state, and the exact next
> step. Keep it factual and specific — a future AI (or you) should be able to
> resume with zero other context.

---

## Session 10 — 2026-06-28  ·  Corrected API integration, background jobs, real data flowing

### What this session did
Support shared the full AuctionAPI Swagger docs, which revealed our integration
was calling the API WRONG (filters silently ignored). Fixed it, moved fetching to
a background queue, populated the DB with a real bulk sync (2.4k lots), and proved
model search works end-to-end (the "Toyota C-HR" saga). Also added no-results
suggestions, Ask suggestions, fixed search latency, and confirmed C-HR storage.

### What was built / changed (files)
- **Corrected API integration (D-020)** — `AuctionApiClient`: `manufacturerId()`
  now uses **`/manufacturers/cars`** (424 makes, not 3); added **`modelId()`** via
  **`/models/{id}/cars`** (+ fuzzy `normModel`). `TopUpLots` job + sync use correct
  params: **`from_year`/`to_year`**, **`body_type`** as integer ID, **`drive_wheel`**
  ID, **`name=`** title search, **`model_id`**, **`bid_price_to`**, and
  **`exclude_expired_auctions=1`** (active lots). `candidates.py` fuzzy model match
  (CH-R↔C-HR, RAV4↔RAV 4). Verified: Toyota=140, C-HR model_id=2687 (600 lots),
  search "Toyota CH-R" → real C-HRs.
- **Background processing (D-020)** — on-demand top-up is now a queued
  **`App\Jobs\TopUpLots`** (dispatched off the request path; search returns
  instantly); `SourceController@topUp` dispatches + returns 202; new **`worker`**
  compose service (`queue:work`). AI `topup.py` sends make/model/body/drive/budget/
  years, short timeout.
- **Feed sync (D-019)** — `AuctionSyncService` (`syncAll` uses
  `exclude_expired_auctions=1`), `lots:sync` command, `scheduler` container
  (30-min incremental + nightly bulk). **Mapper hardened**: skips records missing
  make/model/year so one bad row can't abort a sync. Ran a 50-page bulk →
  **DB now 2,463 lots / 52 makes / 593 SUVs / 242 from 2020+**.
- **No-results UX** — `main.py::_no_results` returns tap-to-search relaxations
  with live counts; `direct` flag bypasses narrowing on a chip pick.
- **Ask suggestions** — `/advise` returns `suggestions[]` → tappable chips.
- **Latency** — top-up only when <5 local; fail-fast timeouts. (Was 90s→502.)
- **Clickable storefront cards** → detail page; detail page has the real **source
  listing "bid" link** (Copart/IAAI) + rich specs.

### Current state
- ✅ 6 containers: db, redis, api, ai, adminer, scheduler, **worker** (7 total).
  Storefront runs on REAL synced data (2,463 lots). Model search works (C-HR).
  Background top-up + scheduled sync fill the DB.
- ⚠️ **$0-bid price display**: many active/upcoming lots have current_bid=$0, so
  "all-in" shows ~$250 (fees only). Budget math should weight ACV/buy-now/retail
  when bid=0. NOT yet done.
- ⚠️ `ACTIVE_ONLY=false` still — can likely flip TRUE now that
  `exclude_expired_auctions=1` feeds active lots (verify first).
- ⚠️ Rate limit: eval token hits 429 if hammered (2-3 req/sec). Sync is throttled
  500ms; don't run manual scans in bulk.
- ⚠️ auctionsapi still a reseller (D-003/D-016); image rights to confirm; paid
  100€ plan pending client approval.

### Exact next steps (in order)
1. **Fix $0-bid budget math** — in `candidates.py`/`ranker.py`, treat all-in as
   max(current_bid, est. market) — weight `buy_now_price`/`retail_value` when
   `current_bid`=0 so budgets read sensibly.
2. **Flip `ACTIVE_ONLY=true`** (api/.env + ai env) and verify the storefront still
   shows lots (exclude_expired_auctions should keep them active).
3. **Larger sync** for make coverage: `docker compose exec api php artisan lots:sync --max-pages=200`
   (throttled; ~10k lots) so brand preferences (Toyota/Honda/Ford) land.
4. **Phase 3 — local embeddings + semantic/hybrid search** (pgvector + a small
   local embedding model) — user asked about this; agreed it's the high-value
   "small local AI" (not a local chat-LLM).
5. Add admin panel: "last sync / counts by source / by make".

### Blockers / open questions
- Authorized upstream data rights (reseller) — business call; image rights TBD.
- Hostnames still need one-time sudo (`deploy/apache/setup-vhosts.sh`).

---

## Session 9 — 2026-06-28  ·  Synced local mirror (feed sync job + scheduler)

### What this session did
AuctionAPI support OK'd bulk-collecting their data (paid plan, 2-3 req/sec, no
GraphQL). Switched architecture to a synced local mirror; fixed make-id
resolution, search latency, no-results UX, and Ask suggestions.

### What was built / changed (files)
- **Feed sync (D-019)**: `AuctionSyncService` (paginate /cars, upsert, 500ms
  throttle, syncAll/syncRecent/prune), `SyncLots` command (`lots:sync`),
  schedule in `routes/console.php` (30-min incremental + nightly bulk), new
  **`scheduler`** compose service. Admin "Sync now" routed through it.
  Verified: bulk sync → 332 lots / 34 makes.
- **Make-id fix**: `AuctionApiClient::manufacturerId()` now scans `/cars` (eval
  `/manufacturers` lists only 3); `per_page` capped at 50 by API (100 returns 0).
  Toyota=140, Honda=56, etc. → make-filtered top-ups now store real cars.
- **Latency fix**: top-up only when <5 local (warm queries skip the slow API);
  fail-fast timeouts (client 14s, internal httpx 18s); removed double top-up in
  no-results. (Was 90s→502; now warm ~10s, cold ~20s.)
- **No-results UX**: `_no_results` returns tap-to-search relaxations with live
  counts instead of a dead end; `direct` flag bypasses the narrowing round on a
  chip pick.
- **Ask suggestions**: `/advise` now returns `suggestions[]` → tappable chips.

### Current state
- ✅ 6 containers: db, redis, api, ai, adminer, **scheduler** (running schedule).
  DB = synced mirror (~332 lots) + on-demand top-up fallback. Storefront = real data.
- ⚠️ Eval: `ACTIVE_ONLY=false` (historical data, $0 bids). Live plan → set true +
  `--prune`. auctionsapi still a reseller (D-003/D-016) — image rights to confirm.

### Exact next steps
1. When the 100€ plan is live: run full `lots:sync`, set `ACTIVE_ONLY=true`,
   enable prune, confirm image rights.
2. Transport cost / weight ACV when bid=$0 (prices read low on eval data).
3. pgvector embeddings (Phase 3).

### Blockers / open questions
- Upstream Copart/IAAI data-rights (reseller) — business call.
- Hostnames still need the one-time sudo (`deploy/apache/setup-vhosts.sh`).

---

## Session 8 — 2026-06-27  ·  Cache-through on-demand top-up (lean DB)

### What this session did
Built the requested flow: gather info → check DB → if missing, fetch from API
live → show. DB is now a demand-grown cache, not a full mirror (D-017).

### What was built / changed (files)
- AI: `ai/app/topup.py` (httpx → Laravel), `main.py` `_search_and_rank` tops up
  when `< topup_threshold` (5) local matches then re-queries; `config.py` +
  compose env (`LOTWISE_API_URL`, `INTERNAL_API_TOKEN`); `requirements.txt` httpx.
- Laravel: `routes/internal.php` (no-domain, token-guarded) + `bootstrap/app.php`
  `/internal` group; `Internal/SourceController@topUp` (make→manufacturer_id
  cached, criteria→`/cars` filters, upsert, 30-min throttle); `AuctionApiClient`
  `searchCars()` + `manufacturerId()`; `config/services.internal.token`.
- Fix: `AuctionApiMapper` set `runs_and_drives` to false (not null) — NOT NULL col.
- Env: `INTERNAL_API_TOKEN` in api/.env + root .env + compose ai.

### Current state
- ✅ Verified: "Lexus SUV under $20k", 0 local → fetched 51 → 3 ranked (~8s).
  Internal endpoint 200 with token, 401 without. Throttle caches per-criteria 30m.
- ⚠️ Note: many active lots have current_bid=$0 (auction not started) → "all-in"
  looks tiny (fees only). Budget math should later use ACV/estimate, not just bid.
- ⚠️ Still eval source (auctionsapi); production needs authorized feed.

### Exact next steps (in order)
1. Track B: post-results refinement ("cheaper/closer/less damage" → re-rank /
   ask more after a wide API result) — directly extends this flow.
2. Transport cost in budget math; revisit all-in to weight ACV when bid=0.
3. Scheduled sync for popular queries; pgvector embeddings.

---

## Session 7 — 2026-06-27  ·  Track A/B cleanup + auctionsapi.com integration (eval)

### What this session did
Track A cleanup, body-type map extended, and integrated the auctionsapi.com data
API (DEV/EVAL — it's a reseller, not authorized; D-016).

### What was built / changed (files)
- **Track A**: `/v1` `dd()` already removed; extended `app/Support/BodyType`
  (Acura/Audi/BMW/MB/Lexus/Volvo/Jaguar/LR/Porsche/Mitsubishi/vans/EVs) — sample
  "other" 897→~139.
- **auctionsapi integration (D-016)**: `config/services.php` + `.env`
  (AUCTIONSAPI_URL/TOKEN, header `x-api-key`); `app/Services/AuctionApiClient`
  (searchLot/searchVin/cars), `AuctionApiMapper` (rich JSON → `lots`, body-type
  normalize, source=`auctionsapi`), bound in `AppServiceProvider`;
  `Admin/ApiSourceController` + `/api-source` page (fetch by lot#/VIN, sync N
  pages) + nav. Verified live: fetched lot 12345678 (2025 Tucson, repair $35k,
  8 photos) and synced 50 cars; storefront sees the active ones.
- **Ranker hardened** (`ai/app/ranker.py`): tolerant JSON parse + `_fallback`
  value ranking → no more 500 when the model reply isn't clean JSON (hit with
  richer real data).

### Current state
- ✅ AI search works over combined mock+API data; admin API source/fetch/sync work.
- ⚠️ DB now holds ~51 real `auctionsapi` lots (eval) alongside 123 mock — bulk-
  delete `source=auctionsapi` in admin Cars to clear.
- ⚠️ **Data policy**: auctionsapi is NOT authorized (D-016) — eval only; image
  hotlinking has no granted rights. Production still needs an authorized feed.

### Exact next steps (in order)
1. Track B: transport cost in budget math; post-results refinement ("cheaper/
   closer") re-rank; then pgvector embeddings.
2. If keeping the API for dev: a scheduled sync job (queue) for the active feed +
   prune closed lots (the client/mapper are ready).
3. Pursue an AUTHORIZED feed for production (Copart partner / IAA B2B).

### Blockers / open questions
- Authorized data source still the production blocker (auctionsapi is eval-only).
- Hostnames still need the one-time sudo (`deploy/apache/setup-vhosts.sh`).

---

## Session 6 — 2026-06-27  ·  Copart schema alignment, CSV import, admin lot mgmt

### What this session did
User found Copart's member CSV "Export" + image CDN and asked to use them. Held
the data-sourcing line (D-014) but made us feed-ready, built an admin CSV import,
and richer admin lot management.

### What was built / changed (files)
- **Schema → Copart fields** (D-014): migration `..._000003_add_copart_fields`
  adds engine, cylinders, fuel_type, drive, color, secondary_damage,
  odometer_brand, has_keys, title_code, title_state, sale_name, sale_date,
  auto_grade, sale_color, announcements, lot_url, item_number. `LotFactory` +
  `Lot` casts updated. Admin **"Feed fields"** page (`/fields`) documents every
  datum ↔ CSV column.
- **CSV importer** (D-015): `app/Services/LotCsvImporter` (header alias map EN/RU,
  derives title_status/damage_severity/location, upsert by source+lot_number),
  `app/Support/BodyType` (model→body_type, CSV has no body style),
  `Admin/ImportController` + `/import` form (authorization notice, result stats).
  Tested on the real 897-row CSV: imports clean; body "other" 897→~139.
- **Admin lot management** (D-015): advanced filters + per-row delete + bulk
  "delete selected" + "delete all matching" on `/lots`
  (`DashboardController::lots/filtered/destroy/bulkDestroy`). Added Alpine to the
  admin layout.
- **Data sourcing**: `02-data-sourcing.md` now lists official authorized routes
  (Copart `helpWithLicensing` + partner API; IAA `b2b-portal.iaai.com`) and the
  scraper-resellers to avoid; "member export ≠ license" rule.

### Current state
- ✅ DB reset to 123 mock seed after testing. Importer/delete/filters all verified.
- ⚠️ ~139/897 sample rows still body_type "other" (exotic makes not in the
  model→body map) — extend `BodyType::MAP` to cover more.
- ⚠️ Imported lots get estimated_fees (computed) but estimated_repair=null and
  no photos (image rights require the authorized feed). body_type is a guess.
- ⚠️ Debug `dd()` may still be in `SearchController@search` (/v1 API).

### Exact next steps (in order)
1. User: re-import the CSV (body types now populate) via admin → Import CSV.
2. Secure an AUTHORIZED feed (Copart partner / IAA B2B) — the real unblock.
3. Transport cost in budget math; remove /v1 `dd()`; pgvector embeddings.

### Blockers / open questions
- Authorized data source still the Phase-1 blocker (member export not usable).
- Hostnames still need the one-time sudo (`deploy/apache/setup-vhosts.sh`).

---

## Session 5 — 2026-06-27  ·  Batch multi-select, "which is best?" help, soft brand

### What this session did
Made the advisor widget richer and smarter: answer several questions at once,
ask the AI for help when unsure, and stop treating a loosely-named brand as a
hard wall.

### What was built / changed (files)
- **Batch multi-select + animated status** (`storefront/index.blade.php`):
  gatekeeper now asks 2-3 complementary questions; user toggles chips across all
  of them (multi-select) + free text, then "Continue →" submits as one turn.
  Spinner + cycling status text ("Checking available cars…", "Ranking…").
- **"Which is best & why?" help** (D-013): new `ai/app/advisor_help.py` (Haiku),
  `/advise` endpoint, `candidates.py::inventory_facts` (real top-states/body
  stats), Laravel `StorefrontController@advise` + `POST /advise` route, per-
  question link in the widget. Grounded recommendation, runs no search.
- **Soft vs hard make/model** (D-012): gatekeeper routes hedged brands
  ("mostly like Toyota") into structured `preferred_make`/`preferred_model`
  (not hard `make`); ranker leads with that brand + DETERMINISTIC +0.15 boost &
  re-sort so it tops the list, with comparable alternatives below. Verified:
  "crossover $5-6k like Ford" → mixed makes; "sedan $5-6k, mostly like Toyota" →
  Toyotas top-3. (Had to add `preferred_make` to the gatekeeper's JSON example
  or it dumped "preferred_make:Toyota" into soft_preferences.)
- **Advisor reachable anytime**: the "which is best?" link was only under
  questions; added an always-visible "Ask 🤔" button + question auto-detection
  (typed "which/what/why…?" routes to /advise, not search) + a tip link.
  `/advise` now accepts the current `lots` shortlist so "which of these is best?"
  compares the actual results.
- Docs: D-012 (updated), D-013; D-010 updated for batch/multi-select.

### Current state
- ✅ All verified live via the AI service + Laravel proxy (CSRF). Widget renders
  multi-select chips, "which is best?" link, spinner/status text.
- ⚠️ Still: debug `dd()` in `SearchController@search` (/v1 API) from earlier.
- ⚠️ Transport cost still not in budget math (advisor *mentions* it qualitatively).

### Exact next steps (in order)
1. (If needed) remove debug `dd()` in `SearchController@search` to restore /v1.
2. Transport cost in the all-in math (distance buyer→yard) — advisor already
   talks about it; make it a real number.
3. Post-results refinement ("cheaper / less damage / closer") re-rank.
4. pgvector embeddings → hybrid/semantic (Phase 3).
5. `sudo bash deploy/apache/setup-vhosts.sh` for clean port-80 hostnames.

### Blockers / open questions
- Hostnames need the one-time sudo step.
- No authorized real data source yet (Phase 1) — mock only.

---

## Session 4 — 2026-06-27  ·  Conversational advisor + deterministic price math

### What this session did
Upgraded one-shot search into a **conversational advisor** that asks clarifying
questions (with clickable chips) until it has enough to search, and made
**feasibility deterministic** (real DB prices, authoritative over the LLM). Also
fixed a body-type filter bug.

### What was built / changed (files)
- **Body-type fix** (`ai/app/candidates.py`): "Ford Escape" returned 0 because
  the gatekeeper inferred body=SUV but the lot is `crossover`. Now body type is
  skipped when an exact make+model is given, and SUV↔crossover are one family.
- **Conversational gatekeeper** (`ai/app/gatekeeper.py`, `schemas.py`): takes the
  whole `conversation[]`, returns `status` (ready/needs_info/invalid) +
  `questions[]` (key/prompt/options). `SearchRequest` accepts `message` OR
  `conversation`.
- **Deterministic price math** (`ai/app/candidates.py`): extracted shared
  `build_filters()`; added `price_stats()` (min/median/max all-in for the exact
  vehicle, budget excluded). `ai/app/main.py` rewritten: math is authoritative —
  if cheapest real match > budget → advise with real numbers and SKIP Opus.
- **Advisor UI**: `StorefrontController@advisor` + `POST /advisor` route;
  storefront hero is now an **Alpine.js** chat widget (transcript, chips, inline
  ranked cards); `layouts/store` adds csrf meta + Alpine CDN.
- Docs: D-010 (advisor), D-011 (math feasibility); roadmap Phase 2/3 updated.

### Current state
- ✅ Verified live: "Range Rover" → asks model+budget; "Ford Escape" → 5 Escapes;
  "Highlander $1500 r&d" → "cheapest ~$1,710, raise budget?" (real number, no
  Opus); raise to $3000 → ranks 3 Highlanders; off-topic → rejected. Widget
  renders + advisor endpoint works through Laravel with CSRF.
- ⚠️ NOTE: user added a temporary `dd()` in `api/.../SearchController.php`
  (the /v1 API search) for debugging — the storefront uses `StorefrontController`
  (unaffected), but `/v1/search` will dump+die until that `dd()` is removed.
- ⚠️ Transport cost still not in budget math.

### Exact next steps (in order)
1. (If needed) remove the debug `dd()` in `SearchController@search` to restore
   the `/v1/search` JSON API.
2. Add transport cost to the all-in math (distance buyer→yard).
3. Post-results refinement ("cheaper / less damage / closer") that re-ranks.
4. pgvector embeddings → hybrid + semantic search (Phase 3).
5. Run `sudo bash deploy/apache/setup-vhosts.sh` for clean port-80 hostnames.

### Blockers / open questions
- Hostnames still need the one-time sudo step.
- No authorized real data source yet (Phase 1) — mock only.

---

## Session 3 — 2026-06-27  ·  Subdomain architecture + storefront/admin UI + admin auth

### What this session did
Turned the bare end-to-end pipeline into a real product surface: three
hostnames (storefront / api / admin) served by one Laravel app via subdomain
routing, full Blade+Tailwind UI, and admin login + dashboard charts (modeled on
the sibling `../arias-laravel` admin).

### What was built / changed (files)
- **Subdomain routing:** `config/lotwise.php` (domains), `bootstrap/app.php`
  (domain+prefix groups; `redirectGuestsTo(admin.login)`), `routes/web.php`
  (storefront, domain-scoped), `routes/admin.php`, `routes/api.php` (now /v1).
- **Storefront** (`lotwise.local`): `StorefrontController` (filterable grid +
  `/search` NL pipeline + detail), views `layouts/store`, `partials/lot-card`,
  `storefront/{index,results,show}`.
- **API** (`api.lotwise.local/v1`): `SearchController` (search proxy, lots, show).
- **Admin** (`admin.lotwise.local`): `Admin/DashboardController` (stats + chart
  data), `Admin/Auth/LoginController` (email+password, `admin` guard,
  `is_admin` gate). Views: `admin/auth/login` (dark card), `layouts/admin`
  (sidebar + logout), `admin/{dashboard,lots,lot-show,settings}`. Dashboard has
  KPI cards + CSS bar (by body type) + conic-gradient donut (damage) + horizontal
  bars (makes/states/title).
- **Auth wiring:** `config/auth.php` (+`admin` guard), `User` model
  (`is_admin` cast + `canAccessPanel()`), migration
  `2026_06_27_000002_add_is_admin_to_users_table`, `DatabaseSeeder` seeds
  **admin@lotwise.local / password**.
- **Apache:** `deploy/apache/` now has 3 vhosts (lotwise / api / admin, with
  `/adminer` proxied to 8082) + `setup-vhosts.sh` (adds hosts entry, enables
  proxy, installs sites).
- Docs: D-008 rewritten, D-009 added, roadmap Phase 4 checked.

### Current state
- ✅ All verified via Host headers on :8080: storefront (123 lots, filters, AI
  search), API v1 (health/lots/search), admin auth flow (unauth→login→dashboard
  →logout; wrong password rejected), all admin pages render with charts.
- ✅ 5 containers up incl. adminer (8082). DB reseeded (123 lots + admin user).
- ⚠️ Hostnames still need the one-time **sudo** step (Apache lacks proxy module;
  sudo asks for a password — can't run autonomously).
- ⚠️ Storefront `/search` POST not curl-tested (CSRF); backend identical to the
  proven API path. Admin `/settings` is a read-only scaffold.

### Exact next steps (in order)
1. User runs: `sudo bash /var/www/html/lotwise/deploy/apache/setup-vhosts.sh`
   then open http://lotwise.local, http://api.lotwise.local/v1/health,
   http://admin.lotwise.local (login admin@lotwise.local / password),
   http://admin.lotwise.local/adminer/.
2. Add **transport cost** to budget math (currently bid+fees+repair).
3. Real-price-backed feasibility (median sale by body/year).
4. Phase 3: pgvector embeddings over lot text → hybrid + conversational refine.
5. Make admin `/settings` functional (feed provider, sync schedule, model caps).

### Blockers / open questions
- Hostnames blocked on user sudo (above).
- Still no authorized real data source (Phase 1) — mock only.
- Embeddings provider + repair-cost source still undecided.

---

## Session 2 — 2026-06-27  ·  End-to-end vertical slice on mock data

### What this session did
Took the project from "nothing runs" to a **working end-to-end search** on mock
data. Gatekeeper → DB hard-filter → Opus ranking all return real ranked lots
with "why this fits" explanations + budget math.

### What was built / changed
- **api/Dockerfile** — was MISSING (compose referenced it). Added: php:8.4-cli +
  pdo_pgsql + composer. `docker compose build api` now works.
- **lots data layer:**
  - migration `2026_06_27_000001_create_lots_table.php` (rolling active index).
  - `app/Models/Lot.php` (casts, `estimated_total` accessor, `active()` scope).
  - `database/factories/LotFactory.php` + `database/seeders/LotSeeder.php`
    (120 random + 3 hand-tuned TX crossover demo lots). Seeds 123 lots.
- **Laravel HTTP surface:** `app/Http/Controllers/SearchController.php`
  (`POST /api/search` proxies to AI; `GET /api/lots` browses index),
  `routes/api.php`, registered api routing in `bootstrap/app.php`,
  `services.ai.url` in `config/services.php`.
- **AI pipeline (stages 2 & 3 implemented):**
  - `ai/app/candidates.py` — Postgres hard-filter (budget/body/make/model/year/
    location/damage/run-and-drive). Includes US state-name→abbr + damage-alias maps.
  - `ai/app/ranker.py` — Opus scoring + explanations over the shortlist.
  - rewired `ai/app/main.py`; added `lot` to `RankedLot` in `schemas.py`.
- **Infra:** root `.env` created with the real `ANTHROPIC_API_KEY` (provided by
  user this session). DB host port **5433→5434** (host already runs system PG16).
  api/.env switched to Postgres + internal compose hostnames (`db`, `ai`).
  Added **Adminer** service (port 8082) as the Postgres DB UI.
- **Hostnames:** Apache vhost configs + `setup-vhosts.sh` in `deploy/apache/`
  (lotwise.local→8080, admin.lotwise.local→8082).
- Docs updated: decisions D-006/007/008, roadmap Phase 1&2 checkboxes.

### Current state — RUNS END TO END ✅
- All 5 containers up: db(5434 healthy) · redis(6380) · api(8080) · ai(8001) ·
  adminer(8082). Migrations + seed applied (123 lots).
- Verified live (real API key):
  - `POST /search` "$8k reliable family crossover, low damage, near Texas" →
    RAV4 (0.95), CR-V (0.90/0.91) with budget-math reasons. ✅
  - off-topic → rejected with helpful message. ✅
  - "2024 Range Rover for $3k" → advises realistic alternative (feature). ✅
  - Laravel proxy `POST /api/search` returns the same ranked results. ✅

### Exact next steps (in order)
1. **Hostnames need sudo** (Apache only has rewrite_module, not proxy; sudo asked
   for a password). User runs: `sudo bash deploy/apache/setup-vhosts.sh`. Until
   then use the host ports below.
2. Add **transport cost** to budget math (currently bid+fees+repair only).
3. Real-price-backed feasibility (median sale by body/year) to back LLM intuition.
4. Phase 3: embeddings over lot text (pgvector) for semantic + hybrid search.
5. Build the web UI (chat-style search + ranked cards). Still no frontend.
6. Still BLOCKED on an authorized real data source (Phase 1) — mock only for now.

### How to access (this session's running stack)
- AI docs: http://localhost:8001/docs · API: http://localhost:8080/api/health
- DB UI (Adminer): http://localhost:8082  (server `db`, user `lotwise`, pw `secret`, db `lotwise`)
- After vhost setup: http://lotwise.local · http://admin.lotwise.local

### Blockers / open questions (carried over)
- No authorized auction data source yet (Phase 1 blocker; mock data unblocks dev).
- Feed shape (bulk vs per-VIN), embeddings provider, repair-cost source: still open.

---

## Session 1 — 2026-06-26  ·  Foundation & docs

### What this session did
- Discussed the product idea with the user and validated it (intent-first car
  auction search with an AI advisor).
- Established data-sourcing reality: no native GraphQL from Copart/IAAI; access
  is REST/feeds; **must use an authorized/licensed source, not scrapers**.
- Designed the AI pipeline: cheap Haiku **gatekeeper** → DB hard-filter → Opus
  **ranking**. Confirmed "unrealistic budget" advising as a feature.
- User chose stack: **Laravel API + separate Python AI service**.
- Created project at `/var/www/html/lotwise`.

### What was built (files)
- `README.md` — top-level overview + quickstart.
- `docker-compose.yml` — postgres(pgvector) + redis + api + ai. Host ports:
  api 8080, ai 8001, db 5433, redis 6380.
- `.env.example` — root env (ANTHROPIC_API_KEY, DB, feed placeholders).
- `api/` — **Laravel 13.17 scaffolded** (fresh `laravel/laravel`). Not yet
  configured for Postgres; no migrations/models written yet.
- `ai/` — FastAPI service:
  - `app/main.py` — `/health` + `/search` (gatekeeper wired; stages 2&3 stubbed).
  - `app/gatekeeper.py` — Stage 1 implemented (Haiku, returns structured JSON).
  - `app/schemas.py` — Pydantic models for criteria/results.
  - `app/config.py` — settings (model ids, db url).
  - `Dockerfile`, `requirements.txt`, `.env.example`.
- `Documentation/` — 00-overview, 01-architecture, 02-data-sourcing,
  03-ai-pipeline, 04-roadmap, 05-decisions, this file.
- `CLAUDE.md` — project instructions for Claude Code.
- `.claude/` — project skill(s)/settings (see CLAUDE.md).

### Current state
- ✅ Scaffolding + docs complete.
- ⚠️ **Nothing runs end-to-end yet.** No `.env` created (no API key set), no
  containers built, no DB schema, no real or mock lot data.
- ⚠️ Laravel still on default SQLite config — needs Postgres wiring.
- ⚠️ AI `/search` returns empty results (stages 2 & 3 not implemented).

### Exact next steps (in order)
1. `cp .env.example .env` and set a real `ANTHROPIC_API_KEY`.
2. `docker compose up -d --build`; verify AI at http://localhost:8001/docs and
   `POST /search` with a sample message returns a gatekeeper decision.
3. Wire Laravel to Postgres (`api/.env`: DB_CONNECTION=pgsql, host db).
4. Decide/seed data: create `lots` migration + **mock seed data** so the
   pipeline can be built before the real feed contract lands (Phase 1).
5. Resolve the data-source question (authorized feed vs. licensed aggregator).

### Blockers / open questions
- No authorized auction data source secured yet (Phase 1 blocker).
- Feed shape unknown (bulk pull vs. per-VIN) — changes sync design.
- Embeddings provider + repair-cost source for budget math: undecided.

### Decisions made (see 05-decisions.md)
D-001 intent-first · D-002 Laravel+Python · D-003 authorized data only ·
D-004 rolling active-lots index · D-005 cheap gatekeeper protects ranker.
