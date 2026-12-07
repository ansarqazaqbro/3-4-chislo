<?php

use App\Http\Controllers\Public\PublicPollController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('admin.polls.index'))->name('home');

Route::get('/{code}/thanks', [PublicPollController::class, 'thanks'])
    ->where('code', '^(?!admin$|api$|up$)[A-Za-z0-9_-]+$')
    ->name('public.poll.thanks');

Route::get('/{code}', [PublicPollController::class, 'show'])
    ->where('code', '^(?!admin$|api$|up$)[A-Za-z0-9_-]+$')
    ->name('public.poll.show');

Route::post('/{code}', [PublicPollController::class, 'submit'])
    ->middleware('throttle:poll-submit')
    ->where('code', '^(?!admin$|api$|up$)[A-Za-z0-9_-]+$')
    ->name('public.poll.submit');
