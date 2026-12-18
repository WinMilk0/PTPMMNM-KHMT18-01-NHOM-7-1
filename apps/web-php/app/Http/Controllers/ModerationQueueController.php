<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Stream;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ModerationQueueController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->hasRole('moderator', 'admin'), 403);

        $toRules = ['nullable', 'date'];
        if ($request->filled('from')) {
            $toRules[] = 'after_or_equal:from';
        }

        $filters = $request->validate([
            'stream_id' => ['nullable', 'integer', 'exists:streams,id'],
            'status' => ['nullable', 'in:pending_review,published,hidden'],
            'from' => ['nullable', 'date'],
            'to' => $toRules,
        ]);

        $comments = Comment::query()
            ->with(['stream:id,title', 'user:id,name', 'moderationLogs' => fn ($query) => $query
                ->with('actor:id,name')
                ->orderByDesc('id')])
            ->when($filters['stream_id'] ?? null, fn ($query, $streamId) => $query->where('stream_id', $streamId))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->orderByDesc('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('moderation.index', [
            'comments' => $comments,
            'streams' => Stream::query()->orderBy('title')->get(['id', 'title']),
            'filters' => $filters,
        ]);
    }
}
