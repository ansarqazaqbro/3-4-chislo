@extends('layouts.admin')

@section('title', 'Удалённые опросы — Admin Polls')

@section('content')
<div class="page-header">
    <h1>Удалённые опросы</h1>
    <a href="{{ route('admin.polls.index') }}" class="btn btn-secondary">К активным опросам</a>
</div>

<div class="card table-wrap">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Заголовок</th>
                <th>Категория</th>
                <th>Статус до удаления</th>
                <th>Ответов</th>
                <th>Удалён ({{ config('polls.display_timezone') }})</th>
                <th>Просмотр</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($polls as $poll)
                <tr>
                    <td>{{ $poll->id }}</td>
                    <td>{{ $poll->title }}</td>
                    <td>{{ $poll->category?->title ?? '—' }}</td>
                    <td><span class="badge badge-{{ $poll->status }}">{{ $poll->status_label }}</span></td>
                    <td>{{ $poll->responses_count }}</td>
                    <td>{{ \App\Support\TimezoneHelper::formatDisplay($poll->deleted_at) }}</td>
                    <td class="actions-cell">
                        <a href="{{ route('admin.polls.responses.index', $poll) }}" class="btn btn-sm btn-secondary">Ответы</a>
                        <a href="{{ route('admin.polls.stats', $poll) }}" class="btn btn-sm btn-secondary">Статистика</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted">Удалённых опросов нет.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    {{ $polls->links() }}
</div>
@endsection
