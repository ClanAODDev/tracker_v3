<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class DivisionName implements ValidationRule
{
    public function __construct(private readonly ?string $currentName = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === $this->currentName) {
            return;
        }

        if (! preg_match('/^[A-Za-z0-9 -]+\z/', (string) $value)) {
            $fail('Division names can only use letters, numbers, spaces and hyphens.');
        }
    }
}
