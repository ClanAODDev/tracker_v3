<?php

namespace App\Jobs;

use App\Models\DivisionApplication;
use App\Models\User;
use App\Services\AODBotService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kirschbaum\Commentions\Comment;

class PurgeDepartedPendingRegistrations implements ShouldQueue
{
    use Queueable;

    private const int GRACE_HOURS = 24;

    private const int MIN_CHECKED_FOR_SAFETY_STOP = 4;

    public function handle(AODBotService $bot): void
    {
        $candidates = User::pendingDiscord()
            ->where('created_at', '<', now()->subHours(self::GRACE_HOURS))
            ->get(['id', 'discord_id', 'discord_username']);

        $departed  = collect();
        $unchecked = 0;

        foreach ($candidates as $user) {
            match ($bot->isInServer($user->discord_id)) {
                false   => $departed->push($user),
                null    => $unchecked++,
                default => null,
            };
        }

        $checked = $candidates->count() - $unchecked;

        if ($checked >= self::MIN_CHECKED_FOR_SAFETY_STOP && $departed->count() > $checked / 2) {
            Log::warning('Skipped purging departed pending registrations: most checked users were reported as not in the server', [
                'checked'  => $checked,
                'departed' => $departed->count(),
            ]);

            return;
        }

        if ($departed->isNotEmpty()) {
            DB::transaction(function () use ($departed) {
                $applicationIds = DivisionApplication::whereIn('user_id', $departed->pluck('id'))->pluck('id');

                Comment::where('commentable_type', (new DivisionApplication)->getMorphClass())
                    ->whereIn('commentable_id', $applicationIds)
                    ->delete();

                DivisionApplication::whereIn('id', $applicationIds)->delete();

                User::pendingDiscord()->whereIn('id', $departed->pluck('id'))->delete();
            });
        }

        Log::info('Purged pending registrations for users who left the Discord server', [
            'checked'   => $checked,
            'unchecked' => $unchecked,
            'removed'   => $departed->pluck('discord_username')->values()->all(),
        ]);
    }
}
