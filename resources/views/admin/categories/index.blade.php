@extends('layouts.admin')

@section('title', 'Категории — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Категории опросов</h1>
    @can('create', App\Models\Category::class)
        <div class="page-actions">
            <a href="{{ route('admin.categories.create') }}" class="btn btn-primary">+ Добавить категорию</a>
        </div>
    @endcan
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Название</th>
                <th>Активных опросов</th>
                <th>Всего опросов (с удалёнными)</th>
                <th>Действия</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($categories as $category)
                <tr>
                    <td>{{ $category->id }}</td>
                    <td>{{ $category->title }}</td>
                    <td>{{ $category->active_polls_count }}</td>
                    <td>{{ $category->total_polls_count }}</td>
                    <td class="actions-cell">
                        @can('update', $category)
                            <a href="{{ route('admin.categories.edit', $category) }}" class="btn btn-sm btn-secondary">Изменить</a>
                        @endcan
                        @can('delete', $category)
                            <form method="POST" action="{{ route('admin.categories.destroy', $category) }}" class="inline-form" data-confirm="Удалить категорию «{{ $category->title }}»?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-danger">Удалить</button>
                            </form>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">Категории ещё не созданы.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
@endsection
