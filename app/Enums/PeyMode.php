<?php

declare(strict_types=1);

namespace App\Enums;

use RuntimeException;

/**
 * Whether charges go to Pey or to a made-up Pey on this machine.
 */
enum PeyMode: string
{
    /** Each worker's own Pey account. Every charge is real money. */
    case Live = 'live';

    /** Nothing leaves this machine. For trying the flow and for demos. */
    case Fake = 'fake';

    /**
     * The configured mode. A value that is not one of the two stops the
     * app: a typo must never turn a rehearsal into real charges, or the
     * other way round.
     */
    public static function current(): self
    {
        $value = config('jale.pey_mode');
        $mode = is_string($value) ? self::tryFrom($value) : null;

        return $mode ?? throw new RuntimeException('PEY_MODE must be "live" or "fake".');
    }

    public function isFake(): bool
    {
        return $this === self::Fake;
    }
}
