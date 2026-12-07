<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route('admin.polls.index');
        }

        return view('admin.auth.login');
    }

    public function login(LoginRequest $request): RedirectResponse
    {
        $login = (string) $request->validated('login');
        $password = (string) $request->validated('password');
        $throttleKey = $this->throttleKey($login, (string) $request->ip());

        $maxAttempts = (int) config('polls.login_max_attempts', 5);
        $lockoutSeconds = (int) config('polls.login_lockout_seconds', 60);

        if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
            $seconds = max(1, RateLimiter::availableIn($throttleKey));

            return back()
                ->withInput($request->only('login'))
                ->with('lockout_seconds', $seconds)
                ->withErrors([
                    'login' => "Слишком много неудачных попыток входа. Повторите через {$seconds} сек.",
                ]);
        }

        if (! Auth::attempt(['login' => $login, 'password' => $password])) {
            RateLimiter::hit($throttleKey, $lockoutSeconds);

            if (RateLimiter::tooManyAttempts($throttleKey, $maxAttempts)) {
                $seconds = max(1, RateLimiter::availableIn($throttleKey));

                return back()
                    ->withInput($request->only('login'))
                    ->with('lockout_seconds', $seconds)
                    ->withErrors([
                        'login' => "Вход временно заблокирован. Повторите через {$seconds} сек.",
                    ]);
            }

            return back()
                ->withInput($request->only('login'))
                ->withErrors([
                    'login' => 'Неверный логин или пароль.',
                ]);
        }

        RateLimiter::clear($throttleKey);
        $request->session()->regenerate();

        return redirect()->intended(route('admin.polls.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    private function throttleKey(string $login, string $ip): string
    {
        return 'admin-login:'.mb_strtolower(trim($login), 'UTF-8').'|'.$ip;
    }
}
