<?php

namespace App\Http\Middleware;

use App\Services\DiscordTimeoutService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EndTimedOutDiscordSessions
{
    public const SESSION_KEY = 'auth_via';

    public const DISCORD = 'discord';

    public const FORUM = 'forum';

    public function __construct(private readonly DiscordTimeoutService $timeouts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null
            || $user->discord_id === null
            || $request->session()->get(self::SESSION_KEY) === self::FORUM
            || $request->session()->get('impersonating')
            || ! $this->timeouts->isTimedOut($user->discord_id)) {
            return $next($request);
        }

        $discordId = $user->discord_id;

        auth()->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors([
            'discord' => $this->timeouts->messageFor($discordId),
        ]);
    }
}
