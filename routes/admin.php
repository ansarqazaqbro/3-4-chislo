<?php

use App\Http\Controllers\Admin\ApiTokenController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\PollController;
use App\Http\Controllers\Admin\PollImportController;
use App\Http\Controllers\Admin\ResponseController;
use App\Http\Controllers\Admin\ShortLinkController;
use App\Http\Controllers\Admin\StatsController;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');

Route::middleware('auth')->group(function (): void {
    Route::get('/', fn () => redirect()->route('admin.polls.index'))->name('dashboard');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Categories
    Route::resource('categories', CategoryController::class)->except(['show']);

    // Polls (static paths before {poll})
    Route::get('/polls/trashed', [PollController::class, 'trashed'])->name('polls.trashed');
    Route::get('/polls/import', [PollImportController::class, 'create'])->name('polls.import');
    Route::post('/polls/import', [PollImportController::class, 'store'])->name('polls.import.store');

    Route::resource('polls', PollController::class);
    Route::post('/polls/{poll}/status', [PollController::class, 'changeStatus'])->name('polls.status');
    Route::post('/polls/{poll}/copy', [PollController::class, 'copy'])->name('polls.copy');

    // Short links
    Route::get('/polls/{poll}/links', [ShortLinkController::class, 'index'])->name('polls.links.index');
    Route::post('/polls/{poll}/links', [ShortLinkController::class, 'store'])->name('polls.links.store');
    Route::patch('/polls/{poll}/links/{shortLink}/toggle', [ShortLinkController::class, 'toggle'])->name('polls.links.toggle');
    Route::delete('/polls/{poll}/links/{shortLink}', [ShortLinkController::class, 'destroy'])->name('polls.links.destroy');

    // Responses & CSV export (available for trashed polls as well)
    Route::get('/polls/{poll}/responses', [ResponseController::class, 'index'])
        ->withTrashed()
        ->name('polls.responses.index');
    Route::get('/polls/{poll}/responses/export', [ResponseController::class, 'export'])
        ->withTrashed()
        ->name('polls.responses.export');
    Route::patch('/polls/{poll}/responses/{response}/exclude', [ResponseController::class, 'toggleExclude'])
        ->name('polls.responses.exclude');

    // Statistics (available for trashed polls as well)
    Route::get('/polls/{poll}/stats', [StatsController::class, 'show'])
        ->withTrashed()
        ->name('polls.stats');

    // Audit log
    Route::get('/audit', [AuditController::class, 'index'])->name('audit.index');

    // API tokens
    Route::get('/api-tokens', [ApiTokenController::class, 'index'])->name('api-tokens.index');
    Route::post('/api-tokens', [ApiTokenController::class, 'store'])->name('api-tokens.store');
    Route::patch('/api-tokens/{apiToken}/revoke', [ApiTokenController::class, 'revoke'])->name('api-tokens.revoke');
});
