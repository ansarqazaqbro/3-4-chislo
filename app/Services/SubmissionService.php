<?php

namespace App\Services;

use App\Exceptions\PollUnavailableException;
use App\Models\Poll;
use App\Models\Question;
use App\Models\Response;
use App\Models\ResponseAnswer;
use App\Models\ShortLink;
use App\Models\ShortLinkCode;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Cookie;

class SubmissionService
{
    public const VISIT_COOKIE_PREFIX = 'poll_visit_';
    public const DONE_COOKIE_PREFIX = 'poll_done_';

    /**
     * Evaluates public access rules in strict priority order:
     * 1. Code missing or poll draft -> 404
     * 2. Link deleted or poll trashed -> 410
     * 3. Link inactive or expired -> 403
     * 4. Poll closed or outside [starts_at, ends_at] -> 403
     * 5. Link limit exhausted -> 403
     * 6. Browser already completed -> 200 (already_completed = true)
     * 7. Allowed -> 200 (already_completed = false)
     *
     * @return array{already_completed: bool, poll: Poll, shortLink: ShortLink}
     */
    public function resolveForAccess(string $code, Request $request): array
    {
        $codeRecord = ShortLinkCode::with('poll')->find($code);

        if (! $codeRecord || ! $codeRecord->poll) {
            throw new PollUnavailableException(
                404,
                'Опрос не найден',
                'Ссылка не существует или была указана с ошибкой.'
            );
        }

        /** @var Poll $poll */
        $poll = $codeRecord->poll;

        if (! $poll->trashed() && $poll->isDraft()) {
            throw new PollUnavailableException(
                404,
                'Опрос не найден',
                'Опрос ещё не опубликован.'
            );
        }

        if ($codeRecord->deleted_at !== null || $poll->trashed()) {
            throw new PollUnavailableException(
                410,
                'Опрос больше не доступен',
                'Опрос больше не доступен.'
            );
        }

        $shortLink = ShortLink::where('code', $code)->first();
        if (! $shortLink) {
            throw new PollUnavailableException(
                410,
                'Опрос больше не доступен',
                'Опрос больше не доступен.'
            );
        }

        if (! $shortLink->is_active || $shortLink->isExpired()) {
            throw new PollUnavailableException(
                403,
                'Ссылка недействительна',
                'Ссылка недействительна.'
            );
        }

        if ($poll->isClosed()) {
            throw new PollUnavailableException(
                403,
                'Опрос не проводится',
                'Опрос не проводится.'
            );
        }

        if ($poll->starts_at !== null && $poll->starts_at->isFuture()) {
            throw new PollUnavailableException(
                403,
                'Опрос не проводится',
                'Опрос не проводится.',
                $poll->starts_at
            );
        }

        if ($poll->ends_at !== null && $poll->ends_at->isPast()) {
            throw new PollUnavailableException(
                403,
                'Опрос не проводится',
                'Опрос не проводится.'
            );
        }

        if ($shortLink->isLimitReached()) {
            throw new PollUnavailableException(
                403,
                'Лимит прохождений исчерпан',
                'Лимит прохождений исчерпан.'
            );
        }

        if ($this->hasCompleted($code, $request)) {
            return [
                'already_completed' => true,
                'poll' => $poll,
                'shortLink' => $shortLink,
            ];
        }

        $poll->load(['questions' => fn ($q) => $q->orderBy('position')->with(['options' => fn ($o) => $o->orderBy('position')])]);

        return [
            'already_completed' => false,
            'poll' => $poll,
            'shortLink' => $shortLink,
        ];
    }

    public function hasCompleted(string $code, Request $request): bool
    {
        return $request->cookie(self::DONE_COOKIE_PREFIX.$code) === "completed:{$code}";
    }

