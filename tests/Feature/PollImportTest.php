<?php

use App\Models\Category;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionOption;
use App\Models\User;
use Illuminate\Http\UploadedFile;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->category = Category::create(['title' => 'Образование']);
    $this->actingAs($this->admin);
});

test('valid json import creates draft poll with all question types', function (): void {
    $json = (string) file_get_contents(base_path('media/sample_import_poll.json'));
    $file = UploadedFile::fake()->createWithContent('import.json', $json);

    $response = $this->post('/admin/polls/import', ['file' => $file]);

    $poll = Poll::first();
    expect($poll)->not->toBeNull();
    $response->assertRedirect("/admin/polls/{$poll->id}");
    expect($poll->status)->toBe(Poll::STATUS_DRAFT);
    expect($poll->category_id)->toBe($this->category->id);
    expect($poll->questions)->toHaveCount(4);
    expect($poll->questions[0]->options)->toHaveCount(4);
    expect($poll->questions[2]->min_choices)->toBe(1);
    expect($poll->questions[2]->max_choices)->toBe(3);
});

test('json import returns validation errors with exact dotted field paths', function (): void {
    $payload = [
        'title' => 'Опрос с ошибками',
        'category' => 'Образование',
        'starts_at' => '2026-12-20T12:00:00+05:00',
        'ends_at' => '2026-12-10T12:00:00+05:00',
        'questions' => [
            [
                'type' => 'multiple',
                'text' => 'Множественный вопрос',
                'min_choices' => 2,
                'max_choices' => 5,
                'options' => [
                    ['text' => 'Вариант А'],
                    ['text' => 'Вариант Б'],
                ],
            ],
            [
                'type' => 'scale',
                'text' => 'Шкала',
                'scale_max' => 7,
            ],
            [
                'type' => 'single',
                'text' => 'Дубликат вариантов',
                'options' => [
                    ['text' => 'Одинаковый'],
                    ['text' => 'одинаковый'],
                ],
            ],
        ],
    ];

    $file = UploadedFile::fake()->createWithContent('invalid.json', json_encode($payload, JSON_UNESCAPED_UNICODE));

    $response = $this->post('/admin/polls/import', ['file' => $file]);

    $response->assertSessionHasErrors([
        'ends_at',
        'questions.0.max_choices',
        'questions.1.scale_max',
        'questions.2.options.1.text',
    ]);

    expect(Poll::count())->toBe(0);
});

test('json import rejects malformed json syntax', function (): void {
    $file = UploadedFile::fake()->createWithContent('broken.json', '{invalid-json');

    $this->post('/admin/polls/import', ['file' => $file])
        ->assertSessionHasErrors('file');

    expect(Poll::count())->toBe(0);
});

test('json import rolls back entire transaction if database insert fails midway', function (): void {
    $createdCount = 0;
    Question::creating(function () use (&$createdCount): void {
        $createdCount++;
        if ($createdCount === 2) {
            throw new RuntimeException('Forced mid-import failure');
        }
    });

    $json = (string) file_get_contents(base_path('media/sample_import_poll.json'));
    $file = UploadedFile::fake()->createWithContent('rollback.json', $json);

    $this->withoutExceptionHandling();
    expect(fn () => $this->post('/admin/polls/import', ['file' => $file]))
        ->toThrow(RuntimeException::class);

    Question::flushEventListeners();

    expect(Poll::count())->toBe(0);
    expect(Question::count())->toBe(0);
    expect(QuestionOption::count())->toBe(0);
});
