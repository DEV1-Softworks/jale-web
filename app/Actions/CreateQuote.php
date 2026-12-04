<?php

declare(strict_types=1);

namespace App\Actions;

use App\Data\QuoteData;
use App\Enums\QuoteEventType;
use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Stores a new quote as a draft.
 */
final class CreateQuote
{
    /**
     * A double tap on a slow connection sends the form twice. Each rendered
     * form carries its own token, and one token creates one quote.
     */
    private const FORM_TOKEN_MINUTES = 30;

    private const IN_PROGRESS = 'in-progress';

    /**
     * Returns the quote, or the one this form already created. Null means the
     * first submit of this form is still being saved.
     */
    public function handle(User $worker, QuoteData $data, string $formToken): ?Quote
    {
        $key = 'quote:form:'.$worker->id.':'.hash('sha256', $formToken);
        $expiresAt = now()->addMinutes(self::FORM_TOKEN_MINUTES);

        if (! Cache::add($key, self::IN_PROGRESS, $expiresAt)) {
            $token = Cache::get($key);

            return is_string($token) && $token !== self::IN_PROGRESS
                ? $worker->quotes()->where('token', $token)->first()
                : null;
        }

        try {
            $quote = DB::transaction(function () use ($worker, $data): Quote {
                $quote = new Quote;
                $quote->user_id = $worker->id;
                $quote->status = QuoteStatus::Draft;
                $quote->applyData($data);
                $quote->record(QuoteEventType::Created);

                return $quote;
            });
        } catch (Throwable $e) {
            Cache::forget($key);

            throw $e;
        }

        Cache::put($key, $quote->token, $expiresAt);

        return $quote;
    }
}
