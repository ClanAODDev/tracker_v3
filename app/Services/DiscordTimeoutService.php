<?php

namespace App\Services;

use App\Models\DiscordTimeout;
use App\Models\Member;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class DiscordTimeoutService
{
    public const MAX_DAYS = 29;

    public const FORUM_MESSAGE = 'Discord authentication is temporarily unavailable. Please log in with your forum account credentials.';

    public const GENERIC_MESSAGE = 'Discord authentication is temporarily unavailable. Please try again later.';

    public function isTimedOut(?string $discordId): bool
    {
        if ($discordId === null || $discordId === '') {
            return false;
        }

        return DiscordTimeout::query()->active()->where('discord_id', $discordId)->exists();
    }

    public function record(string $discordId, ?CarbonInterface $until): void
    {
        if ($until === null || $until->isPast()) {
            DiscordTimeout::query()->where('discord_id', $discordId)->delete();
            $this->mirrorOnMembers($discordId, null);

            return;
        }

        $until = $until->copy()->setTimezone(config('app.timezone'));

        $wasActive = $this->isTimedOut($discordId);

        DiscordTimeout::query()->updateOrCreate(['discord_id' => $discordId], ['until' => $until]);
        $this->mirrorOnMembers($discordId, $until);

        if (! $wasActive) {
            $this->rotateRememberToken($discordId);
        }
    }

    public function messageFor(string $discordId): string
    {
        $hasForumAccount = User::query()->where('discord_id', $discordId)->whereNotNull('member_id')->exists()
            || Member::query()->where('discord_id', $discordId)->exists();

        return $hasForumAccount ? self::FORUM_MESSAGE : self::GENERIC_MESSAGE;
    }

    public function refusal(string $discordId): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['discord' => $this->messageFor($discordId)]);
    }

    private function mirrorOnMembers(string $discordId, ?CarbonInterface $until): void
    {
        Member::query()->where('discord_id', $discordId)->update(['discord_timeout_until' => $until]);
    }

    private function rotateRememberToken(string $discordId): void
    {
        User::query()->where('discord_id', $discordId)->get()->each(
            fn (User $user) => $user->forceFill(['remember_token' => Str::random(60)])->save()
        );
    }
}
