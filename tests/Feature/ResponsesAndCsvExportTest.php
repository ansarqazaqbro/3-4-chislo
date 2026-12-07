<?php

use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\User;
use App\Services\ShortLinkService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->analyst = User::create([
        'login' => 'analyst',
        'name' => 'Аналитик',
        'password' => 'an@lyst-2026',
        'role' => User::ROLE_ANALYST,
    ]);
    $this->category = Category::create(['title' => 'Образование']);
    $this->actingAs($this->admin);
});

test('response snapshots remain immutable after editing question and option texts while stats shows current text', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Снэпшот опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'multiple',
        'text' => 'Старый текст вопроса',
        'is_required' => true,
        'min_choices' => 1,
        'max_choices' => 2,
    ]);
    $opt1 = $q->options()->create(['position' => 1, 'text' => 'Старый вариант 1']);
    $opt2 = $q->options()->create(['position' => 2, 'text' => 'Старый вариант 2']);

    $link = app(ShortLinkService::class)->create($poll, ['name' => 'Канал']);

    $resp = Response::create([
        'poll_id' => $poll->id,
        'short_link_id' => $link->id,
        'short_link_code' => $link->code,
        'short_link_name' => $link->name,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'TestBrowser/1.0',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);
    ResponseAnswer::insert([
        [
            'response_id' => $resp->id,
            'question_id' => $q->id,
            'question_option_id' => $opt1->id,
            'question_text_snapshot' => 'Старый текст вопроса',
            'option_text_snapshot' => 'Старый вариант 1',
            'created_at' => now(),
        ],
        [
            'response_id' => $resp->id,
            'question_id' => $q->id,
            'question_option_id' => $opt2->id,
            'question_text_snapshot' => 'Старый текст вопроса',
            'option_text_snapshot' => 'Старый вариант 2',
            'created_at' => now(),
        ],
    ]);

    // Update current texts
    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Снэпшот опрос',
        'category_id' => $this->category->id,
        'questions' => [
            [
                'id' => $q->id,
                'type' => 'multiple',
                'text' => 'Новый текст вопроса',
                'is_required' => '1',
                'min_choices' => 1,
                'max_choices' => 2,
                'options' => [
                    ['id' => $opt1->id, 'text' => 'Новый вариант 1'],
                    ['id' => $opt2->id, 'text' => 'Новый вариант 2'],
                ],
            ],
        ],
    ])->assertRedirect("/admin/polls/{$poll->id}");

    // Responses list keeps old snapshot text
    $this->get("/admin/polls/{$poll->id}/responses")
        ->assertOk()
        ->assertSee('Старый текст вопроса')
        ->assertSee('Старый вариант 1 | Старый вариант 2');

    // CSV export keeps UTF-8 BOM, semicolon delimiter, pipe separator, and old snapshot text
    $csvResponse = $this->get("/admin/polls/{$poll->id}/responses/export");
    $csvResponse->assertOk();
    $csvContent = $csvResponse->streamedContent();

    expect(str_starts_with($csvContent, "\xEF\xBB\xBF"))->toBeTrue();
    expect($csvContent)->toContain(';');
    expect($csvContent)->toContain('Старый текст вопроса');
    expect($csvContent)->toContain('Старый вариант 1 | Старый вариант 2');
    expect($csvContent)->not->toContain('Новый вариант 1');

    // Stats page displays CURRENT texts
    $this->get("/admin/polls/{$poll->id}/stats")
        ->assertOk()
        ->assertSee('Новый текст вопроса')
        ->assertSee('Новый вариант 1');
});

