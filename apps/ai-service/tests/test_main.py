import json
import urllib.error
from io import BytesIO
from unittest import TestCase
from unittest.mock import patch

from fastapi import HTTPException

from main import (
    LocalModelResult,
    ModerateRequest,
    analyze_with_local_model,
    score_comment,
)


class LocalModerationTests(TestCase):
    def test_local_model_request_uses_configured_ollama_model(self):
        response = BytesIO(json.dumps({
            "message": {
                "content": json.dumps({"spam_score": 0.12, "reason": None}),
            },
        }).encode("utf-8"))

        with patch("main.urllib.request.urlopen", return_value=response) as urlopen:
            result = analyze_with_local_model("Xin chào mọi người")

        request = urlopen.call_args.args[0]
        request_body = json.loads(request.data)
        self.assertEqual(request.full_url, "http://127.0.0.1:11434/api/chat")
        self.assertEqual(request_body["model"], "qwen2.5:3b")
        self.assertFalse(request_body["stream"])
        self.assertEqual(result.spam_score, 0.12)

    def test_multiple_link_rule_can_raise_model_score(self):
        payload = ModerateRequest(
            comment_id=1,
            stream_id=1,
            text="https://first.example https://second.example",
            threshold=0.6,
        )

        result = score_comment(payload, LocalModelResult(spam_score=0.05))

        self.assertEqual(result.status, "pending_review")
        self.assertEqual(result.spam_score, 0.75)
        self.assertEqual(result.reason, "Multiple links detected.")

    def test_unavailable_ollama_fails_closed_with_service_error(self):
        with patch(
            "main.urllib.request.urlopen",
            side_effect=urllib.error.URLError("connection refused"),
        ):
            with self.assertRaises(HTTPException) as raised:
                analyze_with_local_model("A harmless comment")

        self.assertEqual(raised.exception.status_code, 503)
