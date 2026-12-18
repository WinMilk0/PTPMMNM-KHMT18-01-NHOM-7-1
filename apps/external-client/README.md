# External comment API example

`client.php` is a dependency-free CLI reference client for
`POST /api/v1/external/comments`.

Requirements: PHP 8.2+ with the cURL extension, a running LiveGuard web app,
an active stream, and an API key provisioned by an administrator. The raw key
is supplied only through the process environment:

```powershell
$env:LIVEGUARD_API_KEY = "<key delivered by the administrator>"
$env:LIVEGUARD_API_URL = "http://127.0.0.1:8000/api/v1/external/comments"
php .\client.php 1 "Partner site" "Hello from the partner site" "unique-retry-key"
```

Use the same idempotency key when retrying the same comment after a timeout.
Use a new key for a new comment. The response includes the resulting comment
status (`published` or `pending_review`) and whether it was a retry. The
service never returns or stores the raw API key.

The shared request/response contract and API-key provisioning notes are in
[`../../docs/CONTRACT.md`](../../docs/CONTRACT.md).
