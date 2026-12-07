<?php

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\User;
use App\Services\StatsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->category = Category::create(['title' => 'Аналитика']);
    $this->actingAs($this->admin);
});

test('stats service calculates largest remainder percentages (1/1/1 -> 34/33/33), multiple, scale median/avg, text latest, skips, and excludes flagged responses', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Статистика тест',
        'status' => Poll::STATUS_PUBLISHED,
    ]);

    $qSingle = $poll->questions()->create(['position' => 1, 'type' => 'single', 'text' => 'Одиночный', 'is_required' => true]);
    $s1 = $qSingle->options()->create(['position' => 1, 'text' => 'Опция 1']);
    $s2 = $qSingle->options()->create(['position' => 2, 'text' => 'Опция 2']);
    $s3 = $qSingle->options()->create(['position' => 3, 'text' => 'Опция 3']);

    $qMulti = $poll->questions()->create([
        'position' => 2,
        'type' => 'multiple',
        'text' => 'Множественный',
        'is_required' => true,
        'min_choices' => 1,
        'max_choices' => 2,
    ]);
    $m1 = $qMulti->options()->create(['position' => 1, 'text' => 'M1']);
    $m2 = $qMulti->options()->create(['position' => 2, 'text' => 'M2']);

    $qScale = $poll->questions()->create([
        'position' => 3,
        'type' => 'scale',
        'text' => 'Шкала',
        'is_required' => false,
        'scale_max' => 5,
    ]);

    $qText = $poll->questions()->create([
        'position' => 4,
        'type' => 'text',
        'text' => 'Текст',
        'is_required' => false,
    ]);

    $createResp = function (int $optId, array $multiIds, ?int $scale, ?string $text, bool $excluded = false) use ($poll, $qSingle, $qMulti, $qScale, $qText): void {
        static $sec = 1;
        $ts = now()->subMinutes(10)->addSeconds($sec++);
        $resp = Response::create([
            'poll_id' => $poll->id,
            'ip_address' => '127.0.0.1',
            'started_at' => $ts->copy()->subSeconds(10),
            'submitted_at' => $ts,
            'duration_seconds' => 10,
            'is_excluded' => $excluded,
        ]);

        $optText = match ($optId) {
            $optId => (string) $optId,
        };

        $rows = [
            [
                'response_id' => $resp->id,
                'question_id' => $qSingle->id,
                'question_option_id' => $optId,
                'question_text_snapshot' => 'Одиночный',
                'option_text_snapshot' => $optText,
                'scale_value' => null,
                'text_value' => null,
                'created_at' => $ts,
            ],
        ];
        foreach ($multiIds as $mId) {
            $rows[] = [
                'response_id' => $resp->id,
                'question_id' => $qMulti->id,
                'question_option_id' => $mId,
                'question_text_snapshot' => 'Множественный',
                'option_text_snapshot' => 'M',
                'scale_value' => null,
                'text_value' => null,
                'created_at' => $ts,
            ];
        }
        if ($scale !== null) {
            $rows[] = [
                'response_id' => $resp->id,
                'question_id' => $qScale->id,
                'question_option_id' => null,
                'question_text_snapshot' => 'Шкала',
                'option_text_snapshot' => null,
                'scale_value' => $scale,
                'text_value' => null,
                'created_at' => $ts,
            ];
        }
        if ($text !== null) {
            $rows[] = [
                'response_id' => $resp->id,
                'question_id' => $qText->id,
                'question_option_id' => null,
                'question_text_snapshot' => 'Текст',
                'option_text_snapshot' => null,
                'scale_value' => null,
                'text_value' => $text,
                'created_at' => $ts,
            ];
        }
        ResponseAnswer::insert($rows);
    };

    // 3 valid responses (1/1/1 for single) + 1 excluded response
    $createResp($s1->id, [$m1->id, $m2->id], 2, 'Ответ 1');
    $createResp($s2->id, [$m1->id], 4, 'Ответ 2');
    $createResp($s3->id, [$m1->id], null, null); // skipped scale and text
    $createResp($s3->id, [$m2->id], 5, 'Исключённый', true); // must be ignored

    DB::flushQueryLog();
    DB::enableQueryLog();
    $stats = app(StatsService::class)->getPollStats($poll);
    $queryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($stats['responses_count'])->toBe(3);
    expect($queryCount)->toBeLessThanOrEqual(10);

    // Single 1/1/1 -> 34, 33, 33 (smaller position gets remainder)
    $singleOpts = $stats['questions'][0]['options'];
    expect(array_column($singleOpts, 'percent'))->toBe([34, 33, 33]);

    // Multiple: 3 answered, M1=3 (100%), M2=1 (33.3%)
    $multiOpts = $stats['questions'][1]['options'];
    expect($multiOpts[0]['percent'])->toBe(100.0);
    expect($multiOpts[1]['percent'])->toBe(33.3);

    // Scale: values [2, 4] -> avg 3.0, median 3, skipped 1
    $scaleQ = $stats['questions'][2];
    expect($scaleQ['answered'])->toBe(2);
    expect($scaleQ['skipped'])->toBe(1);
    expect($scaleQ['average'])->toBe(3.0);
    expect($scaleQ['median'])->toBe(3);

    // Text: 2 answers, 1 skipped, excluded not included
    $textQ = $stats['questions'][3];
    expect($textQ['answered'])->toBe(2);
    expect($textQ['skipped'])->toBe(1);
    expect(array_column($textQ['latest_answers'], 'text'))->toBe(['Ответ 2', 'Ответ 1']);
});

