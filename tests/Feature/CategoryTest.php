<?php

use App\Models\Category;
use App\Models\Poll;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    $this->admin = User::create([
        'login' => 'admin',
        'name' => 'Администратор',
        'password' => 'toor',
        'role' => User::ROLE_ADMIN,
    ]);
    $this->actingAs($this->admin);
});

test('admin can create, update, and delete empty categories', function (): void {
    $this->post('/admin/categories', ['title' => '  Наука и техника  '])
        ->assertRedirect('/admin/categories');

    $category = Category::where('title', 'Наука и техника')->first();
    expect($category)->not->toBeNull();

    $this->put("/admin/categories/{$category->id}", ['title' => 'Наука'])
        ->assertRedirect('/admin/categories');

    expect($category->fresh()->title)->toBe('Наука');

    $this->delete("/admin/categories/{$category->id}")
        ->assertRedirect('/admin/categories');

    expect(Category::find($category->id))->toBeNull();
});

test('category title enforces case-insensitive and whitespace-trimmed uniqueness', function (): void {
    Category::create(['title' => 'IT и технологии']);

    $this->post('/admin/categories', ['title' => '  it И ТЕХНОЛОГИИ  '])
        ->assertSessionHasErrors('title');

    expect(Category::count())->toBe(1);
});

test('categories index counts active polls without N+1 queries', function (): void {
    for ($i = 1; $i <= 12; $i++) {
        $cat = Category::create(['title' => "Категория {$i}"]);
        Poll::create([
            'category_id' => $cat->id,
            'created_by' => $this->admin->id,
            'title' => "Опрос {$i}",
            'status' => $i % 2 === 0 ? Poll::STATUS_PUBLISHED : Poll::STATUS_DRAFT,
        ]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();

    $response = $this->get('/admin/categories');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    $response->assertOk();
    // 1 query for categories + withCount subqueries (no per-category N+1 queries)
    expect(count($queries))->toBeLessThanOrEqual(4);
});

test('category cannot be deleted when it has active or soft-deleted polls and db FK restricts delete', function (): void {
    $category = Category::create(['title' => 'Спорт']);
    $poll1 = Poll::create([
        'category_id' => $category->id,
        'created_by' => $this->admin->id,
        'title' => 'Опрос 1',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $poll2 = Poll::create([
        'category_id' => $category->id,
        'created_by' => $this->admin->id,
        'title' => 'Опрос 2',
        'status' => Poll::STATUS_DRAFT,
    ]);
    $poll1->delete();
    $poll2->delete();

    $response = $this->delete("/admin/categories/{$category->id}");
    $response->assertRedirect('/admin/categories');
    $response->assertSessionHas('error', fn (string $msg): bool => str_contains($msg, '2 опроса'));

    expect(Category::find($category->id))->not->toBeNull();

    // Verify DB-level ON DELETE RESTRICT
    expect(fn () => DB::table('categories')->where('id', $category->id)->delete())
        ->toThrow(QueryException::class);
});
