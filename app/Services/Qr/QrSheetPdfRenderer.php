<?php

namespace App\Services\Qr;

use Dompdf\Dompdf;
use Dompdf\Options;
use RuntimeException;

/**
 * Render the printable A4 QR sheet fully in memory before the response starts.
 */
final class QrSheetPdfRenderer
{
    /**
     * Render the QR sheet and return the PDF binary.
     */
    public function render(string $qrPngDataUrl): string
    {
        $html = view('pdf.qr-sheet', [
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
    public function renderBulk(array $qrPngData): string
    {
        $html = view('pdf.qr-sheet-bulk', [
            'chunks' => array_chunk($qrPngData, 12),
        ])->render();

        $dompdf = $this->renderHtml($html);
        $expectedPages = (int) ceil(count($qrPngData) / 12);

        if ($dompdf->getCanvas()->get_page_count() !== $expectedPages) {
            throw new RuntimeException('Bulk QR sheet PDF page count does not match the expected page count.');
        }

        return $dompdf->output();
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
