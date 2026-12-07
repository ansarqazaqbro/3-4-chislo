<?php

namespace App\Console\Commands;

use App\Models\Poll;
use App\Models\Question;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateFakeResponsesCommand extends Command
{
    protected $signature = 'polls:fake-responses {poll : ID опроса} {count : Количество генерируемых ответов}';

    protected $description = 'Сгенерировать тестовые прохождения для указанного опроса';

    private const USER_AGENTS = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/130.0.0.0 Mobile Safari/537.36',
        'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_7) AppleWebKit/605.1.15 Safari/605.1.15',
    ];

    private const TEXT_SAMPLES = [
        'Отличный формат, всё понятно и структурировано.',
        'Хотелось бы больше практических примеров и разборов.',
        'В целом всё устраивает, спасибо преподавателям.',
        'Нужно улучшить расписание и добавить консультации.',
        'Очень полезно для будущей работы по специальности.',
    ];

    public function handle(ShortLinkService $shortLinkService): int
    {
        $pollId = (int) $this->argument('poll');
        $count = (int) $this->argument('count');

        if ($count < 1) {
            $this->error('Количество ответов должно быть больше 0.');

            return self::FAILURE;
        }

        /** @var Poll|null $poll */
        $poll = Poll::with(['questions.options', 'shortLinks'])->find($pollId);
        if (! $poll) {
            $this->error("Опрос с ID {$pollId} не найден.");

            return self::FAILURE;
        }

        if ($poll->questions->isEmpty()) {
            $this->error('У опроса нет ни одного вопроса.');

            return self::FAILURE;
        }

        $links = $poll->shortLinks;
        if ($links->isEmpty()) {
            $link = $shortLinkService->create($poll, ['name' => 'Автоссылка (сидер)']);
            $links = collect([$link]);
        }

        $threshold = (int) config('polls.suspicious_seconds_per_question', 3) * $poll->questions->count();
        $batchSize = 250;
        $created = 0;
        $linkIncrements = [];

        DB::connection()->disableQueryLog();

        while ($created < $count) {
            $chunkCount = min($batchSize, $count - $created);

            DB::transaction(function () use ($poll, $links, $chunkCount, $threshold, &$linkIncrements): void {
                $answerRows = [];

                for ($i = 0; $i < $chunkCount; $i++) {
                    /** @var ShortLink $link */
                    $link = $links->random();
                    $linkIncrements[$link->id] = ($linkIncrements[$link->id] ?? 0) + 1;

                    $isSuspicious = random_int(1, 100) <= 15;
                    $duration = $isSuspicious
                        ? max(1, random_int(1, max(1, $threshold - 1)))
                        : random_int(max(5, $threshold), max(25, $threshold + 90));

                    $submittedAt = Carbon::now('UTC')->subMinutes(random_int(5, 60 * 24 * 10));
                    $startedAt = $submittedAt->copy()->subSeconds($duration);

                    $response = Response::create([
                        'poll_id' => $poll->id,
                        'short_link_id' => $link->id,
                        'short_link_code' => $link->code,
                        'short_link_name' => $link->name,
                        'ip_address' => sprintf('192.168.%d.%d', random_int(0, 254), random_int(1, 254)),
                        'user_agent' => self::USER_AGENTS[array_rand(self::USER_AGENTS)],
                        'started_at' => $startedAt,
                        'submitted_at' => $submittedAt,
                        'duration_seconds' => $duration,
                        'is_suspicious' => $isSuspicious,
                        'is_excluded' => false,
                    ]);

                    $nowStr = $submittedAt->format('Y-m-d H:i:s');

                    foreach ($poll->questions as $question) {
                        if (! $question->is_required && random_int(1, 100) <= 25) {
                            continue;
                        }

                        if ($question->type === Question::TYPE_SINGLE && $question->options->isNotEmpty()) {
                            $option = $question->options->random();
                            $answerRows[] = [
                                'response_id' => $response->id,
                                'question_id' => $question->id,
                                'question_option_id' => $option->id,
                                'question_text_snapshot' => $question->text,
                                'option_text_snapshot' => $option->text,
                                'scale_value' => null,
                                'text_value' => null,
                                'created_at' => $nowStr,
                            ];
                        } elseif ($question->type === Question::TYPE_MULTIPLE && $question->options->isNotEmpty()) {
                            $min = max(1, (int) $question->min_choices);
                            $max = min($question->options->count(), (int) $question->max_choices);
                            $pick = random_int($min, max($min, $max));
                            $selected = $question->options->random($pick);

                            foreach ($selected as $option) {
                                $answerRows[] = [
                                    'response_id' => $response->id,
                                    'question_id' => $question->id,
                                    'question_option_id' => $option->id,
                                    'question_text_snapshot' => $question->text,
                                    'option_text_snapshot' => $option->text,
                                    'scale_value' => null,
                                    'text_value' => null,
                                    'created_at' => $nowStr,
                                ];
                            }
                        } elseif ($question->type === Question::TYPE_SCALE) {
                            $answerRows[] = [
                                'response_id' => $response->id,
                                'question_id' => $question->id,
                                'question_option_id' => null,
                                'question_text_snapshot' => $question->text,
                                'option_text_snapshot' => null,
                                'scale_value' => random_int(1, (int) ($question->scale_max ?? 5)),
                                'text_value' => null,
                                'created_at' => $nowStr,
                            ];
                        } elseif ($question->type === Question::TYPE_TEXT) {
                            $answerRows[] = [
                                'response_id' => $response->id,
                                'question_id' => $question->id,
                                'question_option_id' => null,
                                'question_text_snapshot' => $question->text,
                                'option_text_snapshot' => null,
                                'scale_value' => null,
                                'text_value' => self::TEXT_SAMPLES[array_rand(self::TEXT_SAMPLES)],
                                'created_at' => $nowStr,
                            ];
                        }
                    }
                }

                if ($answerRows !== []) {
                    foreach (array_chunk($answerRows, 1000) as $subChunk) {
                        ResponseAnswer::insert($subChunk);
                    }
                }
            });

            $created += $chunkCount;
        }

        foreach ($linkIncrements as $linkId => $inc) {
            ShortLink::whereKey($linkId)->update([
                'responses_count' => DB::raw("responses_count + {$inc}"),
                'visits_count' => DB::raw("GREATEST(visits_count + {$inc}, responses_count)"),
            ]);
        }

        $this->info("Сгенерировано {$created} ответов для опроса #{$poll->id} («{$poll->title}»).");

        return self::SUCCESS;
    }
}
