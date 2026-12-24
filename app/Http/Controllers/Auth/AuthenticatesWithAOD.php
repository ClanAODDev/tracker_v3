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
        $username = $this->resolvedLoginUsername($request);

        if ($username === null) {
            return false;
        }

        $result = app(AODForumService::class)->authenticate(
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

    protected function resolvedLoginUsername(Request $request): ?string
    {
        if (! $request->attributes->has('resolved_login_username')) {
            $request->attributes->set(
                'resolved_login_username',
                app(AODForumService::class)->resolveLoginUsername((string) $request->input('username'), $request->ip())
            );
        }

        return $request->attributes->get('resolved_login_username');
    }
}
