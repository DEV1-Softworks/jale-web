<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * The client accepts a quote on its public page, with the name and the
 * phone they type.
 */
final class AcceptQuote
{
    /**
     * Accepting twice changes nothing the second time: one transition, one
     * line in the timeline, and the name and phone of the first time.
     *
     * @param  string  $phone  10 digits
     *
     * @throws QuoteStateException when the quote was cancelled, expired or is past its validity
     */
    public function handle(Quote $quote, string $name, string $phone): Quote
    {
        return DB::transaction(function () use ($quote, $name, $phone): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if ($locked->status->isAccepted()) {
                return $locked;
            }

            if ($locked->status !== QuoteStatus::Sent) {
                throw QuoteStateException::notAcceptable();
            }

            if ($locked->validityHasPassed()) {
                throw QuoteStateException::expiredForClient();
            }

            $locked->status = QuoteStatus::Accepted;
            $locked->accepted_at = now();
            $locked->accepted_name = $name;
            $locked->accepted_phone = $phone;
            $locked->privacy_accepted_at = now();
            $locked->save();
            $locked->record(QuoteEventType::Accepted);

            return $locked;
        });
    }
}
