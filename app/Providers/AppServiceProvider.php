<?php

namespace App\Providers;

use App\Models\MailSetting;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
        $this->configureDefaults();
        $this->configureRateLimiting();

        // `composer dev` also runs the scheduler so scheduled emails go out locally.
        DevCommands::artisan('schedule:work', 'scheduler');
    }

    protected function configureRateLimiting(): void
    {
        // Throttles queued sends according to the user's mail settings.
        RateLimiter::for('email-sending', fn () => Limit::perMinute(MailSetting::current()->rate_limit_per_minute));

        // Public tracking endpoints. Generous because mail-provider image
        // proxies (e.g. Gmail) share IP addresses.
        RateLimiter::for('tracking', fn (Request $request) => Limit::perMinute(600)->by((string) $request->ip()));

        RateLimiter::for('webhooks', fn (Request $request) => Limit::perMinute(300)->by((string) $request->ip()));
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
