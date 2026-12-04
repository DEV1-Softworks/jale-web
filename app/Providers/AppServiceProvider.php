<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // @money($centavos) prints "$1,234.50", escaped. Views never format
        // amounts themselves.
        Blade::directive('money', static fn (string $expression): string => '<?php echo e(\\'.Money::class.'::format('.$expression.')); ?>');

        // @localtime($timestamp) prints a UTC timestamp in the time of
        // central Mexico, escaped.
        Blade::directive('localtime', static fn (string $expression): string => '<?php echo e(\\'.LocalTime::class.'::format('.$expression.')); ?>');

        $this->configureRateLimits();
    }

    /**
     * Limits by IP address. Phones on a mobile network often share one, so
     * the limits leave room for several people behind the same address.
     */
    private function configureRateLimits(): void
    {
        RateLimiter::for('public-pages', static fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip() ?? 'unknown'));

        RateLimiter::for('registration', static fn (Request $request): Limit => Limit::perHour(10)->by($request->ip() ?? 'unknown'));
    }
}
