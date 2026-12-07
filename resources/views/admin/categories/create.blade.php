@extends('layouts.admin')

@section('title', 'Новая категория — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Новая категория</h1>
    <a href="{{ route('admin.categories.index') }}" class="btn btn-secondary">К списку</a>
</div>

<div class="card" style="max-width: 560px;">
    <form method="POST" action="{{ route('admin.categories.store') }}">
        @csrf
        <div class="form-group">
            <label for="title">Название категории (3–255 символов)</label>
            <input id="title" type="text" name="title" value="{{ old('title') }}" maxlength="255" class="form-control @error('title') is-invalid @enderror" required>
            @error('title')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary">Создать</button>
    </form>
</div>
@endsection
