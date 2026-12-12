<?php

namespace App\Enums;

enum PinChangeOutcome: string
{
    case Changed = 'changed';
    case Invalid = 'invalid';
    case Stale = 'stale';
}
