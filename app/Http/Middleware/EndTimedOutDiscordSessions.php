<?php

namespace App\Http\Middleware;

use App\Enums\AuthMethod;
use App\Services\DiscordTimeoutService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EndTimedOutDiscordSessions
{
    public function __construct(private readonly DiscordTimeoutService $timeouts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || $user->discord_id === null
            || AuthMethod::of($request) === AuthMethod::Forum
            || $request->session()->get('impersonating')
            || ! $this->timeouts->isTimedOut($user->discord_id)) {
            return $next($request);
        }

        $discordId = $user->discord_id;

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return $this->timeouts->refusal($discordId);
    }
}
