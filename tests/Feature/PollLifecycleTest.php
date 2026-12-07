<?php

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\Response;
use App\Models\ShortLink;
use App\Models\ShortLinkCode;
use App\Models\User;
use App\Services\PollService;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->category = Category::create(['title' => 'Образование']);
    $this->category2 = Category::create(['title' => 'IT']);
    $this->actingAs($this->admin);
});

test('admin can create draft poll with all four question types and Asia/Aqtau dates stored in UTC', function (): void {
    $response = $this->post('/admin/polls', [
        'title' => 'Комплексный опрос',
        'description' => 'Описание опроса',
        'category_id' => $this->category->id,
        'starts_at' => '2026-12-10T10:00',
        'ends_at' => '2026-12-20T18:00',
        'questions' => [
            [
                'type' => 'single',
                'text' => 'Один вариант',
                'is_required' => '1',
                'options' => [['text' => 'Да'], ['text' => 'Нет']],
            ],
            [
                'type' => 'multiple',
                'text' => 'Несколько вариантов',
                'is_required' => '1',
                'min_choices' => 1,
                'max_choices' => 2,
                'options' => [['text' => 'A'], ['text' => 'B'], ['text' => 'C']],
            ],
            [
                'type' => 'scale',
                'text' => 'Шкала',
                'is_required' => '1',
                'scale_max' => 10,
            ],
            [
                'type' => 'text',
                'text' => 'Комментарий',
                'is_required' => '0',
            ],
        ],
    ]);

    $poll = Poll::first();
    expect($poll)->not->toBeNull();
    $response->assertRedirect("/admin/polls/{$poll->id}");

    expect($poll->status)->toBe(Poll::STATUS_DRAFT);
    expect($poll->starts_at->format('Y-m-d H:i'))->toBe('2026-12-10 05:00');
    expect($poll->ends_at->format('Y-m-d H:i'))->toBe('2026-12-20 13:00');
    expect($poll->questions)->toHaveCount(4);
});

test('poll creation rolls back entire transaction on failure', function (): void {
    QuestionOption::creating(function (): void {
        throw new RuntimeException('Simulated DB error');
    });

    $service = app(PollService::class);

    expect(fn () => $service->createPoll([
        'title' => 'Откат транзакции',
        'category_id' => $this->category->id,
        'questions' => [
            [
                'type' => 'single',
                'text' => 'Вопрос 1',
                'is_required' => true,
                'options' => [['text' => 'Раз'], ['text' => 'Два']],
            ],
        ],
    ], $this->admin))->toThrow(RuntimeException::class);

    QuestionOption::flushEventListeners();

    expect(Poll::count())->toBe(0);
    expect(Question::count())->toBe(0);
    expect(QuestionOption::count())->toBe(0);
});

test('published poll without responses forbids adding questions or changing structure while allowing text edits', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Опубликованный',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'single',
        'text' => 'Исходный вопрос',
        'is_required' => true,
    ]);
    $o1 = $q->options()->create(['position' => 1, 'text' => 'Вариант 1']);
    $o2 = $q->options()->create(['position' => 2, 'text' => 'Вариант 2']);

    // Adding a second question must fail validation
    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Опубликованный',
        'category_id' => $this->category->id,
        'questions' => [
            [
                'id' => $q->id,
                'type' => 'single',
                'text' => 'Исходный вопрос',
                'is_required' => '1',
                'options' => [
                    ['id' => $o1->id, 'text' => 'Вариант 1'],
                    ['id' => $o2->id, 'text' => 'Вариант 2'],
                ],
            ],
            [
                'type' => 'text',
                'text' => 'Лишний вопрос',
                'is_required' => '1',
            ],
        ],
    ])->assertSessionHasErrors('questions');

    expect($poll->questions()->count())->toBe(1);

    // Updating texts and category succeeds when there are no responses
    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Обновлённый заголовок',
        'category_id' => $this->category2->id,
        'questions' => [
            [
                'id' => $q->id,
                'type' => 'single',
                'text' => 'Обновлённый вопрос',
                'is_required' => '1',
                'options' => [
                    ['id' => $o1->id, 'text' => 'Новый 1'],
                    ['id' => $o2->id, 'text' => 'Новый 2'],
                ],
            ],
        ],
    ])->assertRedirect("/admin/polls/{$poll->id}");

    expect($poll->fresh()->category_id)->toBe($this->category2->id);
    expect($q->fresh()->text)->toBe('Обновлённый вопрос');
});

