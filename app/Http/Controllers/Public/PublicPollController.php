<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\SubmitPollRequest;
use App\Models\ShortLinkCode;
use App\Services\SubmissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\View\View;

class PublicPollController extends Controller
{
    public function __construct(
        private readonly SubmissionService $submissionService,
    ) {
    }

    public function show(Request $request, string $code): HttpResponse|View
    {
        $resolved = $this->submissionService->resolveForAccess($code, $request);

        if ($resolved['already_completed']) {
            return response()->view('public.already-completed', [
                'poll' => $resolved['poll'],
                'shortLink' => $resolved['shortLink'],
            ]);
        }

        $visitCookie = $this->submissionService->recordVisitIfNeeded($resolved['shortLink'], $request);
        $formToken = $this->submissionService->issueFormToken($request, $resolved['shortLink']->code);

        $response = response()->view('public.poll', [
            'poll' => $resolved['poll'],
            'shortLink' => $resolved['shortLink'],
            'formToken' => $formToken,
        ]);

        if ($visitCookie !== null) {
            $response->withCookie($visitCookie);
        }

        return $response;
    }

    public function submit(SubmitPollRequest $request, string $code): RedirectResponse
    {
        $poll = $request->resolvedPoll();
        $shortLink = $request->resolvedShortLink();

        $this->submissionService->submit(
            shortLink: $shortLink,
            poll: $poll,
            validatedAnswers: (array) $request->input('answers', []),
            formToken: (string) $request->input('_form_token'),
            request: $request,
        );

        return redirect()
            ->route('public.poll.thanks', ['code' => $code])
            ->with('poll_completed_title', $poll->title)
            ->withCookie($this->submissionService->makeCompletionCookie($code));
    }

    public function thanks(Request $request, string $code): View
    {
        $codeRecord = ShortLinkCode::with('poll')->find($code);
        $title = $request->session()->get('poll_completed_title') ?? $codeRecord?->poll?->title;

        return view('public.thanks', [
            'pollTitle' => $title,
            'code' => $code,
        ]);
    }
}
