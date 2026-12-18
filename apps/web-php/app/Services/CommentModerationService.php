<?php

namespace App\Services;

use App\Contracts\ModerationClientInterface;
use App\Models\Comment;
use App\Models\Stream;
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

            $comment->forceFill([
                'status' => $decision->status,
                'spam_score' => $decision->spamScore,
                'moderation_source' => 'ai',
            ])->save();
        } catch (Throwable $exception) {
            report($exception);
            $comment->forceFill([
                'status' => 'pending_review',
                'moderation_source' => 'fallback_pending',
            ])->save();
        }
    }
}
