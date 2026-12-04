<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Marks a quote as sent, the first time its link goes to the client.
 */
final class SendQuote
{
    /**
     * Sending again leaves the quote as it is: one transition and one line in
     * the timeline, however many times the worker opens WhatsApp.
     *
     * @throws QuoteStateException when the quote cannot be sent
     */
    public function handle(Quote $quote): Quote
    {
        return DB::transaction(function () use ($quote): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isSendable()) {
                throw QuoteStateException::notSendable();
            }

            if ($locked->validityHasPassed()) {
                throw QuoteStateException::validityPassed();
            }

            if ($locked->status === QuoteStatus::Draft) {
                $locked->status = QuoteStatus::Sent;
                $locked->sent_at = now();
                $locked->save();
                $locked->record(QuoteEventType::Sent);
            }

            return $locked;
        });
    }
}
