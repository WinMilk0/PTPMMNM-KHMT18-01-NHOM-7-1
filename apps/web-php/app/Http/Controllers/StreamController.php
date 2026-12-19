<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\ModerationLog;
use App\Models\Stream;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StreamController extends Controller
{
    public function index(Request $request): View
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($validated['q'] ?? '');
        $pattern = '%'.mb_strtolower($search).'%';

        $streams = Stream::query()
            ->with('owner:id,name')
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($pattern): void {
                $query->whereRaw('LOWER(title) LIKE ?', [$pattern])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$pattern])
                    ->orWhereHas('owner', fn ($owner) => $owner->whereRaw('LOWER(name) LIKE ?', [$pattern]));
            }))
            ->orderByDesc('is_live')
            ->orderByDesc('created_at')
            ->get();
        $commentResults = $search === ''
            ? collect()
            : Comment::query()
                ->with(['stream:id,title', 'user:id,name'])
                ->where('status', 'published')
                ->whereRaw('LOWER(body) LIKE ?', [$pattern])
                ->latest('id')
                ->limit(10)
                ->get();

        return view('streams.index', compact('streams', 'commentResults', 'search'));
    }

    public function show(Stream $stream): View
    {
        $canModerate = auth()->user()?->hasRole('moderator', 'admin') ?? false;
        $visibleStatuses = $canModerate
            ? ['published', 'pending_review', 'hidden']
            : ['published', 'pending_review'];
        $cursorQuery = $stream->comments()->whereIn('status', $visibleStatuses);
        if (! $canModerate && auth()->check()) {
            $cursorQuery->where(fn ($query) => $query->where('status', 'published')
                ->orWhere(fn ($query) => $query->where('status', 'pending_review')->where('user_id', auth()->id())));
        } elseif (! auth()->check()) {
            $cursorQuery->where('status', 'published');
        }
        $cursor = (int) $cursorQuery->max('id');
        $moderationCursor = (int) ModerationLog::query()
            ->whereHas('comment', fn ($query) => $query->where('stream_id', $stream->id))
            ->max('id');

        $comments = $stream->comments()
            ->with('user:id,name')
            ->whereIn('status', $visibleStatuses)
            ->when(! $canModerate, function ($query): void {
                $query->where(function ($query): void {
                    $query->where('status', 'published');
                    if (auth()->check()) {
                        $query->orWhere(fn ($query) => $query
                            ->where('status', 'pending_review')
                            ->where('user_id', auth()->id()));
                    }
                });
            })
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->reverse()
            ->values();

        $moderationQueue = $canModerate
            ? $stream->comments()
                ->with('user:id,name')
                ->whereIn('status', ['pending_review', 'hidden'])
                ->orderBy('created_at')
                ->limit(100)
                ->get()
            : collect();
        $moderationHistory = $canModerate
            ? ModerationLog::query()
                ->with(['actor:id,name', 'comment:id,stream_id,body'])
                ->whereHas('comment', fn ($query) => $query->where('stream_id', $stream->id))
                ->orderByDesc('id')
                ->limit(100)
                ->get()
            : collect();

        return view('streams.show', compact(
            'stream',
            'comments',
            'moderationQueue',
            'moderationHistory',
            'cursor',
            'moderationCursor',
            'canModerate',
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
