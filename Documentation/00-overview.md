# 00 — Overview

## The problem
Existing car-auction platforms (Copart, IAAI, Bidfax, etc.) are **filter-first**:
the user must already know `make + model + year + trim` and translate their needs
into rigid dropdowns. But most buyers don't think that way. They know:
- how much money they have **in total** (lot price + fees + transport + repair),
- a rough body type (sedan vs. crossover),
- soft wants (reliable, low damage, big trunk, near me),

…not a specific model. So they burn lots of time manually searching.

## The product
**lotwise** is **intent-first**. The user describes what they want in plain
language; an AI advisor finds, ranks, and explains the auction lots that best fit
— including realistic budget math. It replaces *manual filtering* with
*natural-language matching + smart ranking + a helpful "why this fits"*.

## Example
> "I have $8,000 total including fees, I want a reliable family crossover,
> low damage, runs and drives, near Texas"

→ lotwise returns a ranked shortlist with short explanations, and if the request
is unrealistic ("2024 Range Rover for $3k") it advises instead of returning zero
results.

## Document map
- `01-architecture.md` — services, infra, request flow
- `02-data-sourcing.md` — where the car data legitimately comes from (critical)
- `03-ai-pipeline.md` — gatekeeper + ranking design, models, cost control
- `04-roadmap.md` — phased build plan + status
- `05-decisions.md` — decision log (what we chose and why)
- `SESSION-HISTORY.md` — running handoff log for session continuity
