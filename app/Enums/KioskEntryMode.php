<?php

namespace App\Enums;

enum KioskEntryMode: string
{
    case Qr = 'qr';
    case AccountNumber = 'account_number';
}
