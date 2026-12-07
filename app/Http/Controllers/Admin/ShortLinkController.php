<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreShortLinkRequest;
use App\Models\Poll;
use App\Models\ShortLink;
use App\Services\ShortLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ShortLinkController extends Controller
{
    public function __construct(
        private readonly ShortLinkService $shortLinkService,
    ) {
    }

    public function index(Poll $poll): View
    {
        $this->authorize('viewAny', ShortLink::class);

        $shortLinks = $poll->shortLinks()->orderByDesc('created_at')->get();

        return view('admin.short-links.index', [
            'poll' => $poll,
            'shortLinks' => $shortLinks,
        ]);
    }

    public function store(StoreShortLinkRequest $request, Poll $poll): RedirectResponse
    {
        $shortLink = $this->shortLinkService->create($poll, $request->validated());

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('success', "Короткая ссылка «{$shortLink->name}» создана.")
            ->with('generated_short_link', $shortLink->public_url);
    }

    public function toggle(Poll $poll, ShortLink $shortLink): RedirectResponse
    {
        abort_unless((int) $shortLink->poll_id === (int) $poll->id, 404);
        $this->authorize('toggle', $shortLink);

        $updated = $this->shortLinkService->toggleActive($shortLink);
        $state = $updated->is_active ? 'включена' : 'отключена';

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('success', "Ссылка «{$updated->name}» {$state}.");
    }

    public function destroy(Poll $poll, ShortLink $shortLink): RedirectResponse
    {
        abort_unless((int) $shortLink->poll_id === (int) $poll->id, 404);
        $this->authorize('delete', $shortLink);

        $name = $shortLink->name;
        $this->shortLinkService->delete($shortLink);

        return redirect()
            ->route('admin.polls.links.index', $poll)
            ->with('success', "Ссылка «{$name}» удалена (собранные ответы сохранены).");
    }
}