test('stats api enforces bearer auth (401), returns 404 for missing/trashed polls, exact JSON structure, and 429 rate limit', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'API Опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q1 = $poll->questions()->create(['position' => 1, 'type' => 'single', 'text' => 'Q1', 'is_required' => true]);
    $o1 = $q1->options()->create(['position' => 1, 'text' => 'Да']);
    $o2 = $q1->options()->create(['position' => 2, 'text' => 'Нет']);
    $q2 = $poll->questions()->create(['position' => 2, 'type' => 'scale', 'text' => 'Q2', 'is_required' => true, 'scale_max' => 5]);

    $resp = Response::create([
        'poll_id' => $poll->id,
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);
    ResponseAnswer::insert([
        [
            'response_id' => $resp->id,
            'question_id' => $q1->id,
            'question_option_id' => $o1->id,
            'question_text_snapshot' => 'Q1',
            'option_text_snapshot' => 'Да',
            'scale_value' => null,
            'text_value' => null,
            'created_at' => now(),
        ],
        [
            'response_id' => $resp->id,
            'question_id' => $q2->id,
            'question_option_id' => null,
            'question_text_snapshot' => 'Q2',
            'option_text_snapshot' => null,
            'scale_value' => 4,
            'text_value' => null,
            'created_at' => now(),
        ],
    ]);

    // 401 without token or invalid token
    $this->getJson("/api/polls/{$poll->id}/stats")->assertStatus(401);
    $this->withToken('invalid-token')->getJson("/api/polls/{$poll->id}/stats")->assertStatus(401);

    $plain = 'ap_test_valid_token_123456';
    $token = ApiToken::create([
        'user_id' => $this->admin->id,
        'name' => 'CI Test',
        'token_hash' => hash('sha256', $plain),
    ]);

    // 200 valid structure
    $this->withToken($plain)
        ->getJson("/api/polls/{$poll->id}/stats")
        ->assertOk()
        ->assertJsonPath('poll.id', $poll->id)
        ->assertJsonPath('poll.title', 'API Опрос')
        ->assertJsonPath('poll.status', 'published')
        ->assertJsonPath('poll.responses_count', 1)
        ->assertJsonPath('questions.0.type', 'single')
        ->assertJsonPath('questions.0.options.0.percent', 100)
        ->assertJsonPath('questions.1.type', 'scale')
        ->assertJsonPath('questions.1.average', 4)
        ->assertJsonPath('questions.1.median', 4)
        ->assertJsonPath('questions.1.distribution.4', 1);

    // 404 on non-existent poll
    $this->withToken($plain)->getJson('/api/polls/999999/stats')->assertStatus(404);

    // 404 on soft-deleted poll
    $poll->delete();
    $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(404);

    // 429 on 61st request using a fresh token
    $poll->restore();
    $ratePlain = 'ap_test_ratelimit_token_654321';
    ApiToken::create([
        'user_id' => $this->admin->id,
        'name' => 'Rate Limit Test',
        'token_hash' => hash('sha256', $ratePlain),
    ]);
    for ($i = 1; $i <= 60; $i++) {
        $this->withToken($ratePlain)->getJson("/api/polls/{$poll->id}/stats")->assertOk();
    }
    $this->withToken($ratePlain)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(429);

    // Revoked token -> 401
    $token->update(['revoked_at' => now()]);
    $this->withToken($plain)->getJson("/api/polls/{$poll->id}/stats")->assertStatus(401);
});

