<?php

if ($argc !== 5) {
    fwrite(STDERR, "Usage: php client.php <stream_id> <author_name> <body> <idempotency_key>\n");
    exit(2);
}

$apiUrl = getenv('LIVEGUARD_API_URL') ?: 'http://127.0.0.1:8000/api/v1/external/comments';
$apiKey = getenv('LIVEGUARD_API_KEY');
if (! is_string($apiKey) || $apiKey === '') {
    fwrite(STDERR, "Set LIVEGUARD_API_KEY in the environment.\n");
    exit(2);
}

$payload = json_encode([
    'stream_id' => filter_var($argv[1], FILTER_VALIDATE_INT),
    'author_name' => $argv[2],
    'body' => $argv[3],
], JSON_THROW_ON_ERROR);

$request = curl_init($apiUrl);
if ($request === false) {
    fwrite(STDERR, "Could not initialize the HTTP request.\n");
    exit(1);
}

curl_setopt_array($request, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        'X-API-Key: '.$apiKey,
        'Idempotency-Key: '.$argv[4],
    ],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 8,
]);

$responseBody = curl_exec($request);
if ($responseBody === false) {
    $error = curl_error($request);
    curl_close($request);
    fwrite(STDERR, "Request failed: {$error}\n");
    exit(1);
}

$statusCode = curl_getinfo($request, CURLINFO_RESPONSE_CODE);
curl_close($request);
fwrite(STDOUT, "HTTP {$statusCode}\n{$responseBody}\n");
exit($statusCode >= 200 && $statusCode < 300 ? 0 : 1);