test('responses and csv export filter inclusively by Asia/Aqtau dates, link, suspicious flag, and allow admin exclusion', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Фильтры ответов',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'text',
        'text' => 'Отзыв',
        'is_required' => true,
    ]);

    $link1 = app(ShortLinkService::class)->create($poll, ['name' => 'Link One']);
    $link2 = app(ShortLinkService::class)->create($poll, ['name' => 'Link Two']);

    // 2026-12-01 18:59:59 UTC == 2026-12-01 23:59:59 Asia/Aqtau
    $r1 = Response::create([
        'poll_id' => $poll->id,
        'short_link_id' => $link1->id,
        'short_link_code' => $link1->code,
        'short_link_name' => $link1->name,
        'ip_address' => '10.0.0.1',
        'started_at' => Carbon::create(2026, 12, 1, 18, 59, 40, 'UTC'),
        'submitted_at' => Carbon::create(2026, 12, 1, 18, 59, 59, 'UTC'),
        'duration_seconds' => 19,
        'is_suspicious' => false,
    ]);
    ResponseAnswer::create([
        'response_id' => $r1->id,
        'question_id' => $q->id,
        'question_text_snapshot' => 'Отзыв',
        'text_value' => 'ОТВЕТ_1_ДЕКАБРЯ',
        'created_at' => $r1->submitted_at,
    ]);

    // 2026-12-01 19:00:00 UTC == 2026-12-02 00:00:00 Asia/Aqtau
    $r2 = Response::create([
        'poll_id' => $poll->id,
        'short_link_id' => $link2->id,
        'short_link_code' => $link2->code,
        'short_link_name' => $link2->name,
        'ip_address' => '10.0.0.2',
        'started_at' => Carbon::create(2026, 12, 1, 18, 59, 59, 'UTC'),
        'submitted_at' => Carbon::create(2026, 12, 1, 19, 0, 0, 'UTC'),
        'duration_seconds' => 1,
        'is_suspicious' => true,
    ]);
    ResponseAnswer::create([
        'response_id' => $r2->id,
        'question_id' => $q->id,
        'question_text_snapshot' => 'Отзыв',
        'text_value' => 'ОТВЕТ_2_ДЕКАБРЯ',
        'created_at' => $r2->submitted_at,
    ]);

    // Inclusive filter for 2026-12-01 in Asia/Aqtau includes r1 only
    $this->get("/admin/polls/{$poll->id}/responses?date_from=2026-12-01&date_to=2026-12-01")
        ->assertOk()
        ->assertSee('ОТВЕТ_1_ДЕКАБРЯ')
        ->assertDontSee('ОТВЕТ_2_ДЕКАБРЯ');

    // Suspicious filter on CSV export includes r2 only
    $csv = $this->get("/admin/polls/{$poll->id}/responses/export?only_suspicious=1")->streamedContent();
    expect($csv)->toContain('ОТВЕТ_2_ДЕКАБРЯ');
    expect($csv)->not->toContain('ОТВЕТ_1_ДЕКАБРЯ');

    // Admin toggles exclude
    $this->patch("/admin/polls/{$poll->id}/responses/{$r1->id}/exclude")->assertRedirect();
    expect($r1->fresh()->is_excluded)->toBeTrue();

    // Analyst cannot toggle exclude
    $this->actingAs($this->analyst);
    $this->patch("/admin/polls/{$poll->id}/responses/{$r1->id}/exclude")->assertForbidden();
});

test('polls:fake-responses artisan command generates exact count of responses', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Команда генерации',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'single',
        'text' => 'Выбор',
        'is_required' => true,
    ]);
    $q->options()->create(['position' => 1, 'text' => 'Да']);
    $q->options()->create(['position' => 2, 'text' => 'Нет']);

    $exitCode = Artisan::call('polls:fake-responses', [
        'poll' => $poll->id,
        'count' => 15,
    ]);

    expect($exitCode)->toBe(0);
    expect(Response::where('poll_id', $poll->id)->count())->toBe(15);
});

test('suspicious threshold strictly marks duration < 3s * questions as suspicious and >= 3s * questions as normal', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Порог скорости',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q1 = $poll->questions()->create(['position' => 1, 'type' => 'text', 'text' => 'Q1', 'is_required' => true]);
    $q2 = $poll->questions()->create(['position' => 2, 'type' => 'text', 'text' => 'Q2', 'is_required' => true]);

    $link = app(ShortLinkService::class)->create($poll, ['name' => 'Threshold']);

    // Threshold = 3 * 2 = 6 seconds. Start at t0, submit at t0 + 5s -> suspicious (true)
    $t0 = Carbon::create(2026, 12, 5, 10, 0, 0, 'UTC');
    Carbon::setTestNow($t0);
    $this->get("/{$link->code}")->assertOk();
    $tokenFast = array_key_first(session('poll_form_tokens', []));

    Carbon::setTestNow($t0->copy()->addSeconds(5));
    $this->post("/{$link->code}", [
        '_form_token' => $tokenFast,
        'answers' => [$q1->id => 'A', $q2->id => 'B'],
    ])->assertRedirect();

    // Start at t1, submit at t1 + 6s -> normal (false)
    $t1 = Carbon::create(2026, 12, 5, 10, 5, 0, 'UTC');
    Carbon::setTestNow($t1);
    $this->get("/{$link->code}")->assertOk();
    $tokenNormal = array_key_first(session('poll_form_tokens', []));

    Carbon::setTestNow($t1->copy()->addSeconds(6));
    $this->post("/{$link->code}", [
        '_form_token' => $tokenNormal,
        'answers' => [$q1->id => 'C', $q2->id => 'D'],
    ])->assertRedirect();

    Carbon::setTestNow();

    $responses = Response::where('poll_id', $poll->id)->orderBy('id')->get();
    expect($responses)->toHaveCount(2);
    expect($responses[0]->duration_seconds)->toBe(5);
    expect($responses[0]->is_suspicious)->toBeTrue();
    expect($responses[1]->duration_seconds)->toBe(6);
    expect($responses[1]->is_suspicious)->toBeFalse();
});
