<?php

use App\Http\Controllers\Api\PollStatsApiController;
use Illuminate\Support\Facades\Route;

Route::middleware(['api.token', 'throttle:api-stats'])->group(function (): void {
    Route::get('/polls/{poll}/stats', [PollStatsApiController::class, 'show'])->name('api.polls.stats');
});
