<?php

namespace App\Support;

use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;

/**
 * QR code des documents imprimés, vers leur page publique de vérification.
 */
class CodeQr
{
    /** Image PNG en data URI */
    public static function image(string $adresse): string
    {
        return (new QRCode(new QROptions([
            'outputInterface' => QRGdImagePNG::class,
            'outputBase64' => true,
            'scale' => 4,
            'quietzoneSize' => 1,
        ])))->render($adresse);
    }
}