test('stats service executes constant number of SQL queries independent of question and response count', function (): void {
    $smallPoll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Малый опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $sq = $smallPoll->questions()->create(['position' => 1, 'type' => 'single', 'text' => 'Q', 'is_required' => true]);
    $so1 = $sq->options()->create(['position' => 1, 'text' => '1']);
    $so2 = $sq->options()->create(['position' => 2, 'text' => '2']);
    $sr = Response::create([
        'poll_id' => $smallPoll->id,
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);
    ResponseAnswer::create([
        'response_id' => $sr->id,
        'question_id' => $sq->id,
        'question_option_id' => $so1->id,
        'question_text_snapshot' => 'Q',
        'option_text_snapshot' => '1',
        'created_at' => now(),
    ]);

    $bigPoll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Большой опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $bigQuestions = [];
    for ($i = 1; $i <= 6; $i++) {
        $q = $bigPoll->questions()->create(['position' => $i, 'type' => 'scale', 'text' => "Q{$i}", 'is_required' => true, 'scale_max' => 5]);
        $bigQuestions[] = $q;
    }
    for ($r = 1; $r <= 15; $r++) {
        $resp = Response::create([
            'poll_id' => $bigPoll->id,
            'ip_address' => '127.0.0.1',
            'started_at' => now()->subSeconds(30),
            'submitted_at' => now(),
            'duration_seconds' => 30,
        ]);
        foreach ($bigQuestions as $bq) {
            ResponseAnswer::create([
                'response_id' => $resp->id,
                'question_id' => $bq->id,
                'question_text_snapshot' => $bq->text,
                'scale_value' => ($r % 5) + 1,
                'created_at' => now(),
            ]);
        }
    }

    $service = app(StatsService::class);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $service->getPollStats($smallPoll);
    $smallQueryCount = count(DB::getQueryLog());

    DB::flushQueryLog();
    $service->getPollStats($bigPoll);
    $bigQueryCount = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($smallQueryCount)->toBe($bigQueryCount);
});

test('audit logs record only changed attributes via observers, support filters, and are immutable', function (): void {
    $this->post('/admin/categories', ['title' => 'Старая категория'])->assertRedirect();
    $cat = Category::where('title', 'Старая категория')->first();

    $this->put("/admin/categories/{$cat->id}", ['title' => 'Новая категория'])->assertRedirect();

    $updateLog = AuditLog::where('entity_type', 'category')
        ->where('entity_id', $cat->id)
        ->where('action', 'updated')
        ->first();

    expect($updateLog)->not->toBeNull();
    expect($updateLog->old_values)->toBe(['title' => 'Старая категория']);
    expect($updateLog->new_values)->toBe(['title' => 'Новая категория']);

    $poll = Poll::create([
        'category_id' => $cat->id,
        'created_by' => $this->admin->id,
        'title' => 'Опрос для аудита',
        'status' => Poll::STATUS_DRAFT,
    ]);
    $q = $poll->questions()->create(['position' => 1, 'type' => 'text', 'text' => 'Q', 'is_required' => true]);
    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Опрос обновлён',
        'category_id' => $cat->id,
        'questions' => [['id' => $q->id, 'type' => 'text', 'text' => 'Q', 'is_required' => '1']],
    ])->assertRedirect();

    $pollUpdateLog = AuditLog::where('entity_type', 'poll')
        ->where('entity_id', $poll->id)
        ->where('action', 'updated')
        ->first();
    expect($pollUpdateLog->old_values)->toBe(['title' => 'Опрос для аудита']);
    expect($pollUpdateLog->new_values)->toBe(['title' => 'Опрос обновлён']);

    $this->get("/admin/audit?user_id={$this->admin->id}&entity_type=category")
        ->assertOk()
        ->assertSee('Новая категория');

    expect(fn () => $updateLog->update(['action' => 'tampered']))->toThrow(LogicException::class);
    expect(fn () => $updateLog->delete())->toThrow(LogicException::class);
});
