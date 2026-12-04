<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Quote;

/**
 * What a quote's receipt adds up: the payments that were paid, and what is
 * left. Every amount is integer centavos.
 */
final readonly class Receipt
{
    /**
     * @param  list<Payment>  $payments  the paid charges, oldest first
     * @param  int  $paidCentavos  their sum
     * @param  int  $pendingCentavos  what is left of the quote's total, never below zero
     * @param  int  $extraCentavos  what was paid beyond the total, if a part was paid twice
     */
    private function __construct(
        public array $payments,
        public int $paidCentavos,
        public int $pendingCentavos,
        public int $extraCentavos,
    ) {}

    public static function for(Quote $quote): self
    {
        $payments = array_values(
            $quote->payments
                ->filter(static fn (Payment $payment): bool => $payment->status === PaymentStatus::Paid)
                ->sortBy(static fn (Payment $payment): int => $payment->paid_at?->getTimestamp() ?? 0)
                ->all(),
        );

        $paid = array_sum(array_map(static fn (Payment $payment): int => $payment->amount_centavos, $payments));

        return new self(
            $payments,
            $paid,
            max(0, $quote->total_centavos - $paid),
            max(0, $paid - $quote->total_centavos),
        );
    }

    public function isPaidInFull(): bool
    {
        return $this->pendingCentavos === 0;
    }
}
