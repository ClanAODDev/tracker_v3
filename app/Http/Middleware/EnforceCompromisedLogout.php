<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceCompromisedLogout
{
    /**
     * Sessions opened before a member was tagged Compromised (or via a
     * remember-me cookie) must sign in again with forum credentials.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $compromisedSince = $request->user()?->member?->compromisedSince();

        if (! $compromisedSince) {
            return $next($request);
        }

        $authenticatedAt = $request->session()->get('auth_at');

        if ($authenticatedAt && ! Auth::viaRemember() && Carbon::createFromTimestamp($authenticatedAt)->gte($compromisedSince)) {
            return $next($request);
        }

        Auth::logout();
        $request->session()->invalidate();

        return redirect()->route('login')->withErrors([
            'username' => 'Your account requires a forum login. Please sign in with your forum credentials.',
        ]);
    }
}
