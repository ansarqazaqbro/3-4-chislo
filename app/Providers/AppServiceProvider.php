<?php

namespace App\Providers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Poll;
use App\Models\Response;
use App\Models\ShortLink;
use App\Observers\ApiTokenObserver;
use App\Observers\CategoryObserver;
use App\Observers\PollObserver;
use App\Observers\ResponseObserver;
use App\Observers\ShortLinkObserver;
use App\Policies\ApiTokenPolicy;
use App\Policies\AuditLogPolicy;
use App\Policies\CategoryPolicy;
use App\Policies\PollPolicy;
use App\Policies\ResponsePolicy;
use App\Policies\ShortLinkPolicy;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::defaultView('components.pagination');
        Paginator::defaultSimpleView('components.pagination');

        Gate::policy(Category::class, CategoryPolicy::class);
        Gate::policy(Poll::class, PollPolicy::class);
        Gate::policy(ShortLink::class, ShortLinkPolicy::class);
        Gate::policy(Response::class, ResponsePolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(ApiToken::class, ApiTokenPolicy::class);

        Category::observe(CategoryObserver::class);
        Poll::observe(PollObserver::class);
        ShortLink::observe(ShortLinkObserver::class);
        Response::observe(ResponseObserver::class);
        ApiToken::observe(ApiTokenObserver::class);

        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof \App\Models\User) {
                AuditLogger::log(
                    action: 'login',
                    entityType: 'user',
                    entityId: $event->user->id,
                    oldValues: null,
                    newValues: ['login' => $event->user->login],
                    userId: $event->user->id,
                );
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof \App\Models\User) {
                AuditLogger::log(
                    action: 'logout',
                    entityType: 'user',
                    entityId: $event->user->id,
                    oldValues: ['login' => $event->user->login],
                    newValues: null,
                    userId: $event->user->id,
                );
            }
        });

        RateLimiter::for('poll-submit', function (Request $request) {
            $limit = (int) config('polls.public_submit_rate_limit_per_minute', 10);

            return Limit::perMinute($limit)->by((string) $request->ip());
        });

        RateLimiter::for('api-stats', function (Request $request) {
            $limit = (int) config('polls.api_rate_limit_per_minute', 60);
            $token = $request->attributes->get('api_token');
            $key = $token instanceof ApiToken ? 'token:'.$token->id : 'ip:'.$request->ip();

            return Limit::perMinute($limit)->by($key);
        });
    }
}
