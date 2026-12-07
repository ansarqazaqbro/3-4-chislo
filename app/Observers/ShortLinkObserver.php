<?php

namespace App\Observers;

use App\Models\ShortLink;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class ShortLinkObserver
{
    public function created(ShortLink $shortLink): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'created',
            entityType: 'short_link',
            entityId: $shortLink->id,
            oldValues: null,
            newValues: [
                'poll_id' => $shortLink->poll_id,
                'code' => $shortLink->code,
                'name' => $shortLink->name,
                'response_limit' => $shortLink->response_limit,
                'expires_at' => $shortLink->expires_at?->copy()->setTimezone('UTC')->toIso8601String(),
                'is_active' => $shortLink->is_active,
            ],
        );
    }

    public function updated(ShortLink $shortLink): void
    {
        if (! Auth::check()) {
            return;
        }

        [$old, $new] = AuditLogger::diffAttributes($shortLink, ['visits_count', 'responses_count']);
        if ($new === []) {
            return;
        }

        $action = (array_keys($new) === ['is_active']) ? 'toggled' : 'updated';

        AuditLogger::log(
            action: $action,
            entityType: 'short_link',
            entityId: $shortLink->id,
            oldValues: $old,
            newValues: $new,
        );
    }

    public function deleted(ShortLink $shortLink): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'deleted',
            entityType: 'short_link',
            entityId: $shortLink->id,
            oldValues: [
                'poll_id' => $shortLink->poll_id,
                'code' => $shortLink->code,
                'name' => $shortLink->name,
            ],
            newValues: null,
        );
    }
}
