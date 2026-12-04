<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Enums\PeyConnectionStatus;
use App\Jobs\ReconcilePeyPayment;
use App\Models\Payment;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queues a check with Pey for every pending charge that is about to expire,
 * has expired, or was never answered. The scheduler runs it every minute.
 *
 * The work is in ReconcilePayment. This only decides which charges are due,
 * and never asks about a charge whose worker's key Pey has rejected.
 */
#[Signature('jale:reconcile-payments')]
#[Description('Check pending charges with Pey and expire the ones nobody paid')]
final class ReconcilePayments extends Command
{
    public function handle(): int
    {
        $closeToExpiry = now()->addSeconds(Payment::RECONCILE_LEAD_SECONDS);
        $givenForLost = now()->subSeconds(Payment::SENDING_GRACE_SECONDS);
        $queued = 0;

        Payment::query()
            ->where('status', PaymentStatus::Pending)
            ->where(static function (Builder $due) use ($closeToExpiry, $givenForLost): void {
                // Pey answered: the client can pay it until it expires.
                $due->where(static fn (Builder $answered) => $answered
                    ->whereNotNull('sent_at')
                    ->where('expires_at', '<=', $closeToExpiry));

                // Pey never answered, and by now it will not.
                $due->orWhere(static fn (Builder $unanswered) => $unanswered
                    ->whereNull('sent_at')
                    ->where(static fn (Builder $started) => $started
                        ->where('send_started_at', '<=', $givenForLost)
                        ->orWhere(static fn (Builder $never) => $never
                            ->whereNull('send_started_at')
                            ->where('created_at', '<=', $givenForLost))));
            })
            ->whereRelation('quote.worker.peyConnection', 'status', PeyConnectionStatus::Connected)
            ->select('id')
            ->lazyById()
            ->each(static function (Payment $payment) use (&$queued): void {
                ReconcilePeyPayment::dispatch($payment->id);
                $queued++;
            });

        $this->info("Charges queued to be checked with Pey: {$queued}.");

        return self::SUCCESS;
    }
}
