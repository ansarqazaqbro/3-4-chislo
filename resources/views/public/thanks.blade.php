@extends('layouts.public')

@section('title', 'Спасибо за участие')

@section('content')
<div class="poll-card">
    <h1 class="poll-title">Спасибо! Ваши ответы сохранены</h1>
    <p class="poll-description">
        @if (! empty($pollTitle))
            Благодарим за участие в опросе «{{ $pollTitle }}».
        @else
            Благодарим за участие в опросе.
        @endif
    </p>
</div>
@endsection
