<?php

namespace App\Enums;

enum AiScanStatus: string
{
    case AutoAdded = 'auto_added';
    case NeedsConfirmation = 'needs_confirmation';
    case Confirmed = 'confirmed';
    case NotFound = 'not_found';
}   