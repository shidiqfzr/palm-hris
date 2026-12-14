<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Auth\HrAccountLifecycleService;
use App\Support\HrisPermission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function showLoginForm(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectForRole(Auth::user());
        }

        return view('auth.login'); // resources/views/auth/login.blade.php
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'username.required' => 'NIK wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $credentials = [
            'username' => trim((string) $request->input('username')),
            'password' => (string) $request->input('password'),
        ];

        if (Auth::attempt($credentials)) {
            $user = Auth::user();

            if (app(HrAccountLifecycleService::class)->isLoginBlocked($user)) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                Log::warning('Percobaan masuk PALM ditolak karena status kepegawaian berakhir.', [
                    'ip' => $request->ip(),
                ]);

                return back()->withErrors([
                    'username' => 'Akun Anda sudah tidak aktif karena status kepegawaian telah berakhir.',
                ])->onlyInput('username');
            }

            $request->session()->regenerate();

            $intended = $this->resolveSafeIntendedUrl($request, $user);

            if ($intended !== null) {
                return redirect()->to($intended);
            }

            return $this->redirectForRole($user);
        }

        // Log failed attempts without PII (UU PDP No. 27/2022)
        Log::warning('Percobaan masuk PALM gagal.', [
            'ip' => $request->ip(),
        ]);

        return back()->withErrors([
            'username' => 'NIK atau kata sandi tidak sesuai. Periksa kembali dan coba lagi.',
        ])->onlyInput('username');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Anda telah keluar dari sesi PALM.');
    }

    private function redirectForRole(User $user): RedirectResponse
    {
        if (HrisPermission::canAccessHrPortal($user)) {
            return redirect()->route('admin.employees.index');
        }

        return match ($user->role) {
            HrisPermission::ROLE_USER => redirect()->route('user.employees.index'),
            default => redirect('/'),
        };
    }

    private function resolveSafeIntendedUrl(Request $request, User $user): ?string
    {
        $intended = $request->session()->pull('url.intended');

        if (! is_string($intended) || $intended === '') {
            return null;
        }

        if (HrisPermission::canAccessHrPortal($user)) {
            $allowedPrefix = '/admin';
        } elseif ($user->role === HrisPermission::ROLE_USER) {
            $allowedPrefix = '/user';
        } else {
            return null;
        }

        $parsed = parse_url($intended);
        if ($parsed === false) {
            return null;
        }

        if (isset($parsed['host'])) {
            $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
            if ($parsed['host'] !== $request->getHost() && $parsed['host'] !== $appHost) {
                return null;
            }
        }

        $path = $parsed['path'] ?? '';
        if ($path !== $allowedPrefix && ! str_starts_with($path, $allowedPrefix.'/')) {
            return null;
        }

        $query = isset($parsed['query']) ? '?'.$parsed['query'] : '';

        return $path.$query;
    }
}
