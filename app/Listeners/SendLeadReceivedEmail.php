<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\LeadReceived;
use App\Mail\LeadReceivedMail;
use App\Models\Lead;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Tells the worker by email that a lead arrived.
 *
 * Safe to run twice: `notified_at` is claimed with one conditional update, so
 * only the run that claims it sends. Only a verified address gets mail, so
 * nobody can register someone else's address and have Jale write to it.
 */
final class SendLeadReceivedEmail implements ShouldQueue
{
    public int $tries = 3;

    public int $backoff = 30;

    public function handle(LeadReceived $event): void
    {
        $lead = Lead::query()->with('worker')->find($event->leadId);
        $worker = $lead?->worker;

        if ($lead === null || $worker === null || ! $worker->hasVerifiedEmail()) {
            return;
        }

        $claimed = Lead::query()
            ->whereKey($lead->id)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);

        if ($claimed !== 1) {
            return;
        }

        try {
            Mail::to($worker->email)->send(new LeadReceivedMail($lead));
        } catch (Throwable $e) {
            // Give the claim back so the retry can send.
            Lead::query()->whereKey($lead->id)->update(['notified_at' => null]);

            throw $e;
        }
    }
}
