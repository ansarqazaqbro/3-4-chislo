<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ImportPollRequest;
use App\Models\Poll;
use App\Services\PollImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PollImportController extends Controller
{
    public function __construct(
        private readonly PollImportService $pollImportService,
    ) {
    }

    public function create(): View
    {
        $this->authorize('import', Poll::class);

        return view('admin.polls.import');
    }

    public function store(ImportPollRequest $request): RedirectResponse
    {
        $file = $request->file('file');
        $rawJson = (string) file_get_contents($file->getRealPath());

        $poll = $this->pollImportService->importFromJson($rawJson, $request->user());

        return redirect()
            ->route('admin.polls.show', $poll)
            ->with('success', "Опрос «{$poll->title}» импортирован в статусе черновика.");
    }
}
