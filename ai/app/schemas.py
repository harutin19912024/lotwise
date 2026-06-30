from enum import Enum
from typing import Literal, Optional

from pydantic import BaseModel, Field


class Feasibility(str, Enum):
    OK = "ok"              # realistic, proceed to search
    UNREALISTIC = "unrealistic"  # valid car request but budget/criteria can't be met


class ClarifyQuestion(BaseModel):
    """A follow-up the advisor asks to gather enough criteria before searching."""
    key: str = Field(..., description="criteria field this refines, e.g. 'model'")
    prompt: str = Field(..., description="the question shown to the user")
    options: list[str] = Field(
        default_factory=list,
        description="suggested answers shown as clickable chips (may be empty)",
    )


class SearchCriteria(BaseModel):
    """Structured criteria extracted from the user's natural-language request."""
    budget_total: Optional[int] = Field(
        None, description="Total budget incl. fees/transport/repair, in USD"
    )
    body_type: Optional[str] = Field(None, description="sedan, crossover, suv, truck, ...")
    make: Optional[str] = None
    model: Optional[str] = None
    # Soft brand lean ("mostly like Toyota"): ranks that make UP but does NOT
    # hard-filter, so comparable alternatives still appear (below).
    preferred_make: Optional[str] = None
    preferred_model: Optional[str] = None
    year_min: Optional[int] = None
    year_max: Optional[int] = None
    location: Optional[str] = Field(None, description="state / region preference")
    max_damage: Optional[str] = Field(None, description="none, minor, moderate, ...")
    drive: Optional[str] = Field(None, description="drivetrain: 4x4/4wd, awd, fwd, rwd")
    must_run_and_drive: Optional[bool] = None
    soft_preferences: list[str] = Field(
        default_factory=list,
        description="fuzzy wants for the ranker, e.g. 'reliable', 'big trunk'",
    )
    # Language the user is writing in, as an English name (e.g. "English",
    # "Armenian"). Detected by the gatekeeper so downstream stages (the ranker's
    # "why this fits") can answer in the same language.
    language: Optional[str] = Field(None, description="user's language, English name")


class GatekeeperResult(BaseModel):
    """Output of the cheap pre-filter that protects the expensive ranker."""
    is_valid_car_search: bool
    # ready = enough to search · needs_info = ask questions first · invalid = reject
    status: Literal["ready", "needs_info", "invalid"] = "ready"
    feasibility: Feasibility = Feasibility.OK
    criteria: SearchCriteria = Field(default_factory=SearchCriteria)
    questions: list[ClarifyQuestion] = Field(default_factory=list)
    # Friendly message shown when invalid, or when asking for more info.
    user_message: Optional[str] = None


class SearchRequest(BaseModel):
    # Either a single message, or the accumulated conversation (newest last).
    message: Optional[str] = Field(None, description="raw natural-language query")
    conversation: Optional[list[str]] = Field(
        None, description="successive user messages/answers, oldest first"
    )
    direct: bool = Field(
        False, description="skip the narrowing round (explicit pick / relax chip)"
    )

    def turns(self) -> list[str]:
        """Normalize to a list of user utterances."""
        if self.conversation:
            return [t for t in self.conversation if t and t.strip()]
        return [self.message] if self.message else []


class AdviseRequest(BaseModel):
    """Ask the advisor to explain/recommend (a clarifying question or the results)."""
    conversation: list[str] = Field(default_factory=list)
    question: Optional[str] = Field(None, description="the question they're asking")
    topic: Optional[str] = Field(None, description="criteria key, e.g. 'location'")
    lots: list[dict] = Field(default_factory=list, description="current shortlist, if any")


class AdviseResponse(BaseModel):
    advice: str
    # Concrete tap-to-search queries derived from the advice.
    suggestions: list[str] = Field(default_factory=list)


class RankedLot(BaseModel):
    lot_id: str
    score: float = Field(..., ge=0, le=1)
    reason: str = Field(..., description="short 'why this fits' explanation")
    lot: Optional[dict] = Field(
        None, description="the full candidate lot row, for display"
    )


class SearchResponse(BaseModel):
    accepted: bool                      # did it run the ranker?
    status: Literal["ready", "needs_info", "invalid"] = "ready"
    user_message: Optional[str] = None  # shown when not accepted / asking
    criteria: Optional[SearchCriteria] = None
    questions: list[ClarifyQuestion] = Field(default_factory=list)
    results: list[RankedLot] = Field(default_factory=list)
