<?php

namespace App\Enums;

enum ApplicationOutcome: string
{
    case Recruited = 'recruited';
    case Left      = 'left';
    case Expired   = 'expired';
    case Removed   = 'removed';
}
