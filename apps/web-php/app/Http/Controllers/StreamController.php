<?php

namespace App\Http\Controllers;

use App\Models\ModerationLog;
use App\Models\Stream;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StreamController extends Controller
{
    public function index(): View
    {
        $streams = Stream::query()
            ->with('owner:id,name')
            ->orderByDesc('is_live')
            ->orderByDesc('created_at')
            ->get();

        return view('streams.index', compact('streams'));
    }

    public function show(Stream $stream): View
    {
        $cursor = (int) $stream->comments()
            ->where('status', 'published')
            ->max('id');
        $moderationCursor = (int) ModerationLog::query()
            ->whereHas('comment', fn ($query) => $query->where('stream_id', $stream->id))
            ->max('id');

        $comments = $stream->comments()
            ->with('user:id,name')
            ->where('status', 'published')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->reverse()
            ->values();

        $ownPendingComments = auth()->check()
            ? $stream->comments()
                ->where('user_id', auth()->id())
                ->where('status', 'pending_review')
                ->orderBy('id')
                ->get(['id', 'status', 'created_at'])
            : collect();

        $moderationQueue = auth()->user()?->hasRole('moderator', 'admin')
            ? $stream->comments()
                ->with('user:id,name')
                ->whereIn('status', ['pending_review', 'hidden'])
                ->orderBy('created_at')
                ->limit(100)
                ->get()
            : collect();

        return view('streams.show', compact(
            'stream',
            'comments',
            'ownPendingComments',
            'moderationQueue',
            'cursor',
            'moderationCursor',
        ));
    }

    public function create(): View
    {
        $this->authorize('create', Stream::class);

        return view('streams.form', ['stream' => new Stream]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Stream::class);

        $stream = Stream::create([
            ...$this->validatedStream($request),
            'owner_id' => $request->user()->id,
        ]);

        return redirect()->route('streams.show', $stream)
            ->with('status', 'Đã tạo phòng livestream.');
    }

    public function edit(Stream $stream): View
    {
        $this->authorize('update', $stream);

        return view('streams.form', compact('stream'));
    }

    public function update(Request $request, Stream $stream): RedirectResponse
    {
        $this->authorize('update', $stream);
        $stream->update($this->validatedStream($request));

        return redirect()->route('streams.show', $stream)
            ->with('status', 'Đã cập nhật phòng livestream.');
    }

    /**
     * @return array{title: string, description: ?string, stream_source_url: string, is_live: bool, spam_threshold: float}
     */
    private function validatedStream(Request $request): array
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'stream_source_url' => ['required', 'url:http,https', 'max:2048'],
            'is_live' => ['sometimes', 'boolean'],
            'spam_threshold' => ['required', 'numeric', 'between:0,1'],
        ]);

        return [
            ...$validated,
            'is_live' => (bool) ($validated['is_live'] ?? false),
            'spam_threshold' => (float) $validated['spam_threshold'],
        ];
    }
}
