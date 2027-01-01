<?php

namespace App\Enums;

enum ApplicationOutcome: string
{
    case Recruited = 'recruited';
    case Left      = 'left';
    case Expired   = 'expired';
    case Removed   = 'removed';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
