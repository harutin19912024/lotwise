"""
On-demand candidate top-up.

When a search has too few local matches, ask the data plane (Laravel) to fetch
more lots from the source API for the user's criteria and upsert them, so the DB
acts as a cache that grows with demand instead of mirroring the whole catalogue.

Best-effort: any failure is swallowed — search still returns whatever is local.
"""
import httpx

from .config import settings
from .schemas import SearchCriteria


def topup(criteria: SearchCriteria) -> dict:
    if not settings.internal_api_token:
        return {"skipped": "no_token"}

    payload = {
        # Use the hard make, or the soft brand lean ("mostly like Toyota").
        "make": criteria.make or criteria.preferred_make,
        "model": criteria.model or criteria.preferred_model,
        "body_type": criteria.body_type,
        "drive": criteria.drive,
        "budget_total": criteria.budget_total,
        "year_min": criteria.year_min,
        "year_max": criteria.year_max,
    }
    payload = {k: v for k, v in payload.items() if v}

    try:
        resp = httpx.post(
            settings.lotwise_api_url.rstrip("/") + "/internal/source/top-up",
            json=payload,
            headers={"X-Internal-Token": settings.internal_api_token},
            timeout=6,   # endpoint just queues a job and returns; no API wait
        )
        return resp.json()
    except Exception as e:  # noqa: BLE001 — never let top-up break a search
        return {"error": str(e)}
