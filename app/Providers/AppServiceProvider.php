<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Availability\AvailabilityService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Stateless and pure: one instance is enough.
        $this->app->singleton(AvailabilityService::class);
    }

    public function boot(): void
    {
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute((int) config('slotbook.public_rate_limit'))->by($request->ip()));
        RateLimiter::for('bookings', fn (Request $request) => Limit::perMinute((int) config('slotbook.booking_rate_limit'))->by($request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(strtolower((string) $request->input('email')).'|'.$request->ip()));

        // The docs are part of the portfolio, so they are public in every environment.
        // Bearer auth is documented per route by MiddlewareAuthSecurityStrategy (config/scramble.php).
        Gate::define('viewApiDocs', fn ($user = null) => true);
    }
}
