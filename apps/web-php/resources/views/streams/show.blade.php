@extends('layouts.app')

@section('title', $stream->title . ' · LiveGuard')

@section('content')
    <section class="stream-heading">
        <div>
            <a class="back-link" href="{{ route('streams.index') }}">← Tất cả phòng</a>
            <div class="stream-title-row">
                <h1>{{ $stream->title }}</h1>
                <span class="live-pill {{ $stream->is_live ? 'is-live' : '' }}">
                    {{ $stream->is_live ? 'ĐANG LIVE' : 'OFFLINE' }}
                </span>
            </div>
            <p>{{ $stream->description }}</p>
            <p class="muted">Streamer: {{ $stream->owner->name }}</p>
        </div>
        @auth
            @can('update', $stream)
                <a class="button-link secondary" href="{{ route('streams.edit', $stream) }}">Chỉnh sửa phòng</a>
            @endcan
        @endauth
    </section>

    <div class="stream-layout" id="stream-app"
        data-poll-url="{{ route('streams.comments.poll', $stream) }}"
        data-store-url="{{ route('streams.comments.store', $stream) }}"
        data-after-id="{{ $cursor }}"
        data-moderation-cursor="{{ $moderationCursor }}">
        <section class="player-panel">
            @php
                $isHls = str_ends_with(strtolower(parse_url($stream->stream_source_url, PHP_URL_PATH) ?? ''), '.m3u8');
            @endphp
            <video class="video-player" controls playsinline preload="metadata">
                <source src="{{ $stream->stream_source_url }}" type="{{ $isHls ? 'application/vnd.apple.mpegurl' : 'video/mp4' }}">
                Trình duyệt không hỗ trợ phát video.
            </video>
            <p class="muted">
                Nguồn {{ $isHls ? 'HLS' : 'MP4' }}. Khả năng phát HLS phụ thuộc hỗ trợ của trình duyệt.
            </p>
        </section>

        <section class="chat-panel" aria-label="Bình luận livestream">
            <div class="chat-heading">
                <div>
                    <h2>Bình luận</h2>
                    <p class="muted">Tự cập nhật mỗi 4 giây</p>
                </div>
                <span class="live-dot" aria-hidden="true"></span>
            </div>
            <div class="comment-list" id="comment-list" aria-live="polite">
                @foreach ($comments as $comment)
                    <article class="comment" data-comment-id="{{ $comment->id }}">
                        <strong>{{ $comment->user?->name ?? $comment->external_author_name ?? 'Khách' }}</strong>
                        <p>{{ $comment->body }}</p>
                        <time>{{ $comment->created_at->format('H:i') }}</time>
                    </article>
                @endforeach
                @foreach ($ownPendingComments as $comment)
                    <article class="comment pending-comment" data-comment-id="{{ $comment->id }}">
                        <strong>Bình luận của bạn</strong>
                        <p>Đang chờ kiểm duyệt</p>
                    </article>
                @endforeach
            </div>

            @auth
                <form id="comment-form" class="comment-form">
                    @csrf
                    <label class="sr-only" for="comment-body">Nội dung bình luận</label>
                    <textarea id="comment-body" name="body" rows="2" maxlength="2000" placeholder="Viết bình luận..." required></textarea>
                    <div class="comment-form-footer">
                        <span id="comment-feedback" class="muted" role="status"></span>
                        <button type="submit">Gửi bình luận</button>
                    </div>
                </form>
            @else
                <p class="login-prompt"><a href="{{ route('login') }}">Đăng nhập</a> để gửi bình luận.</p>
            @endauth
        </section>
    </div>

    @auth
        @if ($moderationQueue->isNotEmpty())
            <section class="moderation-panel">
                <h2>Hàng chờ kiểm duyệt</h2>
                @foreach ($moderationQueue as $comment)
                    <article class="moderation-item">
                        <div>
                            <strong>{{ $comment->user?->name ?? $comment->external_author_name ?? 'Khách' }}</strong>
                            <p>{{ $comment->body }}</p>
                            <span class="muted">{{ $comment->status }} · {{ $comment->created_at->format('Y-m-d H:i') }}</span>
                        </div>
                        <div class="moderation-actions">
                            @php
                                $actions = $comment->status === 'hidden'
                                    ? ['restore' => 'Khôi phục']
                                    : ['approve' => 'Duyệt', 'hide' => 'Ẩn'];
                            @endphp
                            @foreach ($actions as $action => $label)
                                <form method="POST" action="{{ route('moderation.comments.update', [$comment, $action]) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button class="{{ $action === 'hide' ? 'danger-button' : 'small-button' }}" type="submit">{{ $label }}</button>
                                </form>
                            @endforeach
                        </div>
                    </article>
                @endforeach
            </section>
        @endif
    @endauth
@endsection

@auth
    @push('scripts')
        <script src="{{ asset('js/comments.js') }}" defer></script>
    @endpush
@endauth
