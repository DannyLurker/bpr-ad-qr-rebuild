<?php

namespace App\Enums;

enum CustomerPinStatus: string
{
    case NotProvisioned = 'not_provisioned';
    case Locked = 'locked';
    case TempPin = 'temp_pin';
    case Active = 'active';
}