    public function makeCompletionCookie(string $code): Cookie
    {
        return cookie(
            name: self::DONE_COOKIE_PREFIX.$code,
            value: "completed:{$code}",
            minutes: 60 * 24 * 365,
            path: '/',
            domain: null,
            secure: false,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    public function recordVisitIfNeeded(ShortLink $shortLink, Request $request): ?Cookie
    {
        $cookieName = self::VISIT_COOKIE_PREFIX.$shortLink->code;
        $dedupMinutes = (int) config('polls.visit_dedup_minutes', 30);

        $existingTimestamp = $request->cookie($cookieName);
        if (is_numeric($existingTimestamp)) {
            $ageSeconds = now()->utc()->getTimestamp() - (int) $existingTimestamp;
            if ($ageSeconds >= 0 && $ageSeconds < ($dedupMinutes * 60)) {
                return null;
            }
        }

        ShortLink::whereKey($shortLink->id)->increment('visits_count');

        return cookie(
            name: $cookieName,
            value: (string) now()->utc()->getTimestamp(),
            minutes: $dedupMinutes,
            path: '/',
            domain: null,
            secure: false,
            httpOnly: true,
            raw: false,
            sameSite: 'lax',
        );
    }

    public function issueFormToken(Request $request, string $code): string
    {
        $token = bin2hex(random_bytes(16));
        $tokens = $request->session()->get('poll_form_tokens', []);

        $cutoff = now()->utc()->getTimestamp() - (4 * 3600);
        $tokens = array_filter(
            $tokens,
            fn ($item): bool => is_array($item) && (($item['issued_at'] ?? 0) >= $cutoff)
        );

        if (count($tokens) >= 20) {
            $tokens = array_slice($tokens, -19, null, true);
        }

        $tokens[$token] = [
            'code' => $code,
            'issued_at' => now()->utc()->getTimestamp(),
        ];

        $request->session()->put('poll_form_tokens', $tokens);

        return $token;
    }

    public function submit(
        ShortLink $shortLink,
        Poll $poll,
        array $validatedAnswers,
        string $formToken,
        Request $request,
    ): Response {
        $tokens = $request->session()->get('poll_form_tokens', []);
        $tokenData = $tokens[$formToken] ?? null;

        if (! is_array($tokenData) || ($tokenData['code'] ?? null) !== $shortLink->code) {
            throw ValidationException::withMessages([
                '_form_token' => 'Форма устарела или уже была отправлена. Обновите страницу опроса.',
            ]);
        }

        $startedAt = Carbon::createFromTimestampUTC((int) $tokenData['issued_at']);

        $response = DB::transaction(function () use ($shortLink, $poll, $validatedAnswers, $startedAt, $request): Response {
            $lockedLink = ShortLink::whereKey($shortLink->id)->lockForUpdate()->first();

            if (! $lockedLink) {
                throw new PollUnavailableException(410, 'Опрос больше не доступен', 'Опрос больше не доступен.');
            }

            if (! $lockedLink->is_active || $lockedLink->isExpired()) {
                throw new PollUnavailableException(403, 'Ссылка недействительна', 'Ссылка недействительна.');
            }

            /** @var Poll|null $freshPoll */
            $freshPoll = Poll::withTrashed()
                ->with(['questions.options'])
                ->find($poll->id);

            if (! $freshPoll || $freshPoll->trashed()) {
                throw new PollUnavailableException(410, 'Опрос больше не доступен', 'Опрос больше не доступен.');
            }

            if (! $freshPoll->isPublished()
                || ($freshPoll->starts_at !== null && $freshPoll->starts_at->isFuture())
                || ($freshPoll->ends_at !== null && $freshPoll->ends_at->isPast())) {
                throw new PollUnavailableException(
                    403,
                    'Опрос не проводится',
                    'Опрос не проводится.',
                    $freshPoll->starts_at?->isFuture() ? $freshPoll->starts_at : null
                );
            }

            if ($lockedLink->isLimitReached()) {
                throw new PollUnavailableException(403, 'Лимит прохождений исчерпан', 'Лимит прохождений исчерпан.');
            }

            $submittedAt = now()->utc();
            $durationSeconds = max(0, $submittedAt->getTimestamp() - $startedAt->getTimestamp());
            $threshold = (int) config('polls.suspicious_seconds_per_question', 3) * $freshPoll->questions->count();
            $isSuspicious = $durationSeconds < $threshold;

            $createdResponse = Response::create([
                'poll_id' => $freshPoll->id,
                'short_link_id' => $lockedLink->id,
                'short_link_code' => $lockedLink->code,
                'short_link_name' => $lockedLink->name,
                'ip_address' => (string) $request->ip(),
                'user_agent' => mb_substr((string) ($request->userAgent() ?? ''), 0, 512) ?: null,
                'started_at' => $startedAt,
                'submitted_at' => $submittedAt,
                'duration_seconds' => $durationSeconds,
                'is_suspicious' => $isSuspicious,
                'is_excluded' => false,
            ]);

            $answerRows = [];
            $nowStr = $submittedAt->format('Y-m-d H:i:s');

            foreach ($freshPoll->questions as $question) {
                $value = $validatedAnswers[$question->id] ?? null;
                if ($value === null || $value === '' || $value === []) {
                    continue;
                }

                $optionsById = $question->options->keyBy('id');

                if ($question->type === Question::TYPE_SINGLE) {
                    $option = $optionsById->get((int) $value);
                    if ($option) {
                        $answerRows[] = [
                            'response_id' => $createdResponse->id,
                            'question_id' => $question->id,
                            'question_option_id' => $option->id,
                            'question_text_snapshot' => $question->text,
                            'option_text_snapshot' => $option->text,
                            'scale_value' => null,
                            'text_value' => null,
                            'created_at' => $nowStr,
                        ];
                    }
                } elseif ($question->type === Question::TYPE_MULTIPLE) {
                    $optionIds = array_unique(array_map('intval', (array) $value));
                    foreach ($optionIds as $optionId) {
                        $option = $optionsById->get($optionId);
                        if ($option) {
                            $answerRows[] = [
                                'response_id' => $createdResponse->id,
                                'question_id' => $question->id,
                                'question_option_id' => $option->id,
                                'question_text_snapshot' => $question->text,
                                'option_text_snapshot' => $option->text,
                                'scale_value' => null,
                                'text_value' => null,
                                'created_at' => $nowStr,
                            ];
                        }
                    }
                } elseif ($question->type === Question::TYPE_SCALE) {
                    $answerRows[] = [
                        'response_id' => $createdResponse->id,
                        'question_id' => $question->id,
                        'question_option_id' => null,
                        'question_text_snapshot' => $question->text,
                        'option_text_snapshot' => null,
                        'scale_value' => (int) $value,
                        'text_value' => null,
                        'created_at' => $nowStr,
                    ];
                } elseif ($question->type === Question::TYPE_TEXT) {
                    $trimmed = trim((string) $value);
                    if ($trimmed !== '') {
                        $answerRows[] = [
                            'response_id' => $createdResponse->id,
                            'question_id' => $question->id,
                            'question_option_id' => null,
                            'question_text_snapshot' => $question->text,
                            'option_text_snapshot' => null,
                            'scale_value' => null,
                            'text_value' => $trimmed,
                            'created_at' => $nowStr,
                        ];
                    }
                }
            }

            if ($answerRows !== []) {
                ResponseAnswer::insert($answerRows);
            }

            $lockedLink->increment('responses_count');

            return $createdResponse;
        });

        $request->session()->forget("poll_form_tokens.{$formToken}");

        return $response;
    }
}
