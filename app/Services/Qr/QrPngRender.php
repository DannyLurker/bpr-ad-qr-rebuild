<?php

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QRGdImagePNG;
use chillerlan\QRCode\QRCode;

final class QrPngRender
{
    public function renderDataUrl(string $payload): string
    {
        return (new QRCode([
            'outputInterface'  => QRGdImagePNG::class,
            'eccLevel'         => EccLevel::M,
            'scale'            => 8,
            'addQuietzone'     => true,
            'quietzoneSize'    => 4,
            'outputBase64'     => true,
            'imageTransparent' => false,
            'bgColor'          => [255, 255, 255],
        ]))->render($payload);
    }
}
