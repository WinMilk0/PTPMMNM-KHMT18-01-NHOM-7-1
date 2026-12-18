# Core Platform Contracts

## Moderation service

The web application calls `POST {AI_SERVICE_URL}/v1/moderate` with JSON and a
timeout no longer than the configured `AI_SERVICE_TIMEOUT`.

Request:

```json
{
  "comment_id": 42,
  "stream_id": 12,
  "author_id": 34,
  "text": "Bình luận cần kiểm duyệt",
  "threshold": 0.6,
  "recent_hashes": ["sha256:4e07408562bedb8b60ce05c1decfe3ad16b72230967de01f640b7e4729b49fce"]
}
```

`comment_id` and `stream_id` are database integer IDs. `author_id` is nullable
for comments submitted by an external API client.
`recent_hashes` contains hashes only, never raw recent comment text.

Successful response:

```json
{
  "status": "published",
  "spam_score": 0.08,
  "reason": null
}
```

`status` is `published` or `pending_review`; `spam_score` is a number from 0
through 1; `reason` is an optional human-readable explanation. Invalid
responses, timeouts, or unavailable AI service must not publish a comment
without a decision: the web application stores it as `pending_review` with
`moderation_source=fallback_pending`.

The Laravel `ModerationClientInterface` is the integration seam. The current
`MockModerationClient` implements that interface; a future HTTP client should
preserve the request and response shape above.

## PostgreSQL tables

| Table | Core columns |
|---|---|
| `users` | `id`, `name`, `email`, `password`, `role` (`viewer`, `streamer`, `moderator`, `admin`) |
| `streams` | `id`, `owner_id`, `title`, `description`, `stream_source_url`, `is_live`, `spam_threshold` |
| `comments` | `id`, `stream_id`, nullable `user_id`, nullable `external_author_name`, `body`, `status` (`published`, `pending_review`, `hidden`), nullable `spam_score`, `moderation_source` (`ai`, `manual`, `fallback_pending`), unique `idempotency_key`, timestamps |
| `moderation_logs` | `id`, `comment_id`, nullable `actor_id`, `action`, `old_status`, `new_status`, `old_reason`, `new_reason`, `created_at` |
| `api_clients` | `id`, `name`, unique `key_hash`, `is_active`, `created_at` |

The public feed is ordered by `comments.id` and exposes only `published`
comments. A user may additionally receive their own `pending_review` comments
as status updates. `hidden` comments are never part of the public feed.

## External comment API

External integrations authenticate with `X-API-Key`. The supplied key is
compared against a server-side hash and must belong to an active `api_clients`
record. Each comment write must include a unique `Idempotency-Key` header;
retries with the same key return the original comment rather than creating a
duplicate. Never store or log the raw API key.
