<?php

declare(strict_types=1);

namespace App\Providers;

use App\Enums\PeyMode;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use App\Pey\WorkerCredentialsResolver;
use App\Support\LocalTime;
use App\Support\Money;
use Dev1\Pey\Laravel\Tenancy\TenantCredentialsResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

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
        // A made-up Pey must never answer for real charges, and a mistyped
        // mode must not pass for either.
        if (PeyMode::current()->isFake() && $this->app->isProduction()) {
            throw new RuntimeException('PEY_MODE=fake cannot be used in production: no charge would be real.');
        }

        // @money($centavos) prints "$1,234.50", escaped. Views never format
        // amounts themselves.
        Blade::directive('money', static fn (string $expression): string => '<?php echo e(\\'.Money::class.'::format('.$expression.')); ?>');

        // @localtime($timestamp) prints a UTC timestamp in the time of
        // central Mexico, escaped.
        Blade::directive('localtime', static fn (string $expression): string => '<?php echo e(\\'.LocalTime::class.'::format('.$expression.')); ?>');

        // @localdate($date) prints a calendar date, such as a quote's
        // validity, escaped.
        Blade::directive('localdate', static fn (string $expression): string => '<?php echo e(\\'.LocalTime::class.'::formatDate('.$expression.')); ?>');

        // /r/{receipt}: by the receipt's own token. Until the client accepts
        // there is no agreement, so there is no receipt: 404.
        Route::bind('receipt', static fn (string $token): Quote => Quote::query()
            ->where('receipt_token', $token)
            ->whereNotNull('accepted_at')
            ->firstOrFail());

        // /q/{publicQuote}: a draft has not been sent to anyone, so for a
        // client it does not exist. 404, like an unknown token.
        Route::bind('publicQuote', static fn (string $token): Quote => Quote::query()
            ->where('token', $token)
            ->where('status', '!=', QuoteStatus::Draft)
            ->firstOrFail());

        // The number of new payments on the worker's menu, on every page
        // that has the menu.
        View::composer('layouts.navigation', static function (ViewContract $view): void {
            $user = Auth::user();

            $view->with('newPayments', $user instanceof User ? $user->newPaymentCount() : 0);
        });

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

        // Accepting writes to the database: a few tries a minute on one
        // quote, and a ceiling per hour across all of them.
        RateLimiter::for('quote-accept', static function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $token = $request->route('publicQuote');

            return [
                Limit::perMinute(5)->by('quote-accept:quote:'.$ip.'|'.(is_string($token) ? $token : '')),
                Limit::perHour(30)->by('quote-accept:all:'.$ip),
            ];
        });

        // Asking for a charge can send a notification to a phone and a
        // request to Pey: a few a minute on one quote, and a ceiling per
        // hour across all of them.
        RateLimiter::for('payment-request', static function (Request $request): array {
            $ip = $request->ip() ?? 'unknown';
            $token = $request->route('publicQuote');

            return [
                Limit::perMinute(6)->by('payment-request:quote:'.$ip.'|'.(is_string($token) ? $token : '')),
                Limit::perHour(40)->by('payment-request:all:'.$ip),
            ];
        });

        // Pey calls from a few addresses for every worker, so the limit is
        // per address and worker: far more than one worker's payments, and
        // a ceiling for anyone trying addresses or signatures.
        RateLimiter::for('pey-webhooks', static function (Request $request): Limit {
            $worker = $request->route('tenant');

            return Limit::perMinute(120)->by('pey-webhooks:'.($request->ip() ?? 'unknown').'|'.(is_string($worker) ? $worker : ''));
        });

        // A page asks every 4 seconds while a charge is waiting: 15 a
        // minute. Room for a second tab and for people behind one address.
        RateLimiter::for('payment-status', static fn (Request $request): Limit => Limit::perMinute(90)->by('payment-status:'.($request->ip() ?? 'unknown')));
    }
}
