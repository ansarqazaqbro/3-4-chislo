<?php

namespace Database\Seeders;

use App\Models\ApiToken;
use App\Models\Poll;
use App\Models\User;
use App\Services\ShortLinkService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DemoDataSeeder extends Seeder
{
    public const DEMO_API_TOKEN = 'ap_demo_local_admin_polls_token_2026';

    public function run(ShortLinkService $shortLinkService): void
    {
        $admin = User::where('login', 'admin')->first();
        if ($admin) {
            ApiToken::updateOrCreate(
                ['token_hash' => hash('sha256', self::DEMO_API_TOKEN)],
                [
                    'user_id' => $admin->id,
                    'name' => 'Local Bruno Demo',
                    'revoked_at' => null,
                ]
            );
        }

        $polls = Poll::orderBy('id')->get();
        foreach ($polls as $poll) {
            if ($poll->isDraft()) {
                continue;
            }

            if ($poll->id === 1) {
                $shortLinkService->create($poll, ['name' => 'Telegram-канал курса', 'response_limit' => 200]);
                $shortLinkService->create($poll, ['name' => 'QR-код на лекции']);
            } else {
                $shortLinkService->create($poll, ['name' => 'Основная ссылка']);
            }
        }

        $responseCounts = [
            1 => 28,
            2 => 16,
            3 => 12,
            4 => 10,
            5 => 18,
        ];

        foreach ($responseCounts as $pollId => $count) {
            if (Poll::whereKey($pollId)->exists()) {
                Artisan::call('polls:fake-responses', [
                    'poll' => $pollId,
                    'count' => $count,
                ]);
            }
        }
    }
}
