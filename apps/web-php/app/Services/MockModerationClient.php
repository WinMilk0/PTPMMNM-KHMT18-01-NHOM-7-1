<?php

namespace App\Services;

use App\Contracts\ModerationClientInterface;
use App\DTO\ModerationDecision;

class MockModerationClient implements ModerationClientInterface
{
    public function moderate(array $payload): ModerationDecision
    {
        $text = mb_strtolower($payload['text']);
        $spamPatterns = [
            '/\bfree\s+money\b/u',
            '/\bcrypto\s+giveaway\b/u',
            '/\bclick\s+here\b/u',
            '/(?:https?:\/\/\S+\s*){2,}/u',
        ];
        $isSpam = collect($spamPatterns)->contains(
            fn (string $pattern): bool => preg_match($pattern, $text) === 1
        );
        $score = $isSpam ? 0.92 : 0.05;

        return new ModerationDecision(
            status: $score >= $payload['threshold'] ? 'pending_review' : 'published',
            spamScore: $score,
            reason: $isSpam ? 'Mock moderation detected a spam pattern.' : null,
        );
    }
}
