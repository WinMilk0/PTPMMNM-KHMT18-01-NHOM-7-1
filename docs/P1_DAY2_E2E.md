# P1 Day 2: Laravel–FastAPI–Neon E2E smoke run

This procedure uses a **dev/test Neon branch only**. Never run it against
production. Before starting, verify the local Laravel `.env` points to the
intended dev/test branch, `DB_CONNECTION=pgsql`, `DB_SSLMODE=require`, and
`MODERATION_DRIVER=http`. Do not paste `DB_URL`, API keys, or passwords into
source control, chat, or logs. Do not run seeders as part of this procedure.

## 1. Start services and check health

From `apps/web-php`, confirm Laravel's configured moderation endpoint and DB
branch privately, then clear cached config:

```powershell
php artisan config:clear
php artisan migrate:status
```

Start FastAPI from `apps/ai-service` in another terminal, using the project's
documented local command, then check:

```powershell
Invoke-RestMethod http://127.0.0.1:8001/health
```

The health response must contain `"status": "ok"`. Start Laravel with
`php artisan serve` from `apps/web-php`.

## 2. Create a temporary API client without displaying its key

In the Laravel PowerShell terminal, generate a one-run key in memory and store
only its SHA-256 hash in the dev/test database. The Tinker command does not
print the raw key:

```powershell
$bytes = New-Object byte[] 32
$rng = [Security.Cryptography.RandomNumberGenerator]::Create()
$rng.GetBytes($bytes)
$rng.Dispose()
$env:EXTERNAL_TEST_API_KEY = -join ($bytes | ForEach-Object { $_.ToString('x2') })
$env:EXTERNAL_TEST_CLIENT_NAME = 'p1-e2e-' + [guid]::NewGuid().ToString('N')
php artisan tinker --execute='App\Models\ApiClient::create(["name" => getenv("EXTERNAL_TEST_CLIENT_NAME"), "key_hash" => hash("sha256", getenv("EXTERNAL_TEST_API_KEY")), "is_active" => true]);'
```

Set `EXTERNAL_TEST_STREAM_ID` to an existing stream ID in the dev/test database.
Use a unique idempotency key for each new test comment:

```powershell
$env:EXTERNAL_TEST_STREAM_ID = 'REPLACE_WITH_DEV_TEST_STREAM_ID'
$key = 'p1-e2e-' + [guid]::NewGuid().ToString('N')
$headers = @{
    'X-API-Key' = $env:EXTERNAL_TEST_API_KEY
    'Idempotency-Key' = $key
}
$body = @{
    stream_id = [int]$env:EXTERNAL_TEST_STREAM_ID
    author_name = 'P1 E2E'
    body = 'Hello, this is a clean integration test comment.'
} | ConvertTo-Json
$response = Invoke-RestMethod -Method Post `
    -Uri http://127.0.0.1:8000/api/v1/external/comments `
    -Headers $headers -ContentType 'application/json' -Body $body
$response.comment.status
```

The response should be `published` when the service returns a low score. Send
the exact same request again with the same `$key`; it should return
`duplicate: true`. Reuse the key with a different body and expect HTTP 409.
These retries must not add another comment or moderation log.

## 3. Verify database persistence without printing secrets

Use the idempotency key from the current PowerShell session to query only the
comment fields and count its audit logs:

```powershell
$env:EXTERNAL_TEST_IDEMPOTENCY_KEY = $key
php artisan tinker --execute='$comment = App\Models\Comment::where("idempotency_key", getenv("EXTERNAL_TEST_IDEMPOTENCY_KEY"))->firstOrFail(); echo json_encode(["id" => $comment->id, "status" => $comment->status, "spam_score" => $comment->spam_score, "moderation_source" => $comment->moderation_source, "log_count" => $comment->moderationLogs()->count()]);'
```

Expected: one comment, `moderation_source=ai`, and exactly one
`ai_moderate` log. For a threshold test, submit a comment containing two
different URLs using a fresh idempotency key; the current local classifier
scores multiple links above the default threshold, so Laravel should persist
`pending_review`, never `hidden`.

## 4. Verify AI outage fallback

Stop FastAPI temporarily (or start it with `SIMULATE_ERROR_MODE=timeout` and
`SIMULATE_TIMEOUT_SECONDS=4`). Submit a new comment with a fresh
`Idempotency-Key`. Laravel should complete after its configured short timeout
and persist `pending_review`, `moderation_source=fallback_pending`, and exactly
one `fallback_pending` moderation log. Restore FastAPI and verify `/health`
returns `status: ok`.

## 5. Automated regression suite

From `apps/web-php`, run the feature suite. It uses an isolated SQLite test
database and fakes the HTTP transport, so it does not write to Neon:

```powershell
php artisan test
```

The focused tests cover threshold-based publication/review, compatibility with
the legacy AI `status` field, AI failure fallback, persisted audit logs,
idempotent retries, and refusal to seed demo accounts in production.

The local FastAPI implementation currently returns the legacy `status` field
and does not yet return `label`. Laravel supports that response during
transition. P2 should update FastAPI to return `spam_score`, `label`
(`normal|spam|review`), and `reason`, without deciding comment status.
