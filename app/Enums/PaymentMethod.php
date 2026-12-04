<?php

declare(strict_types=1);

namespace App\Enums;

use App\Support\Text;

/**
 * How a charge reaches the client.
 */
enum PaymentMethod: string
{
    /** A CoDi notification on the client's phone, in their bank's app. */
    case Push = 'push';

    /** A CoDi QR code on the screen, scanned with the bank's app. */
    case Qr = 'qr';

    /** A payment page at Pey, opened from a link. */
    case Link = 'link';

    private const PHONE_AGENTS = '/android|iphone|ipod|windows phone|mobile/i';

    public function label(): string
    {
        return Text::translate('payments.method.'.$this->value);
    }

    /**
     * What the client is offered first: on a phone, the notification (the
     * same phone cannot scan its own screen); on a computer, the QR code.
     */
    public static function suggestedFor(?string $userAgent): self
    {
        return preg_match(self::PHONE_AGENTS, $userAgent ?? '') === 1 ? self::Push : self::Qr;
    }
}
