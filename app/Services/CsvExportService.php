<?php

namespace App\Services;

use App\Models\Poll;
use App\Support\TimezoneHelper;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CsvExportService
{
    private const CHUNK_SIZE = 500;

    public function streamResponsesCsv(Poll $poll, array $filters = []): StreamedResponse
    {
        $questions = $poll->questions()->orderBy('position')->get(['id', 'position']);
        $filename = sprintf('poll_%d_responses_%s.csv', $poll->id, now(TimezoneHelper::displayTimezone())->format('Ymd_His'));

        $shortLinkFilter = isset($filters['short_link_id']) && $filters['short_link_id'] !== ''
            ? (string) $filters['short_link_id']
            : null;
        $dateFromUtc = TimezoneHelper::parseDateBoundaryToUtc($filters['date_from'] ?? null, false);
        $dateToUtc = TimezoneHelper::parseDateBoundaryToUtc($filters['date_to'] ?? null, true);
        $onlySuspicious = ! empty($filters['only_suspicious']);

        return response()->streamDownload(function () use ($poll, $questions, $shortLinkFilter, $dateFromUtc, $dateToUtc, $onlySuspicious): void {
            DB::connection()->disableQueryLog();

            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            // UTF-8 BOM for proper Cyrillic rendering in Excel.
            fwrite($handle, "\xEF\xBB\xBF");

            $header = [
                'ID ответа',
                'Дата (' . TimezoneHelper::displayTimezone() . ')',
                'Длительность (мм:сс)',
                'Подозрительное',
                'Исключено',
                'Ссылка',
                'IP',
                'User-Agent',
            ];

            foreach ($questions as $question) {
                $header[] = "Вопрос {$question->position} (снэпшот)";
                $header[] = "Ответ {$question->position}";
            }

            fputcsv($handle, $header, ';', '"', '\\');

            $lastId = 0;

            while (true) {
                $rows = DB::table('responses as r')
                    ->leftJoin('short_links as sl', 'sl.id', '=', 'r.short_link_id')
                    ->where('r.poll_id', $poll->id)
                    ->where('r.id', '>', $lastId)
                    ->when($shortLinkFilter === 'deleted', fn (Builder $q) => $q->whereNull('r.short_link_id'))
                    ->when($shortLinkFilter !== null && $shortLinkFilter !== 'deleted', fn (Builder $q) => $q->where('r.short_link_id', (int) $shortLinkFilter))
                    ->when($dateFromUtc !== null, fn (Builder $q) => $q->where('r.submitted_at', '>=', $dateFromUtc->format('Y-m-d H:i:s')))
                    ->when($dateToUtc !== null, fn (Builder $q) => $q->where('r.submitted_at', '<=', $dateToUtc->format('Y-m-d H:i:s')))
                    ->when($onlySuspicious, fn (Builder $q) => $q->where('r.is_suspicious', true))
                    ->orderBy('r.id')
                    ->limit(self::CHUNK_SIZE)
                    ->get([
                        'r.id',
                        'r.submitted_at',
                        'r.duration_seconds',
                        'r.is_suspicious',
                        'r.is_excluded',
                        'r.short_link_id',
                        'r.short_link_code',
                        'r.short_link_name',
                        'sl.name as active_link_name',
                        'r.ip_address',
                        'r.user_agent',
                    ]);

                if ($rows->isEmpty()) {
                    break;
                }

                $responseIds = $rows->pluck('id')->all();
                $lastId = (int) end($responseIds);

                $answersRaw = DB::table('response_answers')
                    ->whereIn('response_id', $responseIds)
                    ->orderBy('id')
                    ->get([
                        'response_id',
                        'question_id',
                        'question_text_snapshot',
                        'option_text_snapshot',
                        'scale_value',
                        'text_value',
                    ]);

                $answersGrouped = [];
                foreach ($answersRaw as $ans) {
                    $answersGrouped[(int) $ans->response_id][(int) $ans->question_id][] = $ans;
                }

                foreach ($rows as $row) {
                    $submittedUtc = Carbon::createFromFormat('Y-m-d H:i:s', $row->submitted_at, 'UTC');
                    $minutes = intdiv((int) $row->duration_seconds, 60);
                    $seconds = ((int) $row->duration_seconds) % 60;

                    if ($row->short_link_id !== null) {
                        $linkLabel = ($row->active_link_name ?: $row->short_link_name).' ['.$row->short_link_code.']';
                    } elseif ($row->short_link_code !== null) {
                        $linkLabel = ($row->short_link_name ?: 'Ссылка').' ['.$row->short_link_code.'] (удалена)';
                    } else {
                        $linkLabel = '—';
                    }

                    $csvRow = [
                        $row->id,
                        TimezoneHelper::formatDisplay($submittedUtc, 'Y-m-d H:i:s'),
                        sprintf('%02d:%02d', $minutes, $seconds),
                        $row->is_suspicious ? 'Да' : 'Нет',
                        $row->is_excluded ? 'Да' : 'Нет',
                        $linkLabel,
                        $row->ip_address,
                        $row->user_agent ?? '',
                    ];

                    foreach ($questions as $question) {
                        $items = $answersGrouped[(int) $row->id][$question->id] ?? [];
                        if ($items === []) {
                            $csvRow[] = '';
                            $csvRow[] = '';
                            continue;
                        }

                        $csvRow[] = (string) $items[0]->question_text_snapshot;

                        $parts = [];
                        foreach ($items as $item) {
                            if ($item->option_text_snapshot !== null) {
                                $parts[] = $item->option_text_snapshot;
                            } elseif ($item->scale_value !== null) {
                                $parts[] = (string) $item->scale_value;
                            } elseif ($item->text_value !== null) {
                                $parts[] = $item->text_value;
                            }
                        }

                        $csvRow[] = implode(' | ', $parts);
                    }

                    fputcsv($handle, $csvRow, ';', '"', '\\');
                }

                unset($rows, $answersRaw, $answersGrouped);
                if (function_exists('ob_flush') && ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}
