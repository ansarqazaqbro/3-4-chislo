@extends('layouts.public')

@section('title', $title)

@section('content')
<div class="poll-card">
    <h1 class="poll-title">{{ $title }}</h1>
    <p class="poll-description">{{ $message }}</p>
    @if ($startsAt !== null)
        <p class="poll-description">
            Дата и время начала ({{ config('polls.display_timezone') }}):
            <strong>{{ \App\Support\TimezoneHelper::formatDisplay($startsAt) }}</strong>
        </p>
    @endif
</div>
@endsection
