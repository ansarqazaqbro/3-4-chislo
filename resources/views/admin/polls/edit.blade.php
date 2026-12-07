@extends('layouts.admin')

@section('title', 'Редактирование опроса — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Редактирование: {{ $poll->title }}</h1>
    <div class="page-actions">
        <a href="{{ route('admin.polls.show', $poll) }}" class="btn btn-secondary">Просмотр</a>
        <a href="{{ route('admin.polls.index') }}" class="btn btn-secondary">К списку</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.polls.update', $poll) }}">
    @csrf
    @method('PUT')
    @include('admin.polls._form', ['poll' => $poll])
    <button type="submit" class="btn btn-primary">Сохранить изменения</button>
</form>
@endsection
