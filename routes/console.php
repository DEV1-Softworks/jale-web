<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Schedule;

// Every minute: ask Pey about charges that are about to expire or already
// have, for the webhooks that never arrive, and expire the ones nobody paid.
// Each charge is checked by a queued job, so a run only takes a query.
Schedule::command('jale:reconcile-payments')
    ->everyMinute()
    ->withoutOverlapping(5);
