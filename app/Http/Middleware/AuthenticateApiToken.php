<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $plainToken = $request->bearerToken();

        if (! is_string($plainToken) || trim($plainToken) === '') {
            return response()->json([
                'message' => 'Не передан Bearer-токен авторизации.',
            ], 401);
        }

        $tokenHash = hash('sha256', trim($plainToken));

        $apiToken = ApiToken::where('token_hash', $tokenHash)
            ->whereNull('revoked_at')
            ->first();

        if (! $apiToken) {
            return response()->json([
                'message' => 'Недействительный или отозванный API-токен.',
            ], 401);
        }

        DB::table('api_tokens')
            ->where('id', $apiToken->id)
            ->update(['last_used_at' => now()->utc()]);

        $request->attributes->set('api_token', $apiToken);

        return $next($request);
    }
}
