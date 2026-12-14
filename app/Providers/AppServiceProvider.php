<?php

namespace App\Providers;

use App\Models\Employee;
use App\Models\User;
use App\Observers\EmployeeObserver;
use App\Services\Formasi\FormasiCatalog;
use App\Support\HrisPermission;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FormasiCatalog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies);
        }

        Employee::observe(EmployeeObserver::class);

        $this->configureLoginRateLimit();

        Gate::define('export-data', fn (User $user) => HrisPermission::roleHas($user->role, HrisPermission::KARYAWAN_EXPORT));

        // Permanent deletion of employee master records (directory bulk action); approver-level oversight only.
        Gate::define('delete-employee', fn (User $user) => HrisPermission::roleHas($user->role, HrisPermission::KARYAWAN_DELETE));

        // Pemberhentian karyawan dari jabatan (pensiun dini, mengundurkan diri, dll.) dan pencatatan SK-nya.
        Gate::define('separate-employee', fn (User $user) => HrisPermission::roleHas($user->role, HrisPermission::KARYAWAN_MANAGE));

        // Permission => roles map from config('hris.permissions'): new roles are granted there, not in code.
        HrisPermission::register();
    }

    /**
     * Brute-force protection: at most 5 failed login attempts per minute per IP (SECURITY.md §3).
     * Only failures count, so staff signing in from one shared office IP do not lock each other out.
     */
    private function configureLoginRateLimit(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)
                ->by($request->ip())
                ->after(fn () => Auth::guest())
                ->response(function (Request $request, array $headers) {
                    return back()->withErrors([
                        'username' => "Terlalu banyak percobaan masuk. Silakan coba lagi dalam {$headers['Retry-After']} detik.",
                    ])->onlyInput('username')->withHeaders($headers);
                });
        });
    }
}
