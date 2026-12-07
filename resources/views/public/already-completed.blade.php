@extends('layouts.public')

@section('title', 'Вы уже прошли этот опрос')

@section('content')
<div class="poll-card">
    <h1 class="poll-title">Вы уже прошли этот опрос</h1>
    <p class="poll-description">
        Ваш браузер уже отправил ответы для опроса «{{ $poll->title }}». Повторное прохождение по этой ссылке недоступно.
    </p>
</div>
@endsection
