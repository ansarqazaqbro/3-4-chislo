@extends('layouts.public')

@section('title', 'Слишком много запросов (429)')

@section('content')
<div class="poll-card">
    <h1 class="poll-title">429 — Слишком много отправок</h1>
    <p class="poll-description">
        Превышен допустимый лимит отправок (10 в минуту с одного IP). Пожалуйста, повторите через {{ $retryAfter ?? 60 }} сек.
    </p>
</div>
@endsection
