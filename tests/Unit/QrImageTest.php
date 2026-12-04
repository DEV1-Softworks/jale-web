<?php

declare(strict_types=1);

use App\Support\QrImage;

it('draws a QR code as an image address with no markup of its own to escape', function (): void {
    $address = QrImage::dataUri('{"TYP":20,"ic":{"IDC":"a1b2c3"},"note":"<script>\'\""}');

    expect($address)->toMatch('#^data:image/svg\+xml;base64,[A-Za-z0-9+/]+=*$#');

    $svg = (string) base64_decode(substr($address, strlen('data:image/svg+xml;base64,')), true);

    expect($svg)->toStartWith('<?xml')
        ->toContain('<svg')
        ->toContain('width="240"')
        ->not->toContain('<script')
        ->not->toContain('style=')
        ->not->toContain('href');
});

it('draws the same image for the same content, and another for other content', function (): void {
    expect(QrImage::dataUri('uno'))->toBe(QrImage::dataUri('uno'))->not->toBe(QrImage::dataUri('dos'));
});
