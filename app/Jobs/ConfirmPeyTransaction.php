<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\ConfirmPayment;
use App\Enums\PaymentMethod;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks Pey about a transaction a webhook reported, and settles its charge.
 *
 * It carries identifiers only. It makes one GET to Pey and no POST, so it
 * can be tried again; ConfirmPayment makes the change once however many
 * times this runs.
 */
final class ConfirmPeyTransaction implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120];

    public function __construct(
        public readonly string $workerUlid,
        public readonly PaymentMethod $method,
        public readonly string $payableId,
        public readonly string $transactionId,
    ) {}

    public function handle(ConfirmPayment $confirmPayment): void
    {
        $confirmPayment->handle($this->workerUlid, $this->method, $this->payableId, $this->transactionId);
    }

    /**
     * Pey could not be asked after every try. The charge stays as it was;
     * the reconciler asks again before it expires.
     */
    public function failed(?Throwable $e): void
    {
        Log::error('A transaction reported by a webhook could not be confirmed with Pey.', [
            'worker' => $this->workerUlid,
            'method' => $this->method->value,
            'transaction' => $this->transactionId,
            'exception' => $e === null ? null : $e::class,
        ]);
    }
}
