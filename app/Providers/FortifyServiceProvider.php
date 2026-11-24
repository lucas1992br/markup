<?php

namespace App\Providers;

use App\Http\Responses\LoginResponse;
use App\Http\Responses\LogoutResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
    }

    /**
     * Bootstrap any application services.
     *
     * Only login/logout are enabled (see `config/fortify.php`); users are created by the Admin.
     */
    public function boot(): void
    {
        Fortify::loginView(fn (): View => view('auth.login'));

        Fortify::authenticateUsing(fn (Request $request): ?User => $this->authenticate($request));

        RateLimiter::for('login', function (Request $request): Limit {
            $throttleKey = Str::transliterate(Str::lower((string) $request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }

    /**
     * Resolve the user for the given credentials, rejecting inactive users.
     *
     * Wrong password, unknown e-mail and inactive user all return null, so Fortify
     * answers with the same generic message (`auth.failed`) in every case.
     */
    protected function authenticate(Request $request): ?User
    {
        $user = User::query()
            ->where('email', Str::lower((string) $request->input(Fortify::username())))
            ->first();

        if ($user === null || ! Hash::check((string) $request->input('password'), $user->password)) {
            return null;
        }

        return $user->is_active ? $user : null;
    }
}
