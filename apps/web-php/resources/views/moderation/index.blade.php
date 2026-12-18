@extends('layouts.app')

@section('title', 'Hàng chờ kiểm duyệt · LiveGuard')

@section('content')
    <section class="page-heading">
        <h1>Hàng chờ kiểm duyệt</h1>
        <p class="muted">Lọc bình luận theo phòng, thời gian và trạng thái; lịch sử thao tác nằm dưới mỗi bình luận.</p>
    </section>

    <form method="GET" action="{{ route('moderation.index') }}" class="filter-form">
        <label>
            Phòng
            <select name="stream_id">
                <option value="">Tất cả phòng</option>
                @foreach ($streams as $stream)
                    <option value="{{ $stream->id }}" @selected(($filters['stream_id'] ?? '') == $stream->id)>{{ $stream->title }}</option>
                @endforeach
            </select>
        </label>
        <label>
            Trạng thái
            <select name="status">
                <option value="">Tất cả trạng thái</option>
                @foreach (['pending_review' => 'Chờ duyệt', 'published' => 'Đã đăng', 'hidden' => 'Đã ẩn'] as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Từ ngày <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
        <label>Đến ngày <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
        <button type="submit">Lọc</button>
        <a class="button-link secondary" href="{{ route('moderation.index') }}">Xóa lọc</a>
    </form>

    <section class="moderation-panel" aria-live="polite">
        @forelse ($comments as $comment)
            <article class="moderation-item">
                <div>
                    <strong>{{ $comment->user?->name ?? $comment->external_author_name ?? 'Khách' }}</strong>
                    <span class="muted"> · {{ $comment->stream->title }} · {{ $comment->created_at->format('Y-m-d H:i') }}</span>
                    <p>{{ $comment->body }}</p>
                    <span class="muted">{{ $comment->status }} · Nguồn: {{ $comment->moderation_source }}
                        @if ($comment->spam_score !== null)
                            · Điểm spam: {{ number_format($comment->spam_score, 3) }}
                        @endif
                    </span>
                    @if ($comment->moderationLogs->isNotEmpty())
                        <details>
                            <summary>Lịch sử kiểm duyệt ({{ $comment->moderationLogs->count() }})</summary>
                            <ul>
                                @foreach ($comment->moderationLogs as $log)
                                    <li>
                                        {{ $log->created_at->format('Y-m-d H:i') }} —
                                        {{ $log->actor?->name ?? 'Tài khoản đã xóa' }}:
                                        {{ $log->action }} ({{ $log->old_status ?? '—' }} → {{ $log->new_status ?? '—' }})
                                        @if ($log->old_reason)
                                            · Lý do trước: {{ $log->old_reason }}
                                        @endif
                                        @if ($log->new_reason)
                                            · Lý do: {{ $log->new_reason }}
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </div>
                <div class="moderation-actions">
                        @if ($comment->status === 'pending_review')
                            <form method="POST" action="{{ route('moderation.comments.update', [$comment, 'approve']) }}">
                                @csrf
                                @method('PATCH')
                                <input name="reason" maxlength="1000" placeholder="Lý do (không bắt buộc)" aria-label="Lý do duyệt">
                                <button class="small-button" type="submit">Duyệt</button>
                            </form>
                        @endif
                        @if ($comment->status === 'hidden')
                            <form method="POST" action="{{ route('moderation.comments.update', [$comment, 'restore']) }}">
                                @csrf
                                @method('PATCH')
                                <input name="reason" maxlength="1000" placeholder="Lý do (không bắt buộc)" aria-label="Lý do khôi phục">
                                <button class="small-button" type="submit">Khôi phục</button>
                            </form>
                        @elseif ($comment->status !== 'hidden')
                            <form method="POST" action="{{ route('moderation.comments.update', [$comment, 'hide']) }}">
                                @csrf
                                @method('PATCH')
                                <input name="reason" maxlength="1000" placeholder="Lý do (không bắt buộc)" aria-label="Lý do ẩn">
                                <button class="danger-button" type="submit">Ẩn</button>
                            </form>
                        @endif
                </div>
            </article>
        @empty
            <p class="muted">Không có bình luận phù hợp bộ lọc.</p>
        @endforelse
        {{ $comments->links() }}
    </section>
@endsection
