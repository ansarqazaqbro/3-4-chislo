@extends('layouts.public')

@section('title', 'Доступ запрещён (403)')

@section('content')
<div class="poll-card">
    <h1 class="poll-title">403 — Доступ запрещён</h1>
    <p class="poll-description">{{ $exception->getMessage() ?: 'У вас недостаточно прав для выполнения этого действия.' }}</p>
</div>
@endsection
