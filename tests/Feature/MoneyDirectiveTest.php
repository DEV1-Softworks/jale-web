<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Blade;

it('prints amounts with the @money directive', function (): void {
    expect(Blade::render('@money($centavos)', ['centavos' => 1_234_50]))->toBe('$1,234.50')
        ->and(Blade::render('Total: @money($a + $b)', ['a' => 50, 'b' => 50]))->toBe('Total: $1.00');
});

it('prints a negative amount with the sign first', function (): void {
    expect(Blade::render('@money($centavos)', ['centavos' => -5]))->toBe('-$0.05');
});
