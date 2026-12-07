<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Services\StatsService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StatsController extends Controller
{
    public function __construct(
        private readonly StatsService $statsService,
    ) {
    }

    public function show(Request $request, Poll $poll): View
    {
        $this->authorize('viewStats', $poll);

        $filters = $request->only(['short_link_id', 'date_from', 'date_to']);
        $stats = $this->statsService->getPollStats($poll, $filters);
        $shortLinks = $poll->shortLinks()->orderBy('name')->get(['id', 'name', 'code']);

        return view('admin.stats.show', [
            'poll' => $poll,
            'stats' => $stats,
            'shortLinks' => $shortLinks,
            'filters' => [
                'short_link_id' => $filters['short_link_id'] ?? null,
                'date_from' => $filters['date_from'] ?? null,
                'date_to' => $filters['date_to'] ?? null,
            ],
        ]);
    }
}
