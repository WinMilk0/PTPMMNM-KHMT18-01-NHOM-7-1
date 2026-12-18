<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\ModerationLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ModerationController extends Controller
{
    public function update(Request $request, Comment $comment, string $action): RedirectResponse
    {
        $this->authorize('moderate', $comment);

        $nextStatus = match ($action) {
            'approve', 'restore' => 'published',
            'hide' => 'hidden',
            default => abort(404),
        };

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($comment, $request, $action, $nextStatus, $validated): void {
            $lockedComment = Comment::query()->lockForUpdate()->findOrFail($comment->id);
            $oldStatus = $lockedComment->status;
            $oldReason = $lockedComment->moderationLogs()->orderByDesc('id')->value('new_reason');

            $lockedComment->update([
                'status' => $nextStatus,
                'moderation_source' => 'manual',
            ]);

            ModerationLog::create([
                'comment_id' => $lockedComment->id,
                'actor_id' => $request->user()->id,
                'action' => $action,
                'old_status' => $oldStatus,
                'new_status' => $nextStatus,
                'old_reason' => $oldReason,
                'new_reason' => $validated['reason'] ?? null,
            ]);
        });

        return back()->with('status', 'Đã cập nhật trạng thái bình luận.');
    }
}
