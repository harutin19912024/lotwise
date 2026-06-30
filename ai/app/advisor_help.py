"""
Advisor help: when the buyer is unsure how to answer a clarifying question
("which location is best, and why?"), explain the trade-offs and recommend —
grounded in our REAL active inventory, not generic advice. Cheap (Haiku); never
runs a search. Also returns concrete tap-to-search suggestions.
"""
from __future__ import annotations

import json

from anthropic import Anthropic

from .candidates import inventory_facts
from .config import settings
from .schemas import AdviseResponse

_client = Anthropic(api_key=settings.anthropic_api_key)

SYSTEM = """You are lotwise's friendly car-auction buying advisor. The buyer is
mid-search and is asking for help — either how to answer a clarifying question,
or which option/lot is the best pick. Using their conversation, the REAL
inventory facts, and (if given) the current shortlist, briefly explain the
trade-offs and give a clear recommendation with a short why.

Rules:
- 2-4 sentences, concrete and practical. No fluff, no new questions.
- If a SHORTLIST is provided, recommend WHICH of those lots is the best buy and
  why (value vs. budget, damage, title, miles) — refer to them by name.
- Cite real numbers when relevant (e.g. which states have the most lots).
- For location: closer to the buyer = lower transport cost; bigger states =
  more selection/better prices. If you don't know where they are, say to pick
  the nearest, or name the highest-inventory states as good defaults.
- Be honest about damage/title/budget trade-offs.

Return ONLY a JSON object:
{
  "advice": "<your 2-4 sentence recommendation>",
  "suggestions": ["<concrete tap-to-search query>", ...]   // 2-4 items
}
Each suggestion is a SHORT, self-contained search the buyer could tap to run now,
reflecting your advice — e.g. "Sedans in Florida up to $12,000",
"SUVs in Arizona, 2018-2020", "Toyota or Honda under $12,000, minor damage".
Keep them concrete and varied.

Language: reply in the SAME language the user wrote their conversation in — both
the "advice" and the "suggestions". Keep makes/models, numbers and currency as
they are; the JSON keys stay English."""


def _compact_lots(lots: list[dict]) -> str:
    rows = []
    for l in lots[:12]:
        rows.append(
            f"- {l.get('title')} | ${l.get('estimated_total'):,.0f} all-in | "
            f"{l.get('damage_severity')} damage | {l.get('title_status')} | "
            f"{l.get('odometer')} mi | {l.get('location_city')}, {l.get('location_state')}"
        )
    return "\n".join(rows)


def run_advisor_help(
    conversation: list[str], question: str | None, topic: str | None,
    lots: list[dict] | None = None,
) -> AdviseResponse:
    transcript = "\n".join(f"{i + 1}. {t}" for i, t in enumerate(conversation)) or "(no messages yet)"
    facts = inventory_facts()
    shortlist = f"\n\nCurrent shortlist they're looking at:\n{_compact_lots(lots)}" if lots else ""
    content = (
        f"Conversation so far:\n{transcript}\n\n"
        f"Their question: {question or topic or 'which is best?'}\n\n"
        f"Real inventory facts:\n{facts}{shortlist}\n\n"
        "Give your recommendation."
    )
    resp = _client.messages.create(
        model=settings.gatekeeper_model,  # cheap model is fine for advice
        max_tokens=600,
        system=SYSTEM,
        messages=[{"role": "user", "content": content}],
    )
    text = resp.content[0].text.strip()
    if text.startswith("```"):
        text = text.split("```")[1].lstrip("json").strip()
    try:
        data = json.loads(text)
        return AdviseResponse(
            advice=str(data.get("advice", "")).strip() or "Here are a few options to consider.",
            suggestions=[s for s in data.get("suggestions", []) if isinstance(s, str)][:4],
        )
    except (json.JSONDecodeError, ValueError):
        # Model returned prose, not JSON — still usable as advice.
        return AdviseResponse(advice=text)
