<?php

namespace App\Services;

use App\Contracts\ModerationClientInterface;
use App\DTO\ModerationDecision;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Stream;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class CommentModerationService
{
    public function moderate(
        Comment $comment,
        Stream $stream,
        ?int $authorId,
        ModerationClientInterface $moderationClient,
    ): void {
        try {
            $recentHashes = $stream->comments()
                ->where('id', '<', $comment->id)
                ->where('status', 'published')
                ->orderByDesc('id')
                ->limit(10)
                ->pluck('body')
                ->map(fn (string $body): string => 'sha256:'.hash('sha256', $body))
                ->values()
                ->all();

            $decision = $moderationClient->moderate([
                'comment_id' => $comment->id,
                'stream_id' => $stream->id,
                'author_id' => $authorId,
                'text' => $comment->body,
                'threshold' => (float) $stream->spam_threshold,
                'recent_hashes' => $recentHashes,
            ]);
        } catch (Throwable $exception) {
            Log::warning('AI moderation failed; comment held for manual review.', [
                'comment_id' => $comment->id,
                'exception_type' => $exception::class,
            ]);

            $this->persistDecision(
                $comment,
                status: 'pending_review',
                spamScore: null,
                source: 'fallback_pending',
                action: 'fallback_pending',
                reason: 'AI moderation was unavailable; manual review is required.',
            );

            return;
        }

        $this->persistDecision(
            $comment,
            status: $decision->spamScore >= (float) $stream->spam_threshold
                ? 'pending_review'
                : 'published',
            spamScore: $decision->spamScore,
            source: 'ai',
            action: 'ai_moderate',
            reason: $this->decisionReason($decision),
        );
    }

    private function decisionReason(ModerationDecision $decision): ?string
    {
        if ($decision->label === null) {
            return $decision->reason;
        }

        return 'AI label: '.$decision->label
            .($decision->reason === null ? '' : '. '.$decision->reason);
    }

    private function persistDecision(
        Comment $comment,
        string $status,
        ?float $spamScore,
        string $source,
        string $action,
        ?string $reason,
    ): void {
        DB::transaction(function () use ($comment, $status, $spamScore, $source, $action, $reason): void {
            $lockedComment = Comment::query()->lockForUpdate()->findOrFail($comment->id);
            $oldStatus = $lockedComment->status;
            $oldReason = $lockedComment->moderationLogs()->latest('id')->value('new_reason');

            $lockedComment->forceFill([
                'status' => $status,
                'spam_score' => $spamScore,
                'moderation_source' => $source,
            ])->save();

            ModerationLog::create([
                'comment_id' => $lockedComment->id,
                'actor_id' => null,
                'action' => $action,
                'old_status' => $oldStatus,
                'new_status' => $status,
                'old_reason' => $oldReason,
                'new_reason' => $reason,
            ]);
        });

        $comment->refresh();
    }
}
