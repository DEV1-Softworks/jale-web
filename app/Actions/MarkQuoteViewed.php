<?php

declare(strict_types=1);

namespace App\Actions;

use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use Illuminate\Support\Facades\DB;

/**
 * Notes the first time the client opens a quote they were sent.
 */
final class MarkQuoteViewed
{
    /**
     * Only the first visit counts: the update claims `viewed_at`, so two
     * visits at once still write one line in the timeline.
     */
    public function handle(Quote $quote): void
    {
        DB::transaction(function () use ($quote): void {
            $claimed = Quote::query()
                ->whereKey($quote->id)
                ->where('status', QuoteStatus::Sent)
                ->whereNull('viewed_at')
                ->update(['viewed_at' => now()]);

            if ($claimed === 1) {
                $quote->record(QuoteEventType::Viewed);
            }
        });
    }
}
