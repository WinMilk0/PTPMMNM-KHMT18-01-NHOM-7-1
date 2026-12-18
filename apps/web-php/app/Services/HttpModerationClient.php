<?php

namespace App\Services;

use App\Contracts\ModerationClientInterface;
use App\DTO\ModerationDecision;
use Illuminate\Support\Facades\Http;

class HttpModerationClient implements ModerationClientInterface
{
    public function moderate(array $payload): ModerationDecision
    {
        $baseUrl = rtrim((string) config('services.moderation.url'), '/');
        $timeout = max(1, (int) config('services.moderation.timeout', 3));

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->post($baseUrl.'/v1/moderate', $payload);

        if (! $response->successful()) {
            throw new \RuntimeException(
                'AI moderation service returned HTTP '.$response->status()
            );
        }

        $body = $response->json();
        if (! is_array($body)) {
            throw new \UnexpectedValueException('AI moderation service returned invalid JSON.');
        }

        $status = $body['status'] ?? null;
        $spamScore = $body['spam_score'] ?? null;
        $reason = $body['reason'] ?? null;

        if (! in_array($status, ['published', 'pending_review'], true)) {
            throw new \UnexpectedValueException('AI moderation service returned an invalid status.');
        }

        if (! is_int($spamScore) && ! is_float($spamScore)) {
            throw new \UnexpectedValueException('AI moderation service returned an invalid spam score.');
        }

        $spamScore = (float) $spamScore;
        if ($spamScore < 0 || $spamScore > 1) {
            throw new \UnexpectedValueException('AI moderation service returned an invalid spam score.');
        }

        if ($reason !== null && ! is_string($reason)) {
            throw new \UnexpectedValueException('AI moderation service returned an invalid reason.');
        }

        return new ModerationDecision(
            status: $status,
            spamScore: $spamScore,
            reason: $reason,
        );
    }
}
