<?php

namespace App\Http\Controllers\Auth;

use App\AOD\ClanForumPermissions;
use App\Enums\Ability;
use App\Enums\AuthMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\DiscordRegistrationRequest;
use App\Http\Requests\Auth\DivisionApplicationRequest;
use App\Models\Division;
use App\Models\Member;
use App\Models\User;
use App\Services\DiscordRegistrationService;
use App\Services\DiscordTimeoutService;
use App\Services\ForumProcedureService;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class DiscordController extends Controller
{
    public function __construct(
        protected ClanForumPermissions $forumPermissions,
        protected ForumProcedureService $procedureService,
        protected DiscordRegistrationService $registration,
        protected DiscordTimeoutService $timeouts,
    ) {}

    public function redirect()
    {
        return Socialite::driver('discord')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $discordUser = Socialite::driver('discord')->user();
        } catch (ClientException|InvalidStateException) {
            return redirect()->route('login')->withErrors([
                'discord' => 'Discord authentication failed. Please try again.',
            ]);
        }

        $discordId       = $discordUser->getId();
        $discordUsername = $discordUser->getNickname() ?? $discordUser->getName();
        $email           = $discordUser->getEmail();
        $avatarHash      = $discordUser->getRaw()['avatar'] ?? null;

        if ($this->timeouts->isTimedOut($discordId)) {
            return $this->timeouts->refusal($discordId);
        }

        if ($user = User::where('discord_id', $discordId)->first()) {
            return $this->loginExistingUser($user, $avatarHash);
        }

        $member = Member::where('discord_id', $discordId)
            ->orderByRaw('division_id > 0 desc')
            ->latest('id')
            ->first();

        if ($member) {
            return $this->loginExistingMember(
                member: $member,
                discordId: $discordId,
                discordUsername: $discordUsername,
                email: $email,
                avatarHash: $avatarHash
            );
        }

        return $this->createPendingUser(
            discordId: $discordId,
            discordUsername: $discordUsername,
            email: $email,
            avatarHash: $avatarHash
        );
    }

    public function pending(#[CurrentUser] User $user): RedirectResponse|InertiaResponse
    {
        $previewSlug = request('preview');

        if ($previewSlug) {
            return $this->previewPending($user, $previewSlug);
        }

        if (! $user->isPendingRegistration()) {
            return redirect('/');
        }

        $division = $user->date_of_birth && ! $user->divisionApplication
            ? DivisionApplicationRequest::chosenDivision($user)
            : null;

        $errors        = session('errors');
        $hasFormErrors = $errors && $errors->getBag('default')
            ->hasAny(['username', 'date_of_birth', 'password', 'password_confirmation', 'division_id']);
        $needsRegistration = $user->date_of_birth === null || $hasFormErrors;

        return Inertia::render('auth/discord-pending', $this->buildPendingViewData($user, $division, $needsRegistration));
    }

    private function previewPending(User $user, string $divisionSlug): RedirectResponse|InertiaResponse
    {
        if (! $user->can(Ability::PreviewApplicationForm)) {
            return redirect('/');
        }

        $division = Division::where('slug', $divisionSlug)->firstOrFail();

        return Inertia::render('auth/discord-pending', $this->buildPendingViewData(
            $user,
            $division,
            needsRegistration: true,
            preview: true,
        ));
    }

    private function buildPendingViewData(User $user, ?Division $division, bool $needsRegistration, bool $preview = false): array
    {
        $applicationFields  = collect();
        $applicationHandles = collect();

        if ($division && $division->settings()->get('application_required', false)) {
            $applicationHandles = collect($division->handleTypes());

            $applicationFields = $division->applicationFields->map(fn ($field) => [
                'id'         => $field->id,
                'label'      => strip_tags($field->label, '<strong><em><u><a>'),
                'helperText' => $field->helper_text ? strip_tags($field->helper_text, '<strong><em><u><a>') : null,
                'type'       => $field->type,
                'required'   => (bool) $field->required,
                'options'    => collect($field->options ?? [])->pluck('label')->all(),
                'allowOther' => $field->acceptsOther(),
            ]);
        }

        return [
            'discordUsername'   => $user->discord_username ?? $user->name,
            'email'             => $user->email,
            'defaultUsername'   => $user->name,
            'preview'           => $preview,
            'previewDivisionId' => $preview ? $division?->id : null,
            'needsRegistration' => $needsRegistration,
            'divisions'         => Division::recruitable()
                ->get(['id', 'name'])
                ->map(fn ($d) => ['id' => $d->id, 'name' => $d->name, 'logo' => $d->getLogoPath()]),
            'applicationFields'  => $applicationFields->values(),
            'applicationHandles' => $applicationHandles->values(),
        ];
    }

    public function register(DiscordRegistrationRequest $request): RedirectResponse
    {
        $request->persist();

        return redirect()->route('auth.discord.pending');
    }

    public function submitApplication(DivisionApplicationRequest $request): RedirectResponse
    {
        if ($request->division()) {
            $request->persist();
        }

        return redirect()->route('auth.discord.pending');
    }

    protected function loginExistingUser(User $user, ?string $avatarHash): RedirectResponse
    {
        auth()->login(user: $user, remember: true);
        request()->session()->regenerate();
        AuthMethod::Discord->remember();

        if ($avatarHash !== null && $avatarHash !== $user->discord_avatar) {
            $user->update(['discord_avatar' => $avatarHash]);
        }

        if ($user->member) {
            $this->forumPermissions->handleAccountRoles($user->member->clan_id);

            if ($user->discord_id) {
                $this->procedureService->setDiscordInfo(
                    userId: $user->member->clan_id,
                    discordId: $user->discord_id,
                    discordTag: $user->discord_username ?? '',
                );
            }

            DB::transaction(fn () => $this->registration->syncMemberDiscordFields(
                $user->member,
                $user->discord_id,
                $user->discord_username,
                $avatarHash
            ));
        }

        return $user->isPendingRegistration()
            ? redirect()->route('auth.discord.pending')
            : redirect()->intended('/');
    }

    protected function loginExistingMember(
        Member $member,
        string $discordId,
        string $discordUsername,
        ?string $email,
        ?string $avatarHash = null
    ): RedirectResponse {
        $user = DB::transaction(function () use ($member, $email, $discordId, $discordUsername, $avatarHash) {
            $user = User::findOrCreateForMember($member, $email);

            $user->update([
                'discord_id'       => $discordId,
                'discord_username' => $discordUsername,
            ]);

            $this->registration->syncMemberDiscordFields($member, $discordId, $discordUsername, $avatarHash);

            return $user;
        });

        auth()->login(user: $user, remember: true);
        request()->session()->regenerate();
        AuthMethod::Discord->remember();

        $this->forumPermissions->handleAccountRoles($member->clan_id);

        $this->procedureService->setDiscordInfo(
            userId: $member->clan_id,
            discordId: $discordId,
            discordTag: $discordUsername,
        );

        return redirect()->intended('/');
    }

    protected function createPendingUser(
        string $discordId,
        string $discordUsername,
        ?string $email,
        ?string $avatarHash = null
    ): RedirectResponse {
        if (! $email) {
            return redirect()->route('login')->withErrors([
                'discord' => 'Your Discord account was created with a phone number. Please add an email to your Discord account to sign in.',
            ]);
        }

        if (User::where('email', $email)->exists()) {
            return redirect()->route('login')->withErrors([
                'discord' => 'An account with this email already exists. Please sign in with your forum credentials.',
            ]);
        }

        [$user, $hadCollision] = $this->registration->createPendingUser($discordId, $discordUsername, $email, $avatarHash);

        auth()->login(user: $user, remember: true);
        request()->session()->regenerate();
        AuthMethod::Discord->remember();

        if ($avatarHash !== null) {
            session(['discord_avatar_hash' => $avatarHash]);
        }

        $redirect = redirect()->route('auth.discord.pending');

        if ($hadCollision) {
            $redirect = $redirect->withErrors([
                'username' => 'Your chosen AOD username is already in use. Please choose a different one.',
            ]);
        }

        return $redirect;
    }
}
