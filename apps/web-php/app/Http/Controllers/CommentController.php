<?php

namespace App\Http\Controllers;

use App\Contracts\ModerationClientInterface;
use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Stream;
use App\Services\CommentModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    public function store(
        Request $request,
        Stream $stream,
        ModerationClientInterface $moderationClient,
        CommentModerationService $commentModeration,
    ): JsonResponse {
        $validated = $request->validate([
            'body' => ['required', 'string', 'max:2000', 'regex:/\S/u'],
            'idempotency_key' => ['nullable', 'string', 'max:255'],
        ]);

        $key = $request->header('Idempotency-Key')
            ?: ($validated['idempotency_key'] ?? null);

        if (! is_string($key) || trim($key) === '' || mb_strlen($key) > 255) {
            return response()->json([
                'message' => 'Cần cung cấp Idempotency-Key hợp lệ.',
            ], 422);
        }

        $comment = Comment::firstOrCreate(
            ['idempotency_key' => $key],
            [
                'stream_id' => $stream->id,
                'user_id' => $request->user()->id,
                'body' => trim($validated['body']),
                'status' => 'pending_review',
                'moderation_source' => 'fallback_pending',
            ],
        );

        if ($comment->stream_id !== $stream->id || $comment->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'Idempotency-Key đã được sử dụng cho một yêu cầu khác.',
            ], 409);
        }

        if ($comment->wasRecentlyCreated) {
            $commentModeration->moderate($comment, $stream, $request->user()->id, $moderationClient);
        }

        return response()->json([
            'comment' => $this->commentPayload($comment->fresh('user')),
            'duplicate' => ! $comment->wasRecentlyCreated,
        ], $comment->wasRecentlyCreated ? 201 : 200);
    }

    public function poll(Request $request, Stream $stream): JsonResponse
    {
        $validated = $request->validate([
            'after_id' => ['sometimes', 'integer', 'min:0'],
            'after_moderation_log_id' => ['sometimes', 'integer', 'min:0'],
        ]);
        $afterId = (int) ($validated['after_id'] ?? 0);
        $afterModerationLogId = (int) ($validated['after_moderation_log_id'] ?? 0);

        $published = $stream->comments()
            ->with('user:id,name')
            ->where('status', 'published')
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->limit(100)
            ->get();

        $moderationLogs = ModerationLog::query()
            ->with('comment.user')
            ->where('id', '>', $afterModerationLogId)
            ->whereHas('comment', fn ($query) => $query->where('stream_id', $stream->id))
            ->orderBy('id')
            ->limit(100)
            ->get();
        $changedComments = $moderationLogs
            ->map(fn (ModerationLog $log): ?Comment => $log->comment)
            ->filter()
            ->unique('id')
            ->values();

        $ownStatuses = $request->user()
            ? $stream->comments()
                ->where('user_id', $request->user()->id)
                ->latest('id')
                ->limit(100)
                ->get(['id', 'body', 'status', 'created_at'])
                ->sortBy('id')
                ->values()
                ->map(fn (Comment $comment): array => [
                    'id' => $comment->id,
                    'body' => $comment->status === 'published' ? $comment->body : null,
                    'status' => $comment->status,
                    'created_at' => $comment->created_at?->toIso8601String(),
                ])
            : collect();

        return response()->json([
            'comments' => $published->map(fn (Comment $comment): array => $this->commentPayload($comment)),
            'comment_updates' => $changedComments
                ->where('status', 'published')
                ->map(fn (Comment $comment): array => $this->commentPayload($comment))
                ->values(),
            'removed_ids' => $changedComments
                ->where('status', 'hidden')
                ->pluck('id')
                ->values(),
            'own_statuses' => $ownStatuses,
            'next_after_id' => max(
                $afterId,
                (int) ($published->max('id') ?? $afterId),
            ),
            'next_moderation_log_id' => max(
                $afterModerationLogId,
                (int) ($moderationLogs->max('id') ?? $afterModerationLogId),
            ),
        ]);
    }

    /**
     * @return array{id: int, author: string, body: string, status: string, created_at: ?string}
     */
    private function commentPayload(Comment $comment): array
    {
        return [
            'id' => $comment->id,
            'author' => $comment->user?->name ?? $comment->external_author_name ?? 'Khách',
            'body' => $comment->body,
            'status' => $comment->status,
            'created_at' => $comment->created_at?->toIso8601String(),
        ];
    }
}
