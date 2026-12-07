<?php

namespace App\Services;

use App\Exceptions\ShortLinkCodeCollisionException;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Models\ShortLinkCode;
use App\Support\TimezoneHelper;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ShortLinkService
{
    public function generateCode(): string
    {
        $alphabet = (string) config('polls.short_code_alphabet', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ');
        $length = (int) config('polls.short_code_length', 7);
        $maxIndex = strlen($alphabet) - 1;

        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $maxIndex)];
        }

        return $code;
    }

    public function create(Poll $poll, array $data, ?callable $codeGenerator = null): ShortLink
    {
        $maxAttempts = (int) config('polls.short_code_max_attempts', 5);
        $generator = $codeGenerator ?? fn (): string => $this->generateCode();

        $expiresAt = $data['expires_at'] ?? null;
        if ($expiresAt instanceof CarbonInterface) {
            $expiresAtUtc = $expiresAt->copy()->setTimezone('UTC');
        } else {
            $expiresAtUtc = TimezoneHelper::parseDisplayInputToUtc($expiresAt);
        }

        $responseLimit = isset($data['response_limit']) && $data['response_limit'] !== ''
            ? (int) $data['response_limit']
            : null;

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            $code = (string) $generator($attempt);

            try {
                return DB::transaction(function () use ($poll, $code, $data, $responseLimit, $expiresAtUtc): ShortLink {
                    ShortLinkCode::create([
                        'code' => $code,
                        'poll_id' => $poll->id,
                        'deleted_at' => null,
                        'created_at' => now()->utc(),
                    ]);

                    return ShortLink::create([
                        'poll_id' => $poll->id,
                        'code' => $code,
                        'name' => trim((string) $data['name']),
                        'response_limit' => $responseLimit,
                        'expires_at' => $expiresAtUtc,
                        'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                    ]);
                });
            } catch (QueryException $e) {
                if ($this->isDuplicateKeyException($e) && $attempt < $maxAttempts) {
                    continue;
                }

                if ($this->isDuplicateKeyException($e)) {
                    throw new ShortLinkCodeCollisionException(
                        "Не удалось сгенерировать уникальный короткий код за {$maxAttempts} попыток."
                    );
                }

                throw $e;
            }
        }

        throw new ShortLinkCodeCollisionException(
            "Не удалось сгенерировать уникальный короткий код за {$maxAttempts} попыток."
        );
    }

    public function toggleActive(ShortLink $shortLink): ShortLink
    {
        $shortLink->update([
            'is_active' => ! $shortLink->is_active,
        ]);

        return $shortLink->fresh();
    }

    public function delete(ShortLink $shortLink): void
    {
        DB::transaction(function () use ($shortLink): void {
            ShortLinkCode::where('code', $shortLink->code)->update([
                'deleted_at' => now()->utc(),
            ]);

            $shortLink->delete();
        });
    }

    private function isDuplicateKeyException(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;
        $driverCode = $e->errorInfo[1] ?? null;

        return $sqlState === '23000' && (int) $driverCode === 1062;
    }
}
