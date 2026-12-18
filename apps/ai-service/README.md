# AI moderation service contract

This folder is reserved for the separate Python FastAPI service. The initial
integration endpoint is `POST /v1/moderate`; no model or AI implementation is
included in this core-platform bootstrap.

The Laravel application sends:

```json
{
  "comment_id": 42,
  "stream_id": 12,
  "author_id": 34,
  "text": "Comment text",
  "threshold": 0.6,
  "recent_hashes": []
}
```

`author_id` may be `null` for external comments. `recent_hashes` contains
hashes only, not raw comment text.

Return HTTP 200 with:

```json
{
  "status": "published",
  "spam_score": 0.08,
  "reason": null
}
```

`status` must be `published` or `pending_review`, `spam_score` must be between
0 and 1, and `reason` is nullable. The Laravel client timeout is configured
with `AI_SERVICE_TIMEOUT` (seconds; default 3). On timeout, transport failure,
or invalid response, Laravel fails closed and records
`pending_review`/`fallback_pending`.

See [`../../docs/CONTRACT.md`](../../docs/CONTRACT.md) for shared table,
status, and external API contracts.
