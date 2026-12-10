<?php

namespace App\Services\Qr;

use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Color\Color;
use Endroid\QrCode\Encoding\Encoding;
use Endroid\QrCode\ErrorCorrectionLevel;
use Endroid\QrCode\QrCode;
use Endroid\QrCode\RoundBlockSizeMode;
use Endroid\QrCode\Writer\PngWriter;
use Endroid\QrCode\Writer\Result\GdResult;
use GdImage;
use RuntimeException;

class QrPngRenderer
{
    public const SIZE = 512;

    public const QUIET_ZONE_MODULES = 4;

    /**
     * Render a payload as a 512 by 512 PNG data URL.
     */
    public function renderDataUrl(string $payload): string
    {
        $writer = new PngWriter;
        $matrix = $writer->getMatrix($this->qrCode($payload, self::SIZE, 0));

        $blockCount = $matrix->getBlockCount();
        $blockSize = intdiv(
            self::SIZE,
            $blockCount + (self::QUIET_ZONE_MODULES * 2),
        );

        if ($blockSize < 1) {
            throw new RuntimeException(
                'Unable to render QR code: the payload is too large for the target size.'
            );
        }

        $margin = self::QUIET_ZONE_MODULES * $blockSize;
        $result = (new Builder(
            writer: $writer,
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $blockCount * $blockSize,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::None,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        ))->build();

        if (! $result instanceof GdResult) {
            throw new RuntimeException(
                'Unable to render QR code: expected a GD image result.'
            );
        }

        $image = $result->getImage();
        $canvas = imagecreatetruecolor(self::SIZE, self::SIZE);

        if (! $canvas instanceof GdImage) {
            throw new RuntimeException(
                'Unable to render QR code: failed to create the image canvas.'
            );
        }

        $white = imagecolorallocate($canvas, 255, 255, 255);

        if ($white === false) {
            throw new RuntimeException(
                'Unable to render QR code: failed to allocate the background color.'
            );
        }

        imagefill($canvas, 0, 0, $white);
        imagecopyresized(
            $canvas,
            $image,
            0,
            0,
            0,
            0,
            self::SIZE,
            self::SIZE,
            imagesx($image),
            imagesy($image),
        );

        ob_start();
        imagepng($canvas);
        $png = ob_get_clean();

        imagedestroy($canvas);
        imagedestroy($image);

        if (! is_string($png) || $png === '') {
            throw new RuntimeException(
                'Unable to render QR code: the PNG encoder returned no data.'
            );
        }

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private function qrCode(string $payload, int $size, int $margin): QrCode
    {
        return new QrCode(
            data: $payload,
            encoding: new Encoding('UTF-8'),
            errorCorrectionLevel: ErrorCorrectionLevel::Medium,
            size: $size,
            margin: $margin,
            roundBlockSizeMode: RoundBlockSizeMode::None,
            foregroundColor: new Color(0, 0, 0),
            backgroundColor: new Color(255, 255, 255),
        );
    }
}
