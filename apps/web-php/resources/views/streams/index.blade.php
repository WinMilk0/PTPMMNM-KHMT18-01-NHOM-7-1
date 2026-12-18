@extends('layouts.app')

@section('title', 'Livestream · LiveGuard')

@section('content')
    <section class="page-heading">
        <div>
            <p class="eyebrow">CORE PLATFORM</p>
            <h1>Phòng livestream</h1>
            <p>Theo dõi nội dung trực tiếp và bình luận đã qua kiểm duyệt.</p>
        </div>
        @auth
            @if (auth()->user()->hasRole('streamer', 'admin'))
                <a class="button-link" href="{{ route('streams.create') }}">Tạo phòng</a>
            @endif
        @endauth
    </section>

    @if ($streams->isEmpty())
        <div class="empty-state">Chưa có phòng livestream. Hãy tạo phòng đầu tiên.</div>
    @else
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
@endsection
