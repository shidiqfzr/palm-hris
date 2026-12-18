<?php

namespace App\Http\Middleware;

use App\Services\Auth\HrAccountLifecycleService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class RoleMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (Auth::check()) {
            $user = Auth::user();

            if (app(HrAccountLifecycleService::class)->isLoginBlocked($user)) {
                Auth::logout();
                if ($request->hasSession()) {
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                }

                return redirect()->route('login')->withErrors([
                    'username' => 'Sesi dihentikan karena status kepegawaian Anda telah berakhir.',
                ]);
            }

            if (in_array($user->role, $roles, true)) {
                return $next($request);
            }
        }

        abort(403, 'Unauthorized.');
    }
}
