<?php

namespace App\Support;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/** QR codes, drawn on this server — nothing is sent to an outside service. */
final class Qr
{
    /** PNG bytes, for placing inside a Word document. */
    public static function png(string $text): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'scale' => 8,
            'imageTransparent' => false,
        ])))->render($text);
    }

    /** A data: URI for an <img> on a web page. */
    public static function dataUri(string $text): string
    {
        return (new QRCode(new QROptions([
            'outputType' => QROutputInterface::MARKUP_SVG,
            'outputBase64' => true,
            'eccLevel' => EccLevel::M,
        ])))->render($text);
    }
}
