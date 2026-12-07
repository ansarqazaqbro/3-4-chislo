<?php

use App\Exceptions\ShortLinkCodeCollisionException;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Models\ShortLinkCode;
use App\Models\User;
use App\Services\ShortLinkService;
use Carbon\Carbon;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->category = Category::create(['title' => 'Образование']);
});

function createPublishedPollWithQuestions(User $admin, Category $category, array $overrides = []): Poll
{
    $poll = Poll::create(array_merge([
        'category_id' => $category->id,
        'created_by' => $admin->id,
        'title' => 'Публичный опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ], $overrides));

    $q1 = $poll->questions()->create([
        'position' => 1,
        'type' => 'single',
        'text' => 'Вопрос 1',
        'is_required' => true,
    ]);
    $q1->options()->create(['position' => 1, 'text' => 'Вариант А']);
    $q1->options()->create(['position' => 2, 'text' => 'Вариант Б']);

    $poll->questions()->create([
        'position' => 2,
        'type' => 'scale',
        'text' => 'Вопрос 2',
        'is_required' => true,
        'scale_max' => 5,
    ]);

    return $poll->load('questions.options');
}

test('short link service generates 7-char [A-Z] codes, retries up to 5 times on collision, and preserves deleted codes', function (): void {
    $poll = createPublishedPollWithQuestions($this->admin, $this->category);
    $service = app(ShortLinkService::class);

    $link = $service->create($poll, ['name' => 'Telegram']);
    expect($link->code)->toMatch('/^[A-Z]{7}$/');

    // Collision on attempts 1 and 2, unique on attempt 3 -> succeeds
    $attempts = 0;
    $link2 = $service->create($poll, ['name' => 'Retry Link'], function () use ($link, &$attempts): string {
        $attempts++;

        return $attempts < 3 ? $link->code : 'ZZZZZZZ';
    });
    expect($attempts)->toBe(3);
    expect($link2->code)->toBe('ZZZZZZZ');

    // 5 consecutive collisions -> throws ShortLinkCodeCollisionException
    expect(fn () => $service->create($poll, ['name' => 'Fail Link'], fn (): string => $link->code))
        ->toThrow(ShortLinkCodeCollisionException::class);

    // Hard-deleted link code remains reserved in short_link_codes and responses stay intact
    Response::create([
        'poll_id' => $poll->id,
        'short_link_id' => $link2->id,
        'short_link_code' => $link2->code,
        'short_link_name' => $link2->name,
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);

    $service->delete($link2);
    expect(ShortLink::find($link2->id))->toBeNull();
    expect(ShortLinkCode::find('ZZZZZZZ')->deleted_at)->not->toBeNull();
    expect(Response::where('short_link_code', 'ZZZZZZZ')->count())->toBe(1);
    expect(Response::where('short_link_code', 'ZZZZZZZ')->first()->short_link_id)->toBeNull();

    // Deleted code cannot be reused
    expect(fn () => $service->create($poll, ['name' => 'Reuse'], fn (): string => 'ZZZZZZZ'))
        ->toThrow(ShortLinkCodeCollisionException::class);
});

test('public access endpoint enforces strict 7-step HTTP status and message matrix', function (): void {
    $service = app(ShortLinkService::class);

    // 1. Non-existent code -> 404
    $this->get('/NOEXIST')->assertStatus(404);

    // 2. Draft poll -> 404
    $draftPoll = createPublishedPollWithQuestions($this->admin, $this->category, ['status' => Poll::STATUS_DRAFT]);
    $draftLink = $service->create($draftPoll, ['name' => 'Draft Link']);
    $this->get("/{$draftLink->code}")->assertStatus(404);

    // 3. Deleted short link -> 410
    $activePoll = createPublishedPollWithQuestions($this->admin, $this->category);
    $deletedLink = $service->create($activePoll, ['name' => 'To Delete']);
    $deletedCode = $deletedLink->code;
    $service->delete($deletedLink);
    $this->get("/{$deletedCode}")
        ->assertStatus(410)
        ->assertSee('Опрос больше не доступен');

    // 4. Soft-deleted poll -> 410
    $trashedPoll = createPublishedPollWithQuestions($this->admin, $this->category);
    $trashedPollLink = $service->create($trashedPoll, ['name' => 'Trashed Poll Link']);
    $trashedPoll->delete();
    $this->get("/{$trashedPollLink->code}")
        ->assertStatus(410)
        ->assertSee('Опрос больше не доступен');

    // 5. Inactive link -> 403
    $inactiveLink = $service->create($activePoll, ['name' => 'Inactive', 'is_active' => false]);
    $this->get("/{$inactiveLink->code}")
        ->assertStatus(403)
        ->assertSee('Ссылка недействительна');

    // 6. Expired link -> 403
    $expiredLink = $service->create($activePoll, ['name' => 'Expired', 'expires_at' => now()->subMinute()]);
    $this->get("/{$expiredLink->code}")
        ->assertStatus(403)
        ->assertSee('Ссылка недействительна');

    // 7. Closed poll -> 403
    $closedPoll = createPublishedPollWithQuestions($this->admin, $this->category, ['status' => Poll::STATUS_CLOSED]);
    $closedLink = $service->create($closedPoll, ['name' => 'Closed']);
    $this->get("/{$closedLink->code}")
        ->assertStatus(403)
        ->assertSee('Опрос не проводится');

    // 8. Future poll -> 403 with start date/time in Asia/Aqtau
    $futureStartUtc = Carbon::create(2027, 5, 1, 7, 0, 0, 'UTC'); // 12:00 Asia/Aqtau
    $futurePoll = createPublishedPollWithQuestions($this->admin, $this->category, ['starts_at' => $futureStartUtc]);
    $futureLink = $service->create($futurePoll, ['name' => 'Future']);
    $this->get("/{$futureLink->code}")
        ->assertStatus(403)
        ->assertSee('Опрос не проводится')
        ->assertSee('01.05.2027 12:00');

    // 9. Past ends_at poll -> 403
    $endedPoll = createPublishedPollWithQuestions($this->admin, $this->category, ['ends_at' => now()->subHour()]);
    $endedLink = $service->create($endedPoll, ['name' => 'Ended']);
    $this->get("/{$endedLink->code}")
        ->assertStatus(403)
        ->assertSee('Опрос не проводится');

    // 10. Exhausted link limit -> 403
    $limitedLink = $service->create($activePoll, ['name' => 'Limited', 'response_limit' => 1]);
    $limitedLink->update(['responses_count' => 1]);
    $this->get("/{$limitedLink->code}")
        ->assertStatus(403)
        ->assertSee('Лимит прохождений исчерпан');

    // 11. Valid open link -> 200 form
    $openLink = $service->create($activePoll, ['name' => 'Open']);
    $this->get("/{$openLink->code}")
        ->assertOk()
        ->assertSee($activePoll->title);
});

test('public poll rejects foreign option IDs with 422 and deduplicates visits for 30 minutes', function (): void {
    $poll1 = createPublishedPollWithQuestions($this->admin, $this->category);
    $poll2 = createPublishedPollWithQuestions($this->admin, $this->category, ['title' => 'Чужой опрос']);
    $foreignOptionId = $poll2->questions->first()->options->first()->id;

    $link = app(ShortLinkService::class)->create($poll1, ['name' => 'Main']);

    $firstGet = $this->get("/{$link->code}");
    $firstGet->assertOk();
    expect($link->fresh()->visits_count)->toBe(1);

    // Repeat GET with visit cookie does not increment visits_count
    $visitCookie = $firstGet->getCookie("poll_visit_{$link->code}", false);
    $this->withUnencryptedCookie("poll_visit_{$link->code}", $visitCookie->getValue())
        ->get("/{$link->code}")
        ->assertOk();
    expect($link->fresh()->visits_count)->toBe(1);

    $formToken = array_key_first(session('poll_form_tokens', []));
    $q1 = $poll1->questions[0];
    $q2 = $poll1->questions[1];

    // Foreign option ID returns 422 (redirect with validation errors, or JSON 422)
    $this->postJson("/{$link->code}", [
        '_form_token' => $formToken,
        'answers' => [
            $q1->id => $foreignOptionId,
            $q2->id => 4,
        ],
    ])->assertStatus(422)->assertJsonValidationErrors("answers.{$q1->id}");
});

test('atomic limit, completion cookie, one-time form token, and suspicious threshold work correctly', function (): void {
    $poll = createPublishedPollWithQuestions($this->admin, $this->category);
    $link = app(ShortLinkService::class)->create($poll, ['name' => 'Single Slot', 'response_limit' => 1]);

    $getResp = $this->get("/{$link->code}");
    $getResp->assertOk();
    $formToken = array_key_first(session('poll_form_tokens', []));

    $q1 = $poll->questions[0];
    $q2 = $poll->questions[1];

    // Threshold = 3 * 2 = 6s; immediate submit has duration 0 -> suspicious
    $submitResp = $this->post("/{$link->code}", [
        '_form_token' => $formToken,
        'answers' => [
            $q1->id => $q1->options->first()->id,
            $q2->id => 5,
        ],
    ]);

    $submitResp->assertRedirect("/{$link->code}/thanks");
    $doneCookie = $submitResp->getCookie("poll_done_{$link->code}", false);
    expect($doneCookie)->not->toBeNull();

    $saved = Response::where('poll_id', $poll->id)->first();
    expect($saved->is_suspicious)->toBeTrue();
    expect($link->fresh()->responses_count)->toBe(1);

    // Another browser sees limit reached (403)
    $this->get("/{$link->code}")
        ->assertStatus(403)
        ->assertSee('Лимит прохождений исчерпан');

    // On an unlimited link, test one-time form token reuse (422) and completion cookie (200 already completed)
    $unlimited = app(ShortLinkService::class)->create($poll, ['name' => 'Unlimited']);
    $this->get("/{$unlimited->code}")->assertOk();
    $token2 = array_key_first(session('poll_form_tokens', []));
    $submit2 = $this->post("/{$unlimited->code}", [
        '_form_token' => $token2,
        'answers' => [
            $q1->id => $q1->options->first()->id,
            $q2->id => 4,
        ],
    ])->assertRedirect("/{$unlimited->code}/thanks");

    // Reusing consumed one-time form token fails with 422
    $this->postJson("/{$unlimited->code}", [
        '_form_token' => $token2,
        'answers' => [
            $q1->id => $q1->options->first()->id,
            $q2->id => 4,
        ],
    ])->assertStatus(422)->assertJsonValidationErrors('_form_token');

    $doneCookie2 = $submit2->getCookie("poll_done_{$unlimited->code}", false);
    $this->withUnencryptedCookie("poll_done_{$unlimited->code}", $doneCookie2->getValue())
        ->get("/{$unlimited->code}")
        ->assertOk()
        ->assertSee('Вы уже прошли этот опрос');
});

test('public submit rate limit returns 429 on 11th request within one minute from same IP', function (): void {
    $poll = createPublishedPollWithQuestions($this->admin, $this->category);
    $link = app(ShortLinkService::class)->create($poll, ['name' => 'RateLimit']);

    RateLimiter::clear(sha1('poll-submit127.0.0.1'));

    for ($i = 1; $i <= 10; $i++) {
        $this->post("/{$link->code}", [])->assertStatus(302);
    }

    $this->post("/{$link->code}", [])->assertStatus(429);
});
