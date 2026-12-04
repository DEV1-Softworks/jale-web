<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A charge was confirmed with Pey: it is now paid, or Pey reports another
 * amount. Carries the id only: names, phones and amounts stay in the
 * database, out of the queue.
 */
final class PaymentSettled
{
    use Dispatchable;

    public function __construct(public readonly int $paymentId) {}
}
