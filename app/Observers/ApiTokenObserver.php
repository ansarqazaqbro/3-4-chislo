<?php

namespace App\Observers;

use App\Models\ApiToken;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class ApiTokenObserver
{
    public function created(ApiToken $apiToken): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'created',
            entityType: 'api_token',
            entityId: $apiToken->id,
            oldValues: null,
            newValues: [
                'name' => $apiToken->name,
                'user_id' => $apiToken->user_id,
            ],
        );
    }

    public function updated(ApiToken $apiToken): void
    {
        if (! Auth::check() || ! $apiToken->wasChanged('revoked_at') || $apiToken->revoked_at === null) {
            return;
        }

        AuditLogger::log(
            action: 'revoked',
            entityType: 'api_token',
            entityId: $apiToken->id,
            oldValues: ['revoked_at' => null],
            newValues: ['revoked_at' => $apiToken->revoked_at->copy()->setTimezone('UTC')->toIso8601String()],
        );
    }
}
