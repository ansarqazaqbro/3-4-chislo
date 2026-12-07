<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreApiTokenRequest;
use App\Models\ApiToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ApiTokenController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewAny', ApiToken::class);

        $tokens = ApiToken::query()
            ->with('user:id,login,name')
            ->orderByDesc('created_at')
            ->get();

        return view('admin.api-tokens.index', [
            'tokens' => $tokens,
        ]);
    }

    public function store(StoreApiTokenRequest $request): RedirectResponse
    {
        $plainToken = 'ap_'.bin2hex(random_bytes(32));

        ApiToken::create([
            'user_id' => $request->user()->id,
            'name' => $request->validated('name'),
            'token_hash' => hash('sha256', $plainToken),
        ]);

        return redirect()
            ->route('admin.api-tokens.index')
            ->with('success', 'API-токен создан. Скопируйте его сейчас — повторно он показан не будет.')
            ->with('plain_api_token', $plainToken);
    }

    public function revoke(ApiToken $apiToken): RedirectResponse
    {
        $this->authorize('revoke', $apiToken);

        if (! $apiToken->isRevoked()) {
            $apiToken->update([
                'revoked_at' => now()->utc(),
            ]);
        }

        return redirect()
            ->route('admin.api-tokens.index')
            ->with('success', "API-токен «{$apiToken->name}» отозван.");
    }
}
