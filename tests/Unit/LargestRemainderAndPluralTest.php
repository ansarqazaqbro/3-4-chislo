<?php

use App\Services\StatsService;
use App\Support\RussianPlural;
use App\Support\TimezoneHelper;
use Carbon\Carbon;

uses(Tests\TestCase::class);

test('largest remainder method distributes remainders to sum 100% and ties favor lower position', function (): void {
    $service = new StatsService();

    expect($service->calculateLargestRemainderPercentages([1, 1, 1]))->toBe([34, 33, 33]);
    expect($service->calculateLargestRemainderPercentages([0, 0, 0]))->toBe([0, 0, 0]);
    expect($service->calculateLargestRemainderPercentages([2, 3, 2]))->toBe([29, 43, 28]);
    expect(array_sum($service->calculateLargestRemainderPercentages([17, 29, 11, 7])))->toBe(100);
});

test('russian plural inflects counts accurately', function (): void {
    expect(RussianPlural::responses(0))->toBe('0 ответов');
    expect(RussianPlural::responses(1))->toBe('1 ответ');
    expect(RussianPlural::responses(2))->toBe('2 ответа');
    expect(RussianPlural::responses(5))->toBe('5 ответов');
    expect(RussianPlural::responses(11))->toBe('11 ответов');
    expect(RussianPlural::responses(21))->toBe('21 ответ');
    expect(RussianPlural::responses(24))->toBe('24 ответа');
});

test('timezone helper converts UTC to Asia/Aqtau (+05:00) and inclusive date boundaries', function (): void {
    $utc = Carbon::create(2026, 12, 1, 19, 0, 0, 'UTC');
    expect(TimezoneHelper::formatDisplay($utc, 'Y-m-d H:i'))->toBe('2026-12-02 00:00');

    $startUtc = TimezoneHelper::parseDateBoundaryToUtc('2026-12-02', false);
    $endUtc = TimezoneHelper::parseDateBoundaryToUtc('2026-12-02', true);

    expect($startUtc->format('Y-m-d H:i:s'))->toBe('2026-12-01 19:00:00');
    expect($endUtc->format('Y-m-d H:i:s'))->toBe('2026-12-02 18:59:59');
});
