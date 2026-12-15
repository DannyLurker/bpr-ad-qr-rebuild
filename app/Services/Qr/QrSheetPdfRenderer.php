<?php

namespace App\Services\Qr;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Render the printable A4 QR sheet fully in memory before the response starts.
 */
final class QrSheetPdfRenderer
{
    private const LOGO_PATH = 'images/logo-ad-monochrome.png';

    private const FOOTER_TEXT = 'BPR Agra Dhana · Terminal layanan nasabah';

    /**
     * Render the QR sheet and return the PDF binary.
     */
    public function render(string $qrPngDataUrl): string
    {
        $html = view('pdf.qr-sheet', [
            'bankName' => (string) config('app.name'),
            'footerText' => self::FOOTER_TEXT,
            'logoDataUri' => $this->logoDataUri(),
            'qrPngDataUrl' => $qrPngDataUrl,
        ])->render();

        $dompdf = $this->renderHtml($html);

        if ($dompdf->getCanvas()->get_page_count() !== 1) {
            throw new RuntimeException('QR sheet PDF must fit on one A4 page.');
        }

        return $dompdf->output();
    }

    /**
     * Render a combined multi page QR sheet grid and return the PDF binary.
     *
     * @param  list<array{cif: string, qrPngDataUrl: string}>  $qrPngData
     */
    public function renderBulk(array $qrPngData, string $logoDataUri): string
    {
        $html = view('pdf.qr-sheet-bulk', [
            'bankName' => (string) config('app.name'),
            'footerText' => self::FOOTER_TEXT,
            'logoDataUri' => $logoDataUri,
            'chunks' => array_chunk($qrPngData, 12),
        ])->render();

        $dompdf = $this->renderHtml($html);
        $expectedPages = (int) ceil(count($qrPngData) / 12);

        if ($dompdf->getCanvas()->get_page_count() !== $expectedPages) {
            throw new RuntimeException('Bulk QR sheet PDF page count does not match the expected page count.');
        }

        return $dompdf->output();
    }

    public function logoDataUri(): string
    {
        $path = public_path(self::LOGO_PATH);

        if (! File::isFile($path) || ! File::isReadable($path)) {
            Log::error('QR sheet logo is missing or unreadable.', [
                'path' => $path,
            ]);

            throw new RuntimeException('QR sheet logo is missing or unreadable.');
        }

        $imageInfo = @getimagesize($path);

        if (! is_array($imageInfo) || $imageInfo['mime'] !== 'image/png') {
            Log::error('QR sheet logo is not a readable PNG image.', [
                'path' => $path,
            ]);

            throw new RuntimeException('QR sheet logo is not a readable PNG image.');
        }

        $contents = File::get($path);

        if ($contents === '') {
            Log::error('QR sheet logo file is empty.', [
                'path' => $path,
            ]);

            throw new RuntimeException('QR sheet logo file is empty.');
        }

        return 'data:image/png;base64,' . base64_encode($contents);
    }

    private function renderHtml(string $html): Dompdf
    {
        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return $dompdf;
    }
}
