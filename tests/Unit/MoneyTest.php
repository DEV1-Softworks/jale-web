<?php

declare(strict_types=1);

use App\Support\Money;

describe('format', function (): void {
    it('shows centavos as pesos', function (int $centavos, string $expected): void {
        expect(Money::format($centavos))->toBe($expected);
    })->with([
        'zero' => [0, '$0.00'],
        'one centavo' => [1, '$0.01'],
        'under a peso' => [99, '$0.99'],
        'one peso' => [100, '$1.00'],
        'one decimal digit' => [150_05, '$150.05'],
        'thousands' => [1_234_50, '$1,234.50'],
        'exactly a thousand' => [1_000_00, '$1,000.00'],
        'millions' => [1_234_567_89, '$1,234,567.89'],
        'the largest form amount' => [Money::MAX_CENTAVOS, '$999,999,999,999.99'],
        'negative' => [-1_234_50, '-$1,234.50'],
        'negative under a peso' => [-5, '-$0.05'],
    ]);

    it('writes a plain decimal for inputs and APIs', function (int $centavos, string $expected): void {
        expect(Money::toDecimal($centavos))->toBe($expected);
    })->with([
        [0, '0.00'],
        [5, '0.05'],
        [1_234_50, '1234.50'],
        [-1_234_50, '-1234.50'],
    ]);
});

describe('parse', function (): void {
    it('reads what a person types', function (string $input, int $expected): void {
        expect(Money::parse($input))->toBe($expected)
            ->and(Money::tryParse($input))->toBe($expected);
    })->with([
        'whole pesos' => ['80', 80_00],
        'two decimals' => ['1234.50', 1_234_50],
        'one decimal' => ['1234.5', 1_234_50],
        'thousands separator' => ['1,234.50', 1_234_50],
        'several separators' => ['1,234,567.89', 1_234_567_89],
        'peso sign' => ['$1,234.50', 1_234_50],
        'peso sign and space' => ['$ 1,234.50', 1_234_50],
        'surrounding spaces' => ["  80.10\n", 80_10],
        'leading zeros' => ['007.05', 7_05],
        'zero' => ['0', 0],
        'zero with decimals' => ['0.00', 0],
        'the largest form amount' => ['999,999,999,999.99', Money::MAX_CENTAVOS],
    ]);

    it('refuses what is not an amount', function (string $input): void {
        expect(Money::tryParse($input))->toBeNull()
            ->and(fn (): int => Money::parse($input))->toThrow(InvalidArgumentException::class);
    })->with([
        'empty' => [''],
        'only a sign' => ['$'],
        'letters' => ['abc'],
        'negative' => ['-5'],
        'three decimals' => ['1.005'],
        'comma as decimal separator' => ['1,5'],
        'misplaced separator' => ['12,34.00'],
        'separator at the start' => [',123'],
        'two decimal points' => ['1.2.3'],
        'trailing point' => ['12.'],
        'leading point' => ['.50'],
        'scientific notation' => ['1e3'],
        'currency code' => ['100 MXN'],
        'too large' => ['1,000,000,000,000'],
        'arabic-indic digits' => ['١٢٣'],
    ]);

    it('round-trips with format and toDecimal', function (int $centavos): void {
        expect(Money::parse(Money::format($centavos)))->toBe($centavos)
            ->and(Money::parse(Money::toDecimal($centavos)))->toBe($centavos);
    })->with([0, 1, 99, 100, 1_234_50, 100_000_000_00, Money::MAX_CENTAVOS]);
});

describe('percentage', function (): void {
    it('rounds half-up to the centavo', function (int $centavos, int $percent, int $expected): void {
        expect(Money::percentage($centavos, $percent))->toBe($expected);
    })->with([
        'half of an even amount' => [1_000_00, 50, 500_00],
        'half of an odd centavo rounds up' => [1_01, 50, 51],
        'a third, rounded down' => [100_00, 33, 33_00],
        'exactly half a centavo rounds up' => [50, 5, 3],
        'just under half a centavo rounds down' => [49, 1, 0],
        'nothing' => [1_234_56, 0, 0],
        'everything' => [1_234_56, 100, 1_234_56],
        'of zero' => [0, 50, 0],
        'the largest form amount' => [Money::MAX_CENTAVOS, 100, Money::MAX_CENTAVOS],
    ]);

    it('never loses a centavo between deposit and balance', function (int $total, int $percent): void {
        $deposit = Money::percentage($total, $percent);

        expect($deposit)->toBeGreaterThanOrEqual(0)->toBeLessThanOrEqual($total)
            ->and($deposit + ($total - $deposit))->toBe($total);
    })->with([
        [1_01, 50],
        [999_99, 33],
        [1, 50],
        [1, 49],
        [12_345_67, 15],
    ]);

    it('refuses values outside its range', function (int $centavos, int $percent): void {
        expect(fn (): int => Money::percentage($centavos, $percent))->toThrow(InvalidArgumentException::class);
    })->with([
        'negative amount' => [-1, 50],
        'amount above the maximum' => [Money::MAX_CENTAVOS + 1, 50],
        'negative percentage' => [100, -1],
        'percentage above 100' => [100, 101],
    ]);
});

it('never returns a float', function (): void {
    expect(Money::parse('0.10') + Money::parse('0.20'))->toBe(30)
        ->and(Money::percentage(10, 33))->toBeInt();
});
