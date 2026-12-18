<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Livestream Moderation')</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('head')
</head>
<body>
    <header class="site-header">
        <a class="brand" href="{{ route('streams.index') }}">LiveGuard</a>
        <nav aria-label="Điều hướng chính">
            <a href="{{ route('streams.index') }}">Livestream</a>
            @auth
                @if (auth()->user()->hasRole('streamer', 'admin'))
                    <a href="{{ route('streams.create') }}">Tạo phòng</a>
                @endif
                @if (auth()->user()->hasRole('moderator', 'admin'))
                    <a href="{{ route('moderation.index') }}">Kiểm duyệt</a>
                @endif
                @if (auth()->user()->hasRole('admin'))
                    <a href="{{ route('admin.statistics') }}">Thống kê</a>
                @endif
                <span class="nav-user">{{ auth()->user()->name }} · {{ auth()->user()->role }}</span>
                <form method="POST" action="{{ route('logout') }}" class="inline-form">
                    @csrf
                    <button class="link-button" type="submit">Đăng xuất</button>
                </form>
            @else
                <a href="{{ route('login') }}">Đăng nhập</a>
                <a href="{{ route('register') }}">Đăng ký</a>
            @endauth
        </nav>
    </header>
    <main class="container">
        @if (session('status'))
            <p class="notice success" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="notice error" role="alert">
                <p>Vui lòng kiểm tra lại thông tin:</p>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @yield('content')
    </main>
    @stack('scripts')
</body>
</html>
