@extends('layouts.admin')

@section('title', 'Импорт опроса из JSON — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Импорт опроса из JSON</h1>
    <a href="{{ route('admin.polls.index') }}" class="btn btn-secondary">К списку опросов</a>
</div>

<div class="card" style="max-width: 720px;">
    <p class="muted">
        Загруженный JSON-файл проходит полную проверку структуры и всех типов вопросов. Новый опрос создаётся в статусе
        <strong>draft</strong> в одной транзакции БД.
    </p>

    @if ($errors->any())
        <div class="alert alert-error">
            <strong>Ошибки импорта:</strong>
            <ul style="margin: 8px 0 0; padding-left: 20px;">
                @foreach ($errors->getMessages() as $path => $messages)
                    @foreach ($messages as $message)
                        <li><span class="code-inline">{{ $path }}</span> — {{ $message }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.polls.import.store') }}" enctype="multipart/form-data">
        @csrf
        <div class="form-group">
            <label for="file">JSON-файл опроса (.json, до 2 МБ)</label>
            <input id="file" type="file" name="file" accept=".json,application/json" class="form-control @error('file') is-invalid @enderror" required>
        </div>
        <button type="submit" class="btn btn-primary">Импортировать в черновик</button>
    </form>
</div>
@endsection
