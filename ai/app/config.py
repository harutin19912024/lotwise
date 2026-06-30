from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict

# Absolute path to the .env next to the `ai/` app root, so it loads regardless
# of the process working directory (Passenger/cPanel doesn't cd into the app).
_ENV_FILE = str(Path(__file__).resolve().parent.parent / ".env")


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=_ENV_FILE, extra="ignore")

    anthropic_api_key: str = ""
    database_url: str = "postgresql://lotwise:secret@localhost:5433/lotwise"

    # Cheap model: runs on EVERY query (gatekeeper). Fast + low cost.
    gatekeeper_model: str = "claude-haiku-4-5-20251001"
    # Strong model: runs only on the small candidate shortlist (ranking).
    ranking_model: str = "claude-opus-4-8"

    # Data plane (Laravel) — for on-demand candidate top-up on a DB miss.
    lotwise_api_url: str = "http://api:8000"
    internal_api_token: str = ""
    # Top up from the source API when fewer than this many local matches.
    topup_threshold: int = 5
    # Rolling active index (D-004). False in eval (historical API data); a live
    # authorized feed sets this True so only not-yet-ended auctions show.
    active_only: bool = False


settings = Settings()
