import os
import re
import time
import hashlib
from typing import List, Literal, Optional

from fastapi import FastAPI, Header, HTTPException, Request
from fastapi.responses import JSONResponse
from pydantic import BaseModel, Field


app = FastAPI(title="Local Spam Moderation Service", version="1.0")

URL_PATTERN = re.compile(r"https?://[^\s]+|www\.[^\s]+", re.IGNORECASE)
WORD_PATTERN = re.compile(r"[a-z0-9]+", re.IGNORECASE)

SPAM_WEIGHTS = {
    "free money": 0.50,
    "crypto giveaway": 0.55,
    "giveaway": 0.30,
    "click here": 0.35,
    "buy followers": 0.45,
    "make money fast": 0.55,
    "limited offer": 0.25,
    "urgent": 0.15,
    "100% guaranteed": 0.45,
    "send money": 0.40,
}


class ModerateRequest(BaseModel):
    comment_id: int
    stream_id: int
    author_id: Optional[int] = None
    text: str = Field(min_length=1)
    threshold: float = Field(default=0.6, ge=0, le=1)
    recent_hashes: List[str] = Field(default_factory=list)


class ModerateResponse(BaseModel):
    status: Literal["published", "pending_review"]
    spam_score: float = Field(ge=0, le=1)
    reason: Optional[str] = None


def normalize_text(text: str) -> str:
    text = text.lower()
    text = re.sub(r"https?://\S+|www\.\S+", " ", text)
    text = re.sub(r"\s+", " ", text)
    return text.strip()


def text_hash(text: str) -> str:
    return "sha256:" + hashlib.sha256(text.encode("utf-8")).hexdigest()


def repeated_text_score(text: str) -> tuple[float, Optional[str]]:
    normalized = normalize_text(text)
    words = WORD_PATTERN.findall(normalized)
    if len(words) < 4:
        return 0.0, None

    for period in range(1, min(len(words) // 2, 20) + 1):
        repeated = True
        for index in range(period, len(words)):
            if words[index] != words[index - period]:
                repeated = False
                break
        if repeated:
            return 0.85 if period > 1 else 0.80, "Repeated text detected."

    return 0.0, None


def score_comment(payload: ModerateRequest) -> ModerateResponse:
    text = payload.text
    normalized = normalize_text(text)
    score = 0.05
    reasons = []

    for phrase, weight in SPAM_WEIGHTS.items():
        if phrase in normalized:
            score = max(score, weight)
            reasons.append("Spam phrase detected.")

    links = URL_PATTERN.findall(text)
    if len(links) == 1:
        score = max(score, 0.20)
        reasons.append("External link detected.")
    elif len(links) >= 2:
        score = max(score, 0.75)
        reasons.append("Multiple links detected.")

    normalized_hash = text_hash(normalized)
    raw_hash = text_hash(text)
    if normalized_hash in payload.recent_hashes or raw_hash in payload.recent_hashes:
        score = max(score, 0.90)
        reasons.append("Duplicate of a recent comment.")

    repeat_score, repeat_reason = repeated_text_score(text)
    if repeat_score:
        score = max(score, repeat_score)
        reasons.append(repeat_reason or "")

    if len(text) > 600:
        score = max(score, 0.20)
        reasons.append("Unusually long comment.")

    score = round(min(max(score, 0.0), 1.0), 3)
    status = "pending_review" if score >= payload.threshold else "published"
    reason = " ".join(dict.fromkeys(reasons)) if reasons else None
    return ModerateResponse(status=status, spam_score=score, reason=reason)


def simulated_error(request: Request, header_mode: Optional[str]) -> Optional[str]:
    candidate = header_mode or os.getenv("SIMULATE_ERROR_MODE") or os.getenv("SIMULATE_ERROR")
    if not candidate:
        return None
    candidate = candidate.lower().strip().replace("-", "_").replace(" ", "_")
    aliases = {
        "1": "timeout",
        "true": "timeout",
        "http": "http_error",
        "503": "http_error",
        "invalid": "invalid_response",
        "timeout": "timeout",
        "http_error": "http_error",
        "invalid_response": "invalid_response",
    }
    return aliases.get(candidate)


@app.get("/health")
def health():
    return {
        "status": "ok",
        "model": "local_rule_model_v1",
        "simulate_error": os.getenv("SIMULATE_ERROR_MODE") or os.getenv("SIMULATE_ERROR"),
    }


@app.post("/v1/moderate", response_model=ModerateResponse)
def moderate(
    payload: ModerateRequest,
    request: Request,
    x_simulate_error: Optional[str] = Header(default=None, alias="X-Simulate-Error"),
):
    mode = simulated_error(request, x_simulate_error)
    if mode == "timeout":
        time.sleep(float(os.getenv("SIMULATE_TIMEOUT_SECONDS", "4")))
        raise HTTPException(status_code=504, detail="Simulated moderation timeout")
    if mode == "http_error":
        raise HTTPException(status_code=503, detail="Simulated moderation service error")
    if mode == "invalid_response":
        return JSONResponse(
            status_code=200,
            content={"status": "not_a_valid_status", "spam_score": 2.5, "reason": "Simulated invalid response"},
        )

    return score_comment(payload)
