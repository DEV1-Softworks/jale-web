<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A visitor asked a worker for a quote. Carries the id only: the name and
 * phone stay in the database, out of the queue.
 */
final class LeadReceived
{
    use Dispatchable;

    public function __construct(public readonly int $leadId) {}
}
