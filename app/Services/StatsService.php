<?php

namespace App\Services;

use App\Models\Poll;
use App\Models\Question;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

class StatsService
{
    /**
     * Computes poll statistics strictly via SQL aggregations in constant query count
     * regardless of question or response counts.
     *
     * @return array<string, mixed>
     */
    public function getPollStats(Poll $poll, array $filters = []): array
    {
        $poll->load([
            'questions' => fn ($q) => $q->orderBy('position')->with([
                'options' => fn ($o) => $o->orderBy('position'),
            ]),
        ]);

        $shortLinkFilter = isset($filters['short_link_id']) && $filters['short_link_id'] !== ''
            ? (string) $filters['short_link_id']
            : null;
        $dateFromUtc = TimezoneHelper::parseDateBoundaryToUtc($filters['date_from'] ?? null, false);
        $dateToUtc = TimezoneHelper::parseDateBoundaryToUtc($filters['date_to'] ?? null, true);

        $responsesCount = DB::table('responses')
            ->where('poll_id', $poll->id)
            ->where('is_excluded', false)
            ->when($shortLinkFilter === 'deleted', fn (Builder $q) => $q->whereNull('short_link_id'))
            ->when($shortLinkFilter !== null && $shortLinkFilter !== 'deleted', fn (Builder $q) => $q->where('short_link_id', (int) $shortLinkFilter))
            ->when($dateFromUtc !== null, fn (Builder $q) => $q->where('submitted_at', '>=', $dateFromUtc->format('Y-m-d H:i:s')))
            ->when($dateToUtc !== null, fn (Builder $q) => $q->where('submitted_at', '<=', $dateToUtc->format('Y-m-d H:i:s')))
            ->count();

        $answeredByQuestion = $this->baseAnswerJoin($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc)
            ->groupBy('ra.question_id')
            ->selectRaw('ra.question_id, COUNT(DISTINCT ra.response_id) as answered_count')
            ->pluck('answered_count', 'question_id')
            ->all();

        $optionCountsRaw = $this->baseAnswerJoin($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc)
            ->whereNotNull('ra.question_option_id')
            ->groupBy('ra.question_id', 'ra.question_option_id')
            ->selectRaw('ra.question_id, ra.question_option_id, COUNT(*) as cnt')
            ->get();

        $optionCounts = [];
        foreach ($optionCountsRaw as $row) {
            $optionCounts[(int) $row->question_id][(int) $row->question_option_id] = (int) $row->cnt;
        }

        $scaleDistRaw = $this->baseAnswerJoin($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc)
            ->whereNotNull('ra.scale_value')
            ->groupBy('ra.question_id', 'ra.scale_value')
            ->selectRaw('ra.question_id, ra.scale_value, COUNT(*) as cnt')
            ->get();

        $scaleDistributions = [];
        foreach ($scaleDistRaw as $row) {
            $scaleDistributions[(int) $row->question_id][(int) $row->scale_value] = (int) $row->cnt;
        }

        $scaleAverages = $this->baseAnswerJoin($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc)
            ->whereNotNull('ra.scale_value')
            ->groupBy('ra.question_id')
            ->selectRaw('ra.question_id, ROUND(AVG(ra.scale_value), 2) as avg_val')
            ->pluck('avg_val', 'question_id')
            ->all();

        $scaleMedians = $this->queryScaleMedians($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc);
        $latestTexts = $this->queryLatestTextAnswers($poll->id, $shortLinkFilter, $dateFromUtc, $dateToUtc);

        $questionStats = [];
        foreach ($poll->questions as $question) {
            $answered = (int) ($answeredByQuestion[$question->id] ?? 0);
            $skipped = $question->is_required ? 0 : max(0, $responsesCount - $answered);

            $entry = [
                'id' => $question->id,
                'position' => $question->position,
                'type' => $question->type,
                'text' => $question->text,
                'is_required' => $question->is_required,
                'answered' => $answered,
                'skipped' => $skipped,
            ];

            if ($question->type === Question::TYPE_SINGLE) {
                $orderedCounts = [];
                foreach ($question->options as $option) {
                    $orderedCounts[] = (int) ($optionCounts[$question->id][$option->id] ?? 0);
                }
                $percentages = $this->calculateLargestRemainderPercentages($orderedCounts);

                $optionsList = [];
                foreach ($question->options->values() as $idx => $option) {
                    $optionsList[] = [
                        'id' => $option->id,
                        'text' => $option->text,
                        'count' => $orderedCounts[$idx],
                        'percent' => $percentages[$idx],
                    ];
                }
                $entry['options'] = $optionsList;
            } elseif ($question->type === Question::TYPE_MULTIPLE) {
                $optionsList = [];
                foreach ($question->options as $option) {
                    $cnt = (int) ($optionCounts[$question->id][$option->id] ?? 0);
                    $percent = $answered > 0 ? round(($cnt / $answered) * 100, 1) : 0;
                    $optionsList[] = [
                        'id' => $option->id,
                        'text' => $option->text,
                        'count' => $cnt,
                        'percent' => $percent,
                    ];
                }
                $entry['options'] = $optionsList;
            } elseif ($question->type === Question::TYPE_SCALE) {
                $scaleMax = (int) ($question->scale_max ?? 5);
                $distribution = [];
                for ($v = 1; $v <= $scaleMax; $v++) {
                    $distribution[(string) $v] = (int) ($scaleDistributions[$question->id][$v] ?? 0);
                }

                $rawAvg = $scaleAverages[$question->id] ?? null;
                $rawMedian = $scaleMedians[$question->id] ?? null;

                $entry['scale_max'] = $scaleMax;
                $entry['average'] = $rawAvg !== null ? round((float) $rawAvg, 2) : null;
                $entry['median'] = $this->normalizeNumber($rawMedian);
                $entry['distribution'] = $distribution;
            } elseif ($question->type === Question::TYPE_TEXT) {
                $entry['latest_answers'] = $latestTexts[$question->id] ?? [];
            }

            $questionStats[] = $entry;
        }

        return [
            'responses_count' => $responsesCount,
            'questions' => $questionStats,
        ];
    }