test('published poll with responses forbids changing category and allows editing texts', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'С ответами',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'text',
        'text' => 'Старый вопрос',
        'is_required' => true,
    ]);
    Response::create([
        'poll_id' => $poll->id,
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);

    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Новое имя',
        'category_id' => $this->category2->id,
        'questions' => [
            ['id' => $q->id, 'type' => 'text', 'text' => 'Новый текст', 'is_required' => '1'],
        ],
    ])->assertSessionHasErrors('category_id');

    $this->put("/admin/polls/{$poll->id}", [
        'title' => 'Новое имя',
        'category_id' => $this->category->id,
        'questions' => [
            ['id' => $q->id, 'type' => 'text', 'text' => 'Новый текст', 'is_required' => '1'],
        ],
    ])->assertRedirect("/admin/polls/{$poll->id}");

    expect($poll->fresh()->title)->toBe('Новое имя');
    expect($q->fresh()->text)->toBe('Новый текст');
});

test('status transitions enforce valid rules and prevent reverting to draft or republishing expired poll', function (): void {
    $emptyDraft = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Пустой черновик',
        'status' => Poll::STATUS_DRAFT,
    ]);

    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'published'])
        ->assertSessionHasErrors('status');
    expect($emptyDraft->fresh()->status)->toBe(Poll::STATUS_DRAFT);

    $emptyDraft->questions()->create([
        'position' => 1,
        'type' => 'text',
        'text' => 'Вопрос',
        'is_required' => true,
    ]);

    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'published'])
        ->assertRedirect("/admin/polls/{$emptyDraft->id}");
    expect($emptyDraft->fresh()->status)->toBe(Poll::STATUS_PUBLISHED);

    // Reverting to draft is forbidden
    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'draft'])
        ->assertSessionHasErrors('status');

    // Close -> republish succeeds when ends_at is null
    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'closed']);
    expect($emptyDraft->fresh()->status)->toBe(Poll::STATUS_CLOSED);

    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'published']);
    expect($emptyDraft->fresh()->status)->toBe(Poll::STATUS_PUBLISHED);

    // Close with past ends_at -> republish forbidden
    $emptyDraft->update(['status' => Poll::STATUS_CLOSED, 'ends_at' => now()->subDay()]);
    $this->post("/admin/polls/{$emptyDraft->id}/status", ['status' => 'published'])
        ->assertSessionHasErrors('status');
    expect($emptyDraft->fresh()->status)->toBe(Poll::STATUS_CLOSED);
});

test('copying poll creates drafts with sequential suffixes without copying links or responses and soft-delete moves to trashed', function (): void {
    $poll = Poll::create([
        'category_id' => $this->category->id,
        'created_by' => $this->admin->id,
        'title' => 'Базовый опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $q = $poll->questions()->create([
        'position' => 1,
        'type' => 'single',
        'text' => 'Вопрос',
        'is_required' => true,
    ]);
    $q->options()->create(['position' => 1, 'text' => 'Да']);
    $q->options()->create(['position' => 2, 'text' => 'Нет']);

    ShortLinkCode::create(['code' => 'AAAAAAA', 'poll_id' => $poll->id, 'created_at' => now()]);
    ShortLink::create(['poll_id' => $poll->id, 'code' => 'AAAAAAA', 'name' => 'Link']);
    Response::create([
        'poll_id' => $poll->id,
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);

    $this->post("/admin/polls/{$poll->id}/copy")->assertRedirect();
    $copy1 = Poll::where('title', 'Базовый опрос (копия)')->first();
    expect($copy1)->not->toBeNull();
    expect($copy1->status)->toBe(Poll::STATUS_DRAFT);
    expect($copy1->questions)->toHaveCount(1);
    expect($copy1->shortLinks)->toHaveCount(0);
    expect($copy1->responses)->toHaveCount(0);

    $this->post("/admin/polls/{$poll->id}/copy")->assertRedirect();
    expect(Poll::where('title', 'Базовый опрос (копия 2)')->exists())->toBeTrue();

    // Soft delete
    $this->delete("/admin/polls/{$poll->id}")->assertRedirect('/admin/polls');
    expect(Poll::find($poll->id))->toBeNull();
    expect(Poll::onlyTrashed()->find($poll->id))->not->toBeNull();

    $this->get('/admin/polls/trashed')->assertOk()->assertSee('Базовый опрос');
    $this->get("/admin/polls/{$poll->id}/responses")->assertOk();
    $this->get("/admin/polls/{$poll->id}/stats")->assertOk();
});
