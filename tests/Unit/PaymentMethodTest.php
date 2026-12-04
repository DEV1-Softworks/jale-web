<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;

it('suggests the notification on a phone and the QR code anywhere else', function (?string $agent, PaymentMethod $expected): void {
    expect(PaymentMethod::suggestedFor($agent))->toBe($expected);
})->with([
    'Chrome on Android' => ['Mozilla/5.0 (Linux; Android 13; SM-A135M) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', PaymentMethod::Push],
    'Safari on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', PaymentMethod::Push],
    'WhatsApp\'s own browser on Android' => ['Mozilla/5.0 (Linux; Android 12; moto g22) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/130.0.0.0 Mobile Safari/537.36 WhatsApp/2.24', PaymentMethod::Push],
    'Chrome on Windows' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', PaymentMethod::Qr],
    'Safari on a Mac' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15', PaymentMethod::Qr],
    'nothing' => [null, PaymentMethod::Qr],
    'an empty header' => ['', PaymentMethod::Qr],
]);