    /**
     * Hamilton / Largest Remainder Method so percentages strictly sum to 100%
     * when total > 0, breaking equal-remainder ties in favor of lower position.
     *
     * @param  array<int, int>  $counts
     * @return array<int, int>
     */
    public function calculateLargestRemainderPercentages(array $counts): array
    {
        $total = array_sum($counts);
        if ($total <= 0) {
            return array_fill(0, count($counts), 0);
        }

        $floors = [];
        $remainders = [];

        foreach ($counts as $index => $count) {
            $scaled = $count * 100;
            $floors[$index] = intdiv($scaled, $total);
            $remainders[] = [
                'index' => $index,
                'remainder' => $scaled % $total,
            ];
        }

        $deficit = 100 - array_sum($floors);
        if ($deficit > 0) {
            usort($remainders, static function (array $a, array $b): int {
                if ($a['remainder'] !== $b['remainder']) {
                    return $b['remainder'] <=> $a['remainder'];
                }

                return $a['index'] <=> $b['index'];
            });

            for ($i = 0; $i < $deficit; $i++) {
                $floors[$remainders[$i]['index']]++;
            }
        }

        return $floors;
    }

    /**
     * Formats stats into the exact public REST API JSON schema.
     *
     * @return array<string, mixed>
     */
    public function formatApiPayload(Poll $poll, array $stats): array
    {
        $formattedQuestions = [];

        foreach ($stats['questions'] as $q) {
            $item = [
                'id' => $q['id'],
                'type' => $q['type'],
                'text' => $q['text'],
                'answered' => $q['answered'],
            ];

            if (! $q['is_required']) {
                $item['skipped'] = $q['skipped'];
            }

            if (in_array($q['type'], [Question::TYPE_SINGLE, Question::TYPE_MULTIPLE], true)) {
                $item['options'] = $q['options'];
            } elseif ($q['type'] === Question::TYPE_SCALE) {
                $item['scale_max'] = $q['scale_max'];
                $item['average'] = $q['average'];
                $item['median'] = $q['median'];
                $item['distribution'] = (object) $q['distribution'];
            } elseif ($q['type'] === Question::TYPE_TEXT) {
                $item['latest_answers'] = array_map(
                    static fn (array $ans): array => [
                        'text' => $ans['text'],
                        'submitted_at' => $ans['submitted_at_display'],
                    ],
                    $q['latest_answers']
                );
            }

            $formattedQuestions[] = $item;
        }

        return [
            'poll' => [
                'id' => $poll->id,
                'title' => $poll->title,
                'status' => $poll->status,
                'responses_count' => $stats['responses_count'],
            ],
            'questions' => $formattedQuestions,
        ];
    }

