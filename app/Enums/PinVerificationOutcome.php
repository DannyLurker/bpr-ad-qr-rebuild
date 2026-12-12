<?php

namespace App\Enums;

enum PinVerificationOutcome: string
{
    case Verified = 'verified';
    case WrongPin = 'wrong_pin';
    case Locked = 'locked';
}
