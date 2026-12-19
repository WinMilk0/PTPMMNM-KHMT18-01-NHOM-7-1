@extends('layouts.app')

@section('title', 'Livestream · LiveGuard')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">CORE PLATFORM</p>
            <h1>{{ $search !== '' ? 'Kết quả tìm kiếm' : 'Phòng livestream' }}</h1>
            <p>{{ $search !== '' ? 'Kết quả cho “'.$search.'”.' : 'Theo dõi nội dung trực tiếp và bình luận đã qua kiểm duyệt.' }}</p>
        </div>
        @auth
            @if (auth()->user()->hasRole('streamer', 'admin'))
                <a class="button-link" href="{{ route('streams.create') }}">Tạo phòng</a>
            @endif
        @endauth
    </section>

    @if ($streams->isNotEmpty())
        @if ($search !== '')
            <h2 class="section-title">Livestream</h2>
        @endif
        <section class="stream-grid" aria-label="Danh sách phòng livestream">
            @foreach ($streams as $stream)
                <article class="stream-card">
                    <a href="{{ route('streams.show', $stream) }}" class="stream-card-link">
                        <div class="stream-card-top">
                            <span class="live-pill {{ $stream->is_live ? 'is-live' : '' }}">
                                {{ $stream->is_live ? 'ĐANG LIVE' : 'OFFLINE' }}
                            </span>
                            <span class="stream-type">
                                {{ str_ends_with(strtolower(parse_url($stream->stream_source_url, PHP_URL_PATH) ?? ''), '.m3u8') ? 'HLS' : 'VIDEO' }}
                            </span>
                        </div>
                        <h2>{{ $stream->title }}</h2>
                        <p>{{ $stream->description ?: 'Chưa có mô tả.' }}</p>
                    </a>
                    <div class="stream-card-footer">
                        <span>Streamer: {{ $stream->owner->name }}</span>
                        @auth
                            @if ((int) $stream->owner_id === (int) auth()->id() || auth()->user()->hasRole('admin'))
                                <a href="{{ route('streams.edit', $stream) }}">Chỉnh sửa</a>
                            @endif
                        @endauth
                    </div>
                </article>
            @endforeach
        </section>
    @endif

    @if ($commentResults->isNotEmpty())
        <section class="search-comments">
            <h2 class="section-title">Bình luận công khai</h2>
            <div class="search-result-list">
                @foreach ($commentResults as $comment)
                    <a class="search-result" href="{{ route('streams.show', $comment->stream).'#chat' }}">
                        <span class="search-result-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($comment->user?->name ?? $comment->external_author_name ?? 'K', 0, 1)) }}</span>
                        <span class="search-result-copy">
                            <strong>{{ $comment->user?->name ?? $comment->external_author_name ?? 'Khách' }} · {{ $comment->stream->title }}</strong>
                            <span>{{ $comment->body }}</span>
                        </span>
                        <time>{{ $comment->created_at->format('d/m H:i') }}</time>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($streams->isEmpty() && $commentResults->isEmpty())
        <div class="empty-state">
            {{ $search !== '' ? 'Không tìm thấy livestream hoặc bình luận công khai phù hợp.' : 'Chưa có phòng livestream.' }}
            @if ($search === '' && auth()->check() && auth()->user()->hasRole('streamer', 'admin'))
                <a href="{{ route('streams.create') }}">Tạo phòng đầu tiên</a>
            @endif
        </div>
    @endif
@endsection
