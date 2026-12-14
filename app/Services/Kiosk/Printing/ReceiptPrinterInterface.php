<?php

namespace App\Services\Kiosk\Printing;

use App\Services\Kiosk\Printing\Data\PrinterAddress;
use App\Services\Kiosk\Printing\Data\PrinterResult;
use App\Services\Kiosk\Printing\Data\SlipDocument;

/**
 * Sends one complete ESC/POS slip document to the configured thermal printer.
 */
interface ReceiptPrinterInterface
{
    public function print(PrinterAddress $address, SlipDocument $document): PrinterResult;
}
