@extends('layouts.admin')

@section('title', 'Создание опроса — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Новый опрос</h1>
    <a href="{{ route('admin.polls.index') }}" class="btn btn-secondary">К списку</a>
</div>

<form method="POST" action="{{ route('admin.polls.store') }}">
    @csrf
    @include('admin.polls._form', ['poll' => null])
    <button type="submit" class="btn btn-primary">Создать черновик</button>
</form>
@endsection