    private function baseAnswerJoin(int $pollId, ?string $shortLinkFilter, ?Carbon $dateFromUtc, ?Carbon $dateToUtc): Builder
    {
        return DB::table('response_answers as ra')
            ->join('responses as r', 'r.id', '=', 'ra.response_id')
            ->where('r.poll_id', $pollId)
            ->where('r.is_excluded', false)
            ->when($shortLinkFilter === 'deleted', fn (Builder $q) => $q->whereNull('r.short_link_id'))
            ->when($shortLinkFilter !== null && $shortLinkFilter !== 'deleted', fn (Builder $q) => $q->where('r.short_link_id', (int) $shortLinkFilter))
            ->when($dateFromUtc !== null, fn (Builder $q) => $q->where('r.submitted_at', '>=', $dateFromUtc->format('Y-m-d H:i:s')))
            ->when($dateToUtc !== null, fn (Builder $q) => $q->where('r.submitted_at', '<=', $dateToUtc->format('Y-m-d H:i:s')));
    }

    /**
     * @return array<int, float|int>
     */
    private function queryScaleMedians(int $pollId, ?string $shortLinkFilter, ?Carbon $dateFromUtc, ?Carbon $dateToUtc): array
    {
        [$whereSql, $bindings] = $this->buildRawResponseFilterSql($pollId, $shortLinkFilter, $dateFromUtc, $dateToUtc);

        $sql = "
            SELECT question_id, ROUND(AVG(scale_value), 2) AS median_val
            FROM (
                SELECT ra.question_id,
                       ra.scale_value,
                       ROW_NUMBER() OVER (PARTITION BY ra.question_id ORDER BY ra.scale_value ASC, ra.id ASC) AS rn,
                       COUNT(*) OVER (PARTITION BY ra.question_id) AS total_cnt
                FROM response_answers ra
                INNER JOIN responses r ON r.id = ra.response_id
                WHERE {$whereSql} AND ra.scale_value IS NOT NULL
            ) ranked
            WHERE rn IN (FLOOR((total_cnt + 1) / 2), FLOOR((total_cnt + 2) / 2))
            GROUP BY question_id
        ";

        $rows = DB::select($sql, $bindings);
        $result = [];
        foreach ($rows as $row) {
            $result[(int) $row->question_id] = $row->median_val;
        }

        return $result;
    }

    /**
     * @return array<int, list<array{text: string, submitted_at_display: string}>>
     */
    private function queryLatestTextAnswers(int $pollId, ?string $shortLinkFilter, ?Carbon $dateFromUtc, ?Carbon $dateToUtc): array
    {
        [$whereSql, $bindings] = $this->buildRawResponseFilterSql($pollId, $shortLinkFilter, $dateFromUtc, $dateToUtc);

        $sql = "
            SELECT question_id, text_value, submitted_at
            FROM (
                SELECT ra.question_id,
                       ra.text_value,
                       r.submitted_at,
                       ROW_NUMBER() OVER (PARTITION BY ra.question_id ORDER BY r.submitted_at DESC, ra.id DESC) AS rn
                FROM response_answers ra
                INNER JOIN responses r ON r.id = ra.response_id
                WHERE {$whereSql} AND ra.text_value IS NOT NULL AND ra.text_value <> ''
            ) latest
            WHERE rn <= 10
            ORDER BY question_id ASC, submitted_at DESC
        ";

        $rows = DB::select($sql, $bindings);
        $result = [];
        foreach ($rows as $row) {
            $dt = Carbon::createFromFormat('Y-m-d H:i:s', $row->submitted_at, 'UTC');
            $result[(int) $row->question_id][] = [
                'text' => (string) $row->text_value,
                'submitted_at_display' => TimezoneHelper::formatDisplay($dt),
            ];
        }

        return $result;
    }

    /**
     * @return array{0: string, 1: list<mixed>}
     */
    private function buildRawResponseFilterSql(int $pollId, ?string $shortLinkFilter, ?Carbon $dateFromUtc, ?Carbon $dateToUtc): array
    {
        $clauses = ['r.poll_id = ?', 'r.is_excluded = 0'];
        $bindings = [$pollId];

        if ($shortLinkFilter === 'deleted') {
            $clauses[] = 'r.short_link_id IS NULL';
        } elseif ($shortLinkFilter !== null) {
            $clauses[] = 'r.short_link_id = ?';
            $bindings[] = (int) $shortLinkFilter;
        }

        if ($dateFromUtc !== null) {
            $clauses[] = 'r.submitted_at >= ?';
            $bindings[] = $dateFromUtc->format('Y-m-d H:i:s');
        }

        if ($dateToUtc !== null) {
            $clauses[] = 'r.submitted_at <= ?';
            $bindings[] = $dateToUtc->format('Y-m-d H:i:s');
        }

        return [implode(' AND ', $clauses), $bindings];
    }

    private function normalizeNumber(mixed $value): int|float|null
    {
        if ($value === null) {
            return null;
        }

        $float = (float) $value;
        if (abs($float - round($float)) < 0.0001) {
            return (int) round($float);
        }

        return round($float, 2);
    }
}
