@extends('layouts.app')

@section('title', ($stream->exists ? 'Chỉnh sửa' : 'Tạo') . ' phòng · LiveGuard')

@section('content')
    <section class="form-card">
        <h1>{{ $stream->exists ? 'Chỉnh sửa phòng' : 'Tạo phòng livestream' }}</h1>
        <form method="POST" action="{{ $stream->exists ? route('streams.update', $stream) : route('streams.store') }}">
            @csrf
            @if ($stream->exists)
                @method('PUT')
            @endif
            <label for="title">Tên phòng</label>
            <input id="title" name="title" type="text" maxlength="255" value="{{ old('title', $stream->title) }}" required>
            <label for="description">Mô tả</label>
            <textarea id="description" name="description" rows="4" maxlength="5000">{{ old('description', $stream->description) }}</textarea>
            <label for="stream_source_url">URL nguồn MP4 hoặc HLS</label>
            <input id="stream_source_url" name="stream_source_url" type="url" value="{{ old('stream_source_url', $stream->stream_source_url) }}" required>
            <label for="spam_threshold">Ngưỡng spam (0.00 – 1.00)</label>
            <input id="spam_threshold" name="spam_threshold" type="number" min="0" max="1" step="0.01" value="{{ old('spam_threshold', $stream->spam_threshold ?? 0.60) }}" required>
            <label class="checkbox-label">
                <input type="checkbox" name="is_live" value="1" @checked(old('is_live', $stream->is_live))>
                Đang phát trực tiếp
            </label>
            <button type="submit">{{ $stream->exists ? 'Lưu thay đổi' : 'Tạo phòng' }}</button>
        </form>
    </section>
@endsection
