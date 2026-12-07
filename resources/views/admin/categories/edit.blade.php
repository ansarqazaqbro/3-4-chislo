@extends('layouts.admin')

@section('title', 'Редактирование категории — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Редактирование категории</h1>
    <a href="{{ route('admin.categories.index') }}" class="btn btn-secondary">К списку</a>
</div>

<div class="card" style="max-width: 560px;">
    <form method="POST" action="{{ route('admin.categories.update', $category) }}">
        @csrf
        @method('PUT')
        <div class="form-group">
            <label for="title">Название категории (3–255 символов)</label>
            <input id="title" type="text" name="title" value="{{ old('title', $category->title) }}" maxlength="255" class="form-control @error('title') is-invalid @enderror" required>
            @error('title')
                <div class="field-error">{{ $message }}</div>
            @enderror
        </div>
        <button type="submit" class="btn btn-primary">Сохранить</button>
    </form>
</div>
@endsection
