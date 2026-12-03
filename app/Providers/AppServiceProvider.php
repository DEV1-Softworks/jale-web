<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Money;
use Illuminate\Support\Facades\Blade;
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
    }
}
