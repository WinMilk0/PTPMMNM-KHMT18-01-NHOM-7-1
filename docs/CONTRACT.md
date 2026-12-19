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

The Laravel `ModerationClientInterface` is the integration seam. Select the
local `MockModerationClient` or `HttpModerationClient` with
`MODERATION_DRIVER=mock|http`. Transport failures and invalid responses are
held for manual review with `moderation_source=fallback_pending`.

## PostgreSQL tables

| Table | Core columns |
|---|---|
| `users` | `id`, `name`, `email`, `password`, `role` (`viewer`, `streamer`, `moderator`, `admin`) |
| `streams` | `id`, `owner_id`, `title`, `description`, `stream_source_url`, `is_live`, `spam_threshold` |
| `comments` | `id`, `stream_id`, nullable `user_id`, nullable `external_author_name`, `body`, `status` (`published`, `pending_review`, `hidden`), nullable `spam_score`, `moderation_source` (`ai`, `manual`, `fallback_pending`), unique `idempotency_key`, timestamps |
| `moderation_logs` | `id`, `comment_id`, nullable `actor_id`, `action`, `old_status`, `new_status`, `old_reason`, `new_reason`, `created_at` |
| `api_clients` | `id`, `name`, unique `key_hash`, `is_active`, `created_at` |

The public feed is ordered by `comments.id` and exposes only `published`
comments. Polling uses `after_id` for new comments and
`after_moderation_log_id` for status transitions, so an approved older comment
can enter an already-open feed and a hidden comment can be removed from it. A
user may additionally receive their own `pending_review` comments as status
updates. `hidden` comments are never part of the public feed.

## External comment API

`POST /api/v1/external/comments` accepts JSON:

```json
{
  "stream_id": 12,
  "author_name": "External viewer",
  "body": "Hello from an external integration"
}
```

External integrations authenticate with `X-API-Key`. The SHA-256 hash of the
supplied key must match an active `api_clients.key_hash` record. Each comment
write must include a unique `Idempotency-Key` header; retries with the same key
and content return the original comment rather than creating a duplicate.
Reusing a key with different content returns HTTP 409. Successful responses
contain `comment` (`id`, `stream_id`, `author_name`, `body`, `status`,
`created_at`) and a `duplicate` boolean. Invalid authentication returns 401,
validation errors return 422, and AI outages fail closed to
`pending_review`/`fallback_pending`. Never store or log the raw API key.

Generate a random API key outside the application and store only its hash:

```php
$rawKey = bin2hex(random_bytes(32));
App\Models\ApiClient::create([
    'name' => 'Integration name',
    'key_hash' => hash('sha256', $rawKey),
    'is_active' => true,
]);
```

Deliver `$rawKey` to the integration through a secret manager; it cannot be
retrieved from the database later.

## Moderation and audit

The authenticated moderation queue is `/moderation`. Filters are
`stream_id`, `status`, `from`, and `to`; pagination preserves the active
filters. Approve, hide, and restore actions append `moderation_logs` records,
including the previous and new statuses and reasons. Admin-only statistics
are available at `/admin/statistics`.
