<?php

use App\Models\ApiToken;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Models\ShortLinkCode;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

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
});

test('guests are redirected to admin login from protected admin routes', function (): void {
    $this->get('/admin/polls')->assertRedirect('/admin/login');
    $this->get('/admin/categories')->assertRedirect('/admin/login');
    $this->get('/admin/audit')->assertRedirect('/admin/login');
    $this->get('/admin/api-tokens')->assertRedirect('/admin/login');
    $this->post('/admin/categories', ['title' => 'Test'])->assertRedirect('/admin/login');
});

test('successful login regenerates session and logout requires POST', function (): void {
    $oldSessionId = session()->getId();

    $response = $this->post('/admin/login', [
        'login' => 'admin',
        'password' => 'toor',
    ]);

    $response->assertRedirect('/admin/polls');
    $this->assertAuthenticatedAs($this->admin);
    expect(session()->getId())->not->toBe($oldSessionId);

    $this->get('/admin/logout')->assertStatus(405);

    $this->post('/admin/logout')->assertRedirect('/admin/login');
    $this->assertGuest();
});

test('five failed login attempts lock out login+IP for 60 seconds and success resets counter', function (): void {
    $key = 'admin-login:admin|127.0.0.1';
    RateLimiter::clear($key);

    for ($i = 1; $i <= 4; $i++) {
        $this->post('/admin/login', [
            'login' => 'admin',
            'password' => 'wrong-pass',
        ])->assertSessionHasErrors('login');
    }

    // 5th failed attempt triggers lockout
    $fifth = $this->post('/admin/login', [
        'login' => 'admin',
        'password' => 'wrong-pass',
    ]);
    $fifth->assertSessionHasErrors('login');
    $fifth->assertSessionHas('lockout_seconds');

    // 6th attempt even with right password is blocked while locked out
    $blocked = $this->post('/admin/login', [
        'login' => 'admin',
        'password' => 'toor',
    ]);
    $blocked->assertSessionHas('lockout_seconds');
    $this->assertGuest();

    // Another login from same IP is not locked out
    $other = $this->post('/admin/login', [
        'login' => 'analyst',
        'password' => 'an@lyst-2026',
    ]);
    $other->assertRedirect('/admin/polls');
    $this->assertAuthenticatedAs($this->analyst);
    $this->post('/admin/logout');

    // After clearing lockout window, successful login clears rate limiter
    RateLimiter::clear($key);
    $this->post('/admin/login', [
        'login' => 'admin',
        'password' => 'toor',
    ])->assertRedirect('/admin/polls');
    expect(RateLimiter::attempts($key))->toBe(0);
});

test('analyst can read admin pages and export csv but receives 403 on all mutations and api tokens', function (): void {
    $category = Category::create(['title' => 'Образование']);
    $poll = Poll::create([
        'category_id' => $category->id,
        'created_by' => $this->admin->id,
        'title' => 'Тестовый опрос',
        'status' => Poll::STATUS_PUBLISHED,
    ]);
    $question = $poll->questions()->create([
        'position' => 1,
        'type' => 'text',
        'text' => 'Ваш отзыв?',
        'is_required' => true,
    ]);
    ShortLinkCode::create(['code' => 'ABCDEFG', 'poll_id' => $poll->id, 'created_at' => now()]);
    $link = ShortLink::create(['poll_id' => $poll->id, 'code' => 'ABCDEFG', 'name' => 'Test']);
    $resp = Response::create([
        'poll_id' => $poll->id,
        'short_link_id' => $link->id,
        'short_link_code' => 'ABCDEFG',
        'short_link_name' => 'Test',
        'ip_address' => '127.0.0.1',
        'started_at' => now()->subSeconds(10),
        'submitted_at' => now(),
        'duration_seconds' => 10,
    ]);
    $token = ApiToken::create([
        'user_id' => $this->admin->id,
        'name' => 'Admin Token',
        'token_hash' => hash('sha256', 'secret-token'),
    ]);

    $this->actingAs($this->analyst);

    // Read-only routes return 200
    $this->get('/admin/polls')->assertOk();
    $this->get('/admin/polls/trashed')->assertOk();
    $this->get("/admin/polls/{$poll->id}")->assertOk();
    $this->get('/admin/categories')->assertOk();
    $this->get("/admin/polls/{$poll->id}/links")->assertOk();
    $this->get("/admin/polls/{$poll->id}/responses")->assertOk();
    $this->get("/admin/polls/{$poll->id}/responses/export")->assertOk();
    $this->get("/admin/polls/{$poll->id}/stats")->assertOk();
    $this->get('/admin/audit')->assertOk();

    // Mutating routes and API tokens return 403
    $this->get('/admin/categories/create')->assertForbidden();
    $this->post('/admin/categories', ['title' => 'Новая'])->assertForbidden();
    $this->put("/admin/categories/{$category->id}", ['title' => 'Обновлённая'])->assertForbidden();
    $this->delete("/admin/categories/{$category->id}")->assertForbidden();

    $this->get('/admin/polls/create')->assertForbidden();
    $this->post('/admin/polls', ['title' => 'Опрос', 'category_id' => $category->id])->assertForbidden();
    $this->get("/admin/polls/{$poll->id}/edit")->assertForbidden();
    $this->put("/admin/polls/{$poll->id}", ['title' => 'Опрос 2', 'category_id' => $category->id])->assertForbidden();
    $this->post("/admin/polls/{$poll->id}/status", ['status' => 'closed'])->assertForbidden();
    $this->post("/admin/polls/{$poll->id}/copy")->assertForbidden();
    $this->delete("/admin/polls/{$poll->id}")->assertForbidden();
    $this->get('/admin/polls/import')->assertForbidden();

    $this->post("/admin/polls/{$poll->id}/links", ['name' => 'Link'])->assertForbidden();
    $this->patch("/admin/polls/{$poll->id}/links/{$link->id}/toggle")->assertForbidden();
    $this->delete("/admin/polls/{$poll->id}/links/{$link->id}")->assertForbidden();

    $this->patch("/admin/polls/{$poll->id}/responses/{$resp->id}/exclude")->assertForbidden();

    $this->get('/admin/api-tokens')->assertForbidden();
    $this->post('/admin/api-tokens', ['name' => 'New'])->assertForbidden();
    $this->patch("/admin/api-tokens/{$token->id}/revoke")->assertForbidden();
});
