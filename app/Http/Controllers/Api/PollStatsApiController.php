<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Poll;
use App\Services\StatsService;
use Illuminate\Http\JsonResponse;

class PollStatsApiController extends Controller
{
    public function __construct(
        private readonly StatsService $statsService,
    ) {
    }

    public function show(Poll $poll): JsonResponse
    {
        $stats = $this->statsService->getPollStats($poll);
        $payload = $this->statsService->formatApiPayload($poll, $stats);

        return response()->json($payload);
    }
}
