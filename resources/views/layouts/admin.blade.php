<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Polls')</title>
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
</head>
<body>
@auth
<header class="topbar">
    <div class="topbar-inner">
        <div class="nav-links">
            <a href="{{ route('admin.polls.index') }}" class="brand">Admin Polls</a>
            <a href="{{ route('admin.polls.index') }}" class="{{ request()->routeIs('admin.polls.index', 'admin.polls.show', 'admin.polls.create', 'admin.polls.edit', 'admin.polls.links.*', 'admin.polls.responses.*', 'admin.polls.stats') ? 'active' : '' }}">Опросы</a>
            <a href="{{ route('admin.polls.trashed') }}" class="{{ request()->routeIs('admin.polls.trashed') ? 'active' : '' }}">Удалённые</a>
            <a href="{{ route('admin.categories.index') }}" class="{{ request()->routeIs('admin.categories.*') ? 'active' : '' }}">Категории</a>
            @can('import', App\Models\Poll::class)
                <a href="{{ route('admin.polls.import') }}" class="{{ request()->routeIs('admin.polls.import*') ? 'active' : '' }}">Импорт JSON</a>
            @endcan
            <a href="{{ route('admin.audit.index') }}" class="{{ request()->routeIs('admin.audit.*') ? 'active' : '' }}">Журнал действий</a>
            @can('viewAny', App\Models\ApiToken::class)
                <a href="{{ route('admin.api-tokens.index') }}" class="{{ request()->routeIs('admin.api-tokens.*') ? 'active' : '' }}">API-токены</a>
            @endcan
        </div>
        <div class="user-box">
            <span>{{ auth()->user()->name }} ({{ auth()->user()->role }}) · {{ config('polls.display_timezone') }}</span>
            <form method="POST" action="{{ route('admin.logout') }}" class="inline-form">
                @csrf
                <button type="submit" class="btn btn-sm btn-secondary">Выйти</button>
            </form>
        </div>
    </div>
</header>
@endauth

<main class="container">
    @if (session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if (session('error'))
        <div class="alert alert-error">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<script src="{{ asset('js/admin.js') }}"></script>
@stack('scripts')
</body>
</html>
