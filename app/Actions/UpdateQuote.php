<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuoteData;
use App\Enums\QuoteEventType;
use App\Exceptions\QuoteStateException;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Changes a quote the client has not accepted yet.
 */
final class UpdateQuote
{
    /**
     * The state is checked again under a row lock: the client may accept the
     * quote while the worker has the form open.
     *
     * @throws QuoteStateException when the quote can no longer be edited
     */
    public function handle(Quote $quote, QuoteData $data): Quote
    {
        return DB::transaction(function () use ($quote, $data): Quote {
            $locked = Quote::query()->whereKey($quote->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isEditable()) {
                throw QuoteStateException::notEditable();
            }

            $locked->applyData($data);
            $locked->record(QuoteEventType::Updated);

            return $locked;
        });
    }
}
