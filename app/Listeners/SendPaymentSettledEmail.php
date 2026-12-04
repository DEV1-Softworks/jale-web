<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PaymentSettled;
use App\Mail\PaymentSettledMail;
use App\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the worker by email that a client paid, or that Pey reports a
 * payment that needs their attention.
 *
 * Safe to run twice: `notified_at` is claimed with one conditional update, so
 * only the run that claims it sends. Only a verified address gets mail.
 */
final class SendPaymentSettledEmail implements ShouldQueue
{
    public int $tries = 3;

    public int $backoff = 30;

    public function handle(PaymentSettled $event): void
    {
        $payment = Payment::query()->with('quote.worker')->find($event->paymentId);
        $worker = $payment?->quote?->worker;

        if ($payment === null || $worker === null || ! $worker->hasVerifiedEmail()) {
            return;
        }

        $claimed = Payment::query()
            ->whereKey($payment->id)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            Mail::to($worker->email)->send(new PaymentSettledMail($payment));
        } catch (Throwable $e) {
            // Give the claim back so the retry can send.
            Payment::query()->whereKey($payment->id)->update(['notified_at' => null]);

            throw $e;
        }
    }
}
