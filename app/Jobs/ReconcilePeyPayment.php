<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ReconcilePayment;
use App\Exceptions\PeyUnavailableException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

/**
 * Asks Pey about one pending charge: the fallback for a webhook that never
 * arrived, and what closes a charge nobody paid.
 *
 * It carries the charge's id and nothing else. It only reads from Pey, and
 * the scheduler queues it again every minute while the charge is pending, so
 * it is tried once and one at a time for each charge.
 */
final class ReconcilePeyPayment implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /**
     * Seconds after which a job that never ran stops holding back the next.
     */
    public int $uniqueFor = 120;

    public function __construct(
        public readonly int $paymentId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->paymentId;
    }

    public function handle(ReconcilePayment $reconcilePayment): void
    {
        try {
            $reconcilePayment->handle($this->paymentId);
        } catch (PeyUnavailableException $e) {
            // The charge stays as it was. The next run asks again.
            Log::notice('A pending charge could not be checked with Pey.', [
                'payment_id' => $this->paymentId,
                'reason' => $e->getMessage(),
            ]);
        }
    }
}
