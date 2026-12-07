<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ChangePollStatusRequest;
use App\Http\Requests\Admin\StorePollRequest;
use App\Http\Requests\Admin\UpdatePollRequest;
use App\Models\Category;
use App\Models\Poll;
use App\Services\PollCopyService;
use App\Services\PollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PollController extends Controller
{
    public function __construct(
        private readonly PollService $pollService,
        private readonly PollCopyService $pollCopyService,
    ) {
    }

    public function index(Request $request): View
    {
        $this->authorize('viewAny', Poll::class);

        $categoryId = $request->query('category_id');
        $status = $request->query('status');
        $search = trim((string) $request->query('search', ''));
        $sort = $request->query('sort', 'created_desc');

        $query = Poll::query()
            ->with('category')
            ->withCount(['responses', 'questions'])
            ->when($categoryId !== null && $categoryId !== '', fn ($q) => $q->where('category_id', (int) $categoryId))
            ->when(in_array($status, [Poll::STATUS_DRAFT, Poll::STATUS_PUBLISHED, Poll::STATUS_CLOSED], true), fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes($search, '%_\\').'%'));

        match ($sort) {
            'created_asc' => $query->orderBy('created_at', 'asc'),
            'responses_desc' => $query->orderByDesc('responses_count')->orderByDesc('created_at'),
            'responses_asc' => $query->orderBy('responses_count', 'asc')->orderByDesc('created_at'),
            default => $query->orderByDesc('created_at'),
        };

        $polls = $query->paginate((int) config('polls.polls_per_page', 10))->withQueryString();
        $categories = Category::orderBy('title')->get(['id', 'title']);

        return view('admin.polls.index', [
            'polls' => $polls,
            'categories' => $categories,
            'filters' => [
                'category_id' => $categoryId,
                'status' => $status,
                'search' => $search,
                'sort' => $sort,
            ],
        ]);
    }

    public function trashed(): View
    {
        $this->authorize('viewTrashed', Poll::class);

        $polls = Poll::onlyTrashed()
            ->with('category')
            ->withCount(['responses', 'questions'])
            ->orderByDesc('deleted_at')
            ->paginate((int) config('polls.polls_per_page', 10))
            ->withQueryString();

        return view('admin.polls.trashed', [
            'polls' => $polls,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Poll::class);

        return view('admin.polls.create', [
            'categories' => Category::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function store(StorePollRequest $request): RedirectResponse
    {
        $poll = $this->pollService->createPoll($request->validated(), $request->user());

        return redirect()
            ->route('admin.polls.show', $poll)
            ->with('success', "Опрос «{$poll->title}» создан в статусе черновика.");
    }

    public function show(Poll $poll): View
    {
        $this->authorize('view', $poll);

        $poll->load(['category', 'creator', 'questions.options'])
            ->loadCount(['responses', 'shortLinks']);

        return view('admin.polls.show', [
            'poll' => $poll,
        ]);
    }

    public function edit(Poll $poll): View
    {
        $this->authorize('update', $poll);

        $poll->load('questions.options')->loadCount('responses');

        return view('admin.polls.edit', [
            'poll' => $poll,
            'categories' => Category::orderBy('title')->get(['id', 'title']),
        ]);
    }

    public function update(UpdatePollRequest $request, Poll $poll): RedirectResponse
    {
        $updated = $this->pollService->updatePoll($poll, $request->validated());

        return redirect()
            ->route('admin.polls.show', $updated)
            ->with('success', "Опрос «{$updated->title}» обновлён.");
    }

    public function changeStatus(ChangePollStatusRequest $request, Poll $poll): RedirectResponse
    {
        $updated = $this->pollService->changeStatus($poll, (string) $request->validated('status'));

        return redirect()
            ->route('admin.polls.show', $updated)
            ->with('success', "Статус опроса изменён на «{$updated->status_label}».");
    }

    public function copy(Request $request, Poll $poll): RedirectResponse
    {
        $this->authorize('copy', $poll);

        $copy = $this->pollCopyService->copy($poll, $request->user());

        return redirect()
            ->route('admin.polls.edit', $copy)
            ->with('success', "Создана копия опроса «{$copy->title}».");
    }

    public function destroy(Poll $poll): RedirectResponse
    {
        $this->authorize('delete', $poll);

        $title = $poll->title;
        $this->pollService->deletePoll($poll);

        return redirect()
            ->route('admin.polls.index')
            ->with('success', "Опрос «{$title}» перемещён в удалённые.");
    }
}
