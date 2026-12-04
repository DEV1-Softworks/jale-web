<?php

declare(strict_types=1);

namespace App\Providers;

use App\Pey\WorkerCredentialsResolver;
use App\Support\LocalTime;
use App\Support\Money;
use Dev1\Pey\Laravel\Tenancy\TenantCredentialsResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Each worker charges with their own Pey account. One resolver per
        // request cycle tells the Pey packages whose credentials to use.
        $this->app->singleton(WorkerCredentialsResolver::class);
        $this->app->bind(
            TenantCredentialsResolver::class,
            static fn (Application $app): TenantCredentialsResolver => $app->make(WorkerCredentialsResolver::class),
        );
    }

    public function boot(): void
    {
        // @money($centavos) prints "$1,234.50", escaped. Views never format
        // amounts themselves.
        Blade::directive('money', static fn (string $expression): string => '<?php echo e(\\'.Money::class.'::format('.$expression.')); ?>');

        // @localtime($timestamp) prints a UTC timestamp in the time of
        // central Mexico, escaped.
        Blade::directive('localtime', static fn (string $expression): string => '<?php echo e(\\'.LocalTime::class.'::format('.$expression.')); ?>');

        // @localdate($date) prints a calendar date, such as a quote's
        // validity, escaped.
        Blade::directive('localdate', static fn (string $expression): string => '<?php echo e(\\'.LocalTime::class.'::formatDate('.$expression.')); ?>');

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

        // The lead form writes to the database and sends an email: a few a
        // minute to one worker, and a ceiling per hour across all of them.
        RateLimiter::for('leads', static function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $slug = $request->route('worker');

            return [
                Limit::perMinute(3)->by('leads:worker:'.$ip.'|'.(is_string($slug) ? $slug : '')),
                Limit::perHour(20)->by('leads:all:'.$ip),
            ];
        });

        // Each attempt makes a request to Pey with a key the worker typed:
        // a few a minute is plenty, and it cannot be used to try keys.
        RateLimiter::for('pey-connection', static function (Request $request): array {
            $who = $request->user()?->getAuthIdentifier();
            $key = is_int($who) || is_string($who) ? 'user:'.$who : 'ip:'.($request->ip() ?? 'unknown');

            return [
                Limit::perMinute(5)->by('pey-connection:minute:'.$key),
                Limit::perHour(20)->by('pey-connection:hour:'.$key),
            ];
        });
    }
}
