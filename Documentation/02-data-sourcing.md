# 02 — Data Sourcing (CRITICAL)

The AI layer is 100% ours and clean. The **data source** is the single place
that must be legitimate. Get this right and the whole product stands on solid
ground; get it wrong and it's built on sand.

## Key findings (verified)
- **Neither Copart nor IAAI offers a native GraphQL API.** Upstream access is
  **REST/JSON or bulk data feeds**. Any GraphQL lotwise exposes lives in front
  of **our own** DB, not theirs.
- Official third-party access exists as **partner / integration / real-time data
  APIs** under a business agreement (the clean path).
- Many "Copart/IAAI API" services online are **scrapers reselling the data
  without authorization** — fragile and ToS-gray.

## The decider is authorization, not payment
> The question is NOT "am I paying?" — it's
> **"does this source have the right to give me this data?"**

| Source                              | Pay? | Authorized? | Build on it?   |
|-------------------------------------|------|-------------|----------------|
| Copart/IAAI official feed / partner | Yes  | ✅ Yes      | ✅ Yes          |
| Licensed aggregator (data license)  | Yes  | ✅ Yes      | ✅ Yes          |
| Scraper-based reseller "API"        | Yes  | ❌ No       | ⚠️ Risky/fragile|
| Scraping it yourself                | No   | ❌ No       | ❌ Riskiest     |

**Action:** before integrating any provider, ask directly:
*"Is this an authorized/licensed feed, or scraped?"* The answer decides it.

## What we need from the chosen feed
Per active lot: photos (URLs), description, **damage type**, odometer, title
status, location, and **current price + fees** (so budget math works).

## Open question that shapes sync design
Does the chosen feed give us a **bulk "all active lots" pull** (ideal — periodic
full sync of the active set) or **only per-search / per-VIN lookups** (more
constrained — different design)? Resolve before building the sync job.

## Where to get an AUTHORIZED feed (verified 2026-06)
- **Copart** — no public self-serve API. Access is via business agreement:
  - Member licensing & docs: https://www.copart.com/helpWithLicensing
  - Partner/Data API (corporate, by request) — contact Copart business
    development / data services directly.
- **IAAI / IAA** (now under RB Global) — **B2B Connect** developer portal:
  - https://b2b-portal.iaai.com/ — review standard APIs, download API docs,
    test stock numbers, system status. The legitimate integration route.
- **AVOID** (all unauthorized scraper-resellers seen in search): auction-api.app,
  auctionsapi.com, apicars.auction, ScrapingBee/Apify/rebrowser "Copart/IAAI
  scrapers", 3idatascraping, etc. They explicitly state they're unaffiliated —
  paying them does NOT grant data rights (D-003).

## Member CSV export & image CDN are NOT a license
A logged-in member can "Export" search results to CSV and images live on
`cs.copart.com`. These are conveniences for personal bidding, governed by
Copart's Member/Website Terms (no automated/bulk extraction, no powering a
competing/commercial service, no redistribution; images are licensed media).
Using them as lotwise's pipeline is the same trap as paid scrapers: access ≠
rights. We may mirror the export's *column shape* (see admin "Feed fields"), not
ingest its rows or re-host its images. (See D-014.)

## Legal note
Scraping Copart/IAAI violates their ToS and raises CFAA/contract exposure in the
US (litigated both ways, e.g. hiQ v. LinkedIn). lotwise's stance: **authorized
or licensed feed only.** This file is the source of truth for that policy.
