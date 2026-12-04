<?php

declare(strict_types=1);

namespace App\Support;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Draws a QR code on our own server, so a client page loads nothing from
 * another origin and the content of a charge goes nowhere else.
 */
final class QrImage
{
    /** The side of the image, in CSS pixels. */
    public const SIZE = 240;

    /**
     * An SVG as a `data:` address for the `src` of an `<img>`, which the
     * Content Security Policy allows. Base64, so it needs no escaping.
     */
    public static function dataUri(string $content): string
    {
        $writer = new Writer(new ImageRenderer(new RendererStyle(self::SIZE, 2), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content));
    }
}
