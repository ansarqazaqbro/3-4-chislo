<?php

namespace App\Observers;

use App\Models\Poll;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;

class PollObserver
{
    public function created(Poll $poll): void
    {
        if (! Auth::check()) {
            return;
        }

        $action = AuditLogger::currentAction('created');

        AuditLogger::log(
            action: $action,
            entityType: 'poll',
            entityId: $poll->id,
            oldValues: null,
            newValues: [
                'title' => $poll->title,
                'category_id' => $poll->category_id,
                'status' => $poll->status,
            ],
        );
    }

    public function updated(Poll $poll): void
    {
        if (! Auth::check()) {
            return;
        }

        [$old, $new] = AuditLogger::diffAttributes($poll);
        if ($new === []) {
            return;
        }

        $action = (array_keys($new) === ['status']) ? 'status_changed' : 'updated';

        AuditLogger::log(
            action: $action,
            entityType: 'poll',
            entityId: $poll->id,
            oldValues: $old,
            newValues: $new,
        );
    }

    public function deleted(Poll $poll): void
    {
        if (! Auth::check()) {
            return;
        }

        AuditLogger::log(
            action: 'deleted',
            entityType: 'poll',
            entityId: $poll->id,
            oldValues: [
                'title' => $poll->title,
                'status' => $poll->status,
            ],
            newValues: [
                'deleted_at' => $poll->deleted_at?->copy()->setTimezone('UTC')->toIso8601String(),
            ],
        );
    }
}
