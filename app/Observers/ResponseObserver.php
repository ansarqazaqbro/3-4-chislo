<?php

namespace App\Observers;

use App\Models\Response;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class ResponseObserver
{
    public function updated(Response $response): void
    {
        if (! Auth::check() || ! $response->wasChanged('is_excluded')) {
            return;
        }

        AuditLogger::log(
            action: 'excluded_changed',
            entityType: 'response',
            entityId: $response->id,
            oldValues: ['is_excluded' => (bool) $response->getRawOriginal('is_excluded')],
            newValues: ['is_excluded' => (bool) $response->is_excluded],
        );
    }
}
