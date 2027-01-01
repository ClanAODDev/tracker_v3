<?php

namespace App\Jobs;

use App\Enums\ApplicationOutcome;
use App\Models\ArchivedDivisionApplication;
use App\Models\DivisionApplication;
use App\Models\Member;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class PurgePendingDiscordRegistrations implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public int $daysOld = 30
    ) {}

    public function handle(): void
    {
        $cutoff = now()->subDays($this->daysOld);

        $recruitedMemberIds = Member::where('division_id', '!=', 0)
            ->whereNotNull('discord_id')
            ->whereHas('memberRequest', fn ($q) => $q->whereNotNull('approved_at'))
            ->pluck('id', 'discord_id');

        $matchedUsers = User::pendingDiscord()
            ->whereIn('discord_id', $recruitedMemberIds->keys())
            ->get();

        $applicationCount = 0;

        DivisionApplication::whereIn('user_id', $matchedUsers->pluck('id'))->with('user')->get()
            ->each(function (DivisionApplication $application) use ($recruitedMemberIds, &$applicationCount) {
                $application->close(ApplicationOutcome::Recruited, $recruitedMemberIds->get($application->user->discord_id));
                $applicationCount++;
            });

        $matchedUsers->each->delete();

        $staleUsers = User::pendingDiscord()->where('created_at', '<', $cutoff)->get();

        DivisionApplication::where('created_at', '<', $cutoff)
            ->orWhereIn('user_id', $staleUsers->pluck('id'))
            ->get()
            ->each(function (DivisionApplication $application) use (&$applicationCount) {
                $application->close(ApplicationOutcome::Expired);
                $applicationCount++;
            });

        $staleUsers->each->delete();

        $prunedArchives = $this->pruneArchive();

        Log::info('Purged old pending Discord registrations', [
            'stale_users'   => $staleUsers->count(),
            'applications'  => $applicationCount,
            'matched_users' => $matchedUsers->count(),
            'days_old'      => $this->daysOld,
            'pruned'        => $prunedArchives,
        ]);
    }

    private function pruneArchive(): int
    {
        $months = (int) config('aod.application_archive_months');

        if ($months < 1) {
            return 0;
        }

        return ArchivedDivisionApplication::where('closed_at', '<', now()->subMonthsNoOverflow($months))->delete();
    }
}
