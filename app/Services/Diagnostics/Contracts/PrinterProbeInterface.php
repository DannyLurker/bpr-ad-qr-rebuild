<?php

namespace App\Services\Diagnostics\Contracts;

use App\Services\Diagnostics\Data\PrinterProbeResult;
use App\Services\Kiosk\Printing\Data\PrinterAddress;

interface PrinterProbeInterface
{
    public function probe(PrinterAddress $address): PrinterProbeResult;
}
