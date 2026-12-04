<?php

declare(strict_types=1);

namespace App\Actions;

use App\Events\LeadReceived;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Stores a visitor's request for a quote and tells the worker.
 */
final class SubmitLead
{
    /**
     * A double tap on a slow connection sends the same form twice. The same
     * request to the same worker within this window is stored once.
     */
    private const DUPLICATE_WINDOW_MINUTES = 10;

    public function handle(User $worker, string $name, string $phone, string $message): void
    {
        // Hashed, so the cache never holds a phone number.
        $key = 'lead:recent:'.hash('sha256', implode('|', [$worker->id, $phone, $message]));

        if (! Cache::add($key, true, now()->addMinutes(self::DUPLICATE_WINDOW_MINUTES))) {
            return;
        }

        try {
            $lead = $worker->leads()->create([
                'name' => $name,
                'phone' => $phone,
                'message' => $message,
                'privacy_accepted_at' => now(),
            ]);
        } catch (Throwable $e) {
            Cache::forget($key);

            throw $e;
        }

        LeadReceived::dispatch($lead->id);
    }
}
