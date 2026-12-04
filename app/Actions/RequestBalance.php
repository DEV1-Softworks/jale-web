<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * The worker finished and asks for the rest: the client can now pay the
 * balance on the quote's public page.
 */
final class RequestBalance
{
    /**
     * Asking twice changes nothing the second time: one transition and one
     * line in the timeline.
     *
     * @throws QuoteStateException when the deposit has not been paid, or the quote is closed
     */
    public function handle(Quote $quote): Quote
    {
        return DB::transaction(function () use ($quote): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($locked->status === QuoteStatus::BalanceRequested) {
                return $locked;
            }

            if ($locked->status !== QuoteStatus::DepositPaid || $locked->balance_centavos <= 0) {
                throw QuoteStateException::balanceNotRequestable();
            }

            $locked->status = QuoteStatus::BalanceRequested;
            $locked->save();
            $locked->record(QuoteEventType::BalanceRequested);

            return $locked;
        });
    }
}
