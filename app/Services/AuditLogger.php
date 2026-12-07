<?php

namespace App\Services;

use App\Models\AuditLog;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    private static ?string $overrideAction = null;

    private static bool $paused = false;

    public static function currentAction(string $default = 'created'): string
    {
        return self::$overrideAction ?? $default;
    }

    public static function isPaused(): bool
    {
        return self::$paused;
    }

    public static function withAction(string $action, callable $callback): mixed
    {
        $previous = self::$overrideAction;
        self::$overrideAction = $action;

        try {
            return $callback();
        } finally {
            self::$overrideAction = $previous;
        }
    }

    public static function withoutLogging(callable $callback): mixed
    {
        $previous = self::$paused;
        self::$paused = true;

        try {
            return $callback();
        } finally {
            self::$paused = $previous;
        }
    }

    public static function log(
        string $action,
        string $entityType,
        ?int $entityId,
        ?array $oldValues = null,
        ?array $newValues = null,
        ?int $userId = null,
    ): void {
        if (self::$paused) {
            return;
        }

        $actorId = $userId ?? Auth::id();
        if ($actorId === null) {
            return;
        }

        AuditLog::create([
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'ip_address' => request()?->ip(),
            'created_at' => now()->utc(),
        ]);
    }

    /**
     * Returns [$oldValues, $newValues] containing only attributes that actually changed.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public static function diffAttributes(Model $model, array $excludedKeys = []): array
    {
        $excluded = array_flip(array_merge(
            ['created_at', 'updated_at', 'deleted_at'],
            $excludedKeys
        ));

        $old = [];
        $new = [];

        foreach ($model->getChanges() as $key => $newValue) {
            if (isset($excluded[$key])) {
                continue;
            }

            $originalValue = $model->getRawOriginal($key);
            $normalizedOld = self::normalizeValue($originalValue);
            $normalizedNew = self::normalizeValue($model->getAttribute($key));

            if ($normalizedOld === $normalizedNew) {
                continue;
            }

            $old[$key] = $normalizedOld;
            $new[$key] = $normalizedNew;
        }

        return [$old, $new];
    }

    private static function normalizeValue(mixed $value): mixed
    {
        if ($value instanceof CarbonInterface) {
            return $value->copy()->setTimezone('UTC')->toIso8601String();
        }

        if (is_bool($value) || is_int($value) || is_float($value) || $value === null) {
            return $value;
        }

        return (string) $value;
    }
}
