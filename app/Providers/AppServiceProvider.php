<?php

namespace App\Providers;

use App\Models\Issue;
use App\Observers\IssueObserver;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Issue::observe(IssueObserver::class);

        $this->configureDefaults();
        $this->configurePasswordResetUrl();
        $this->configureTrustedProxies();
        $this->configureSpaEntryPoints();
    }

    /**
     * Point password reset emails to the Vue SPA recovery route.
     */
    protected function configurePasswordResetUrl(): void
    {
        ResetPassword::createUrlUsing(static function (object $notifiable, string $token): string {
            $email = method_exists($notifiable, 'getEmailForPasswordReset')
                ? (string) $notifiable->getEmailForPasswordReset()
                : (property_exists($notifiable, 'email') ? (string) $notifiable->email : '');

            return url('/auth/reset-password').'?'.http_build_query([
                'token' => $token,
                'email' => $email,
            ]);
        });
    }

    /**
     * Trust reverse proxies configured for production deployments.
     */
    protected function configureTrustedProxies(): void
    {
        $configured = config('app.trusted_proxies', '*');

        if (is_string($configured) && $configured !== '' && $configured !== '*') {
            $proxies = array_values(array_filter(array_map('trim', explode(',', $configured))));
            TrustProxies::at($proxies !== [] ? $proxies : '*');
        } elseif (is_string($configured) && $configured !== '') {
            TrustProxies::at($configured);
        }

        if (app()->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }

    /**
     * Serve the Vue SPA for the auth entry points.
     *
     * This provider boots before Fortify, so these GET routes win dispatch
     * for /login and /register while Fortify still owns the POST actions and
     * the remaining account recovery views.
     */
    protected function configureSpaEntryPoints(): void
    {
        Route::view('/login', 'spa')->name('login');
        Route::view('/register', 'spa')->name('register');
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
