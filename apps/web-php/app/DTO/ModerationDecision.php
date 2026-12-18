<?php

namespace App\DTO;

final readonly class ModerationDecision
{
    public function __construct(
        public string $status,
        public float $spamScore,
        public ?string $reason = null,
    ) {
        if (! in_array($status, ['published', 'pending_review'], true)) {
            throw new \InvalidArgumentException('Unsupported moderation status.');
        }

        if ($spamScore < 0 || $spamScore > 1) {
            throw new \InvalidArgumentException('Spam score must be between 0 and 1.');
        }
    }
}
