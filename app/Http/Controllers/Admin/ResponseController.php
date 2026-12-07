<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Models\Response;
use App\Services\CsvExportService;
use App\Support\TimezoneHelper;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseController extends Controller
{
    public function __construct(
        private readonly CsvExportService $csvExportService,
    ) {
    }

    public function index(Request $request, Poll $poll): View
    {
        $this->authorize('viewAny', [Response::class, $poll]);

        $shortLinkId = $request->query('short_link_id');
        $dateFrom = $request->query('date_from');
        $dateTo = $request->query('date_to');
        $onlySuspicious = (bool) $request->query('only_suspicious');

        $dateFromUtc = TimezoneHelper::parseDateBoundaryToUtc($dateFrom, false);
        $dateToUtc = TimezoneHelper::parseDateBoundaryToUtc($dateTo, true);

        $responses = Response::query()
            ->where('poll_id', $poll->id)
            ->with(['shortLink', 'answers'])
            ->when($shortLinkId === 'deleted', fn ($q) => $q->whereNull('short_link_id'))
            ->when($shortLinkId !== null && $shortLinkId !== '' && $shortLinkId !== 'deleted', fn ($q) => $q->where('short_link_id', (int) $shortLinkId))
            ->when($dateFromUtc !== null, fn ($q) => $q->where('submitted_at', '>=', $dateFromUtc))
            ->when($dateToUtc !== null, fn ($q) => $q->where('submitted_at', '<=', $dateToUtc))
            ->when($onlySuspicious, fn ($q) => $q->where('is_suspicious', true))
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->paginate((int) config('polls.responses_per_page', 20))
            ->withQueryString();

        $shortLinks = $poll->shortLinks()->orderBy('name')->get(['id', 'name', 'code']);

        return view('admin.responses.index', [
            'poll' => $poll,
            'responses' => $responses,
            'shortLinks' => $shortLinks,
            'filters' => [
                'short_link_id' => $shortLinkId,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'only_suspicious' => $onlySuspicious,
            ],
        ]);
    }

    public function toggleExclude(Poll $poll, Response $response): RedirectResponse
    {
        abort_unless((int) $response->poll_id === (int) $poll->id, 404);
        abort_if($poll->trashed(), 403, 'Нельзя изменять ответы удалённого опроса.');
        $this->authorize('toggleExclude', $response);

        $response->update([
            'is_excluded' => ! $response->is_excluded,
        ]);

        $message = $response->is_excluded
            ? 'Ответ помечен как исключённый и не учитывается в статистике.'
            : 'Ответ возвращён в расчёт статистики.';

        return back()->with('success', $message);
    }

    public function export(Request $request, Poll $poll): StreamedResponse
    {
        $this->authorize('export', [Response::class, $poll]);

        return $this->csvExportService->streamResponsesCsv(
            $poll,
            $request->only(['short_link_id', 'date_from', 'date_to', 'only_suspicious'])
        );
    }
}
