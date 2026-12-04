<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteStateException;
use App\Models\Payment;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a quote nobody has paid anything on.
 */
final class CancelQuote
{
    /**
     * Cancelling twice changes nothing the second time.
     *
     * @throws QuoteStateException when money has already been paid, a charge is in progress, or the quote is closed
     */
    public function handle(Quote $quote): Quote
    {
        return DB::transaction(function () use ($quote): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === QuoteStatus::Cancelled) {
                return $locked;
            }

            if (! $locked->status->isCancellable()) {
                throw QuoteStateException::notCancellable();
            }

            // A charge the client can still pay cannot be taken back from
            // Pey: cancelling now could leave a paid, cancelled quote.
            if ($locked->payments->contains(static fn (Payment $payment): bool => $payment->phase()->isOpen())) {
                throw QuoteStateException::chargeInProgress();
            }

            $locked->status = QuoteStatus::Cancelled;
            $locked->cancelled_at = now();
            $locked->save();
            $locked->record(QuoteEventType::Cancelled);

            return $locked;
        });
    }
}
