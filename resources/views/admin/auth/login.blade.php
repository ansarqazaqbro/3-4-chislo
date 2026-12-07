@extends('layouts.admin')

@section('title', 'Вход в панель управления — Admin Polls')

@section('content')
<div class="login-wrapper">
    <div class="card">
        <h1 class="card-title" style="font-size: 20px;">Вход в Admin Polls</h1>

        @if (session('lockout_seconds'))
            <div class="alert alert-warning">
                Превышено число попыток входа. Повторите через <strong id="lockout-timer">{{ session('lockout_seconds') }}</strong> сек.
            </div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('admin.login.store') }}">
            @csrf
            <div class="form-group">
                <label for="login">Логин</label>
                <input id="login" type="text" name="login" value="{{ old('login') }}" class="form-control @error('login') is-invalid @enderror" required autofocus>
            </div>
            <div class="form-group">
                <label for="password">Пароль</label>
                <input id="password" type="password" name="password" class="form-control @error('password') is-invalid @enderror" required>
            </div>
            <button type="submit" class="btn btn-primary" style="width: 100%;">Войти</button>
        </form>
    </div>
</div>
@endsection

@push('scripts')
@if (session('lockout_seconds'))
<script>
document.addEventListener('DOMContentLoaded', () => {
    const el = document.getElementById('lockout-timer');
    if (!el) return;
    let remaining = parseInt(el.textContent, 10);
    const timer = setInterval(() => {
        remaining -= 1;
        if (remaining <= 0) {
            clearInterval(timer);
            el.textContent = '0';
            return;
        }
        el.textContent = String(remaining);
    }, 1000);
});
</script>
@endif
@endpush
