<?php

namespace App\Http\Controllers\Auth;

use App\AOD\ClanForumPermissions;
use App\Http\Controllers\Auth\Concerns\ThrottlesLogins;
use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\User;
use App\Notifications\Channel\NotifyAdminCompromisedLogin;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\View\Factory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

#[Middleware('guest', except: ['logout'])]
class LoginController extends Controller
{
    use AuthenticatesWithAOD;
    use ThrottlesLogins;

    /**
     * Where to redirect users after login / registration.
     *
     * @var string
     */
    protected $redirectTo = '/home';

    protected $decayMinutes = 5;

    /**
     * @return Factory|RedirectResponse|Response|View
     *
     * @throws ValidationException
     */
    public function login(Request $request)
    {
        $this->validate($request, [
            'username' => 'required|string',
            'password' => 'required|string',
        ]);

        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        if ($this->attemptLogin($request)) {
            return $this->sendLoginResponse($request);
        }

        $this->incrementLoginAttempts($request);

        return $this->sendFailedLoginResponse();
    }

    public function username(): string
    {
        return 'username';
    }

    public function showLoginForm(): InertiaResponse
    {
        return Inertia::render('auth/login', [
            'discordEnabled' => (bool) config('services.discord.client_id'),
            'expired'        => request()->boolean('expired'),
        ]);
    }

    /**
     * Log the user out of the application.
     *
     * @return Response
     */
    public function logout(Request $request)
    {
        $this->guard()->logout();

        $request->session()->invalidate();

        $response = response()->redirectTo('/login');

        if (str_contains(app()->environment(), 'local')) {
            $response->cookie('tracker_logged_out', true, 60);
        }

        return $response;
    }

    /**
     * Send the response after the user was authenticated.
     *
     * @return RedirectResponse
     */
    protected function sendLoginResponse(Request $request)
    {
        $request->session()->regenerate();

        $this->clearLoginAttempts($request);

        $response = $this->authenticated($request, $this->guard()->user())
            ?: redirect()->intended($this->redirectPath());

        if (str_contains(app()->environment(), 'local')) {
            $response->withoutCookie('tracker_logged_out');
        }

        return $response;
    }

    /**
     * The user has been authenticated.
     *
     * @param  mixed  $user
     * @return mixed
     */
    protected function authenticated(Request $request, $user) {}

    /**
     * Get the guard to be used during authentication.
     *
     * @return StatefulGuard
     */
    protected function guard()
    {
        return auth()->guard();
    }

    protected function redirectPath()
    {
        return $this->redirectTo;
    }

    /**
     * @throws ValidationException
     */
    protected function sendFailedLoginResponse(): never
    {
        throw ValidationException::withMessages([
            'username' => 'Invalid login credentials.',
        ]);
    }

    private function attemptLogin($request)
    {
        if ($this->validatesCredentials($request)) {
            $member = Member::where('clan_id', $this->clanId)->first();
            if (! $member) {
                return false;
            }

            if ($member->compromisedSince()) {
                Log::warning('Compromised member signed in with forum credentials', [
                    'clan_id' => $member->clan_id,
                ]);

                Notification::route('admin', config('aod.msgt-channel'))
                    ->notify(new NotifyAdminCompromisedLogin($member->name, $member->clan_id));
            }

            $user = User::findOrCreateForMember($member, $this->email);

            auth()->login(user: $user, remember: true);

            app(ClanForumPermissions::class)->handleAccountRoles(
                $user->member->clan_id,
                $this->roles
            );

            return true;
        }

        return false;
    }
}
