<?php

namespace App\Http\Controllers\Auth;

use App\Services\AODForumService;
use Illuminate\Http\Request;

trait AuthenticatesWithAOD
{
    protected ?string $email = null;

    protected ?int $clanId = null;

    protected array $roles = [];

    protected function validatesCredentials(Request $request): bool
    {
        $forum = app(AODForumService::class);

        $username = $forum->resolveLoginUsername((string) $request->input('username'), $request->ip());

        if ($username === null) {
            return false;
        }

        $result = $forum->authenticate(
            $username,
            $request->input('password')
        );

        if (! $result) {
            return false;
        }

        $this->clanId = $result['clan_id'];
        $this->email  = $result['email'];
        $this->roles  = $result['roles'];

        return true;
    }
}
