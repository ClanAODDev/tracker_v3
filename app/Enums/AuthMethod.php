<?php

namespace App\Enums;

use Illuminate\Http\Request;

enum AuthMethod: string
{
    case Discord = 'discord';
    case Forum   = 'forum';

    public const SESSION_KEY = 'auth_via';

    public function remember(): void
    {
        session([self::SESSION_KEY => $this->value]);
    }

    public static function of(Request $request): ?self
    {
        return self::tryFrom((string) $request->session()->get(self::SESSION_KEY));
    }
}
