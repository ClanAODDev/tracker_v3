<?php

use App\Console\Commands\ClanSnapshot;
use App\Console\Commands\DivisionCensus;
use App\Console\Commands\LeaderboardSnapshot;
use App\Console\Commands\MemberSync;
use App\Console\Commands\NotifyExpiredPromotionAcceptances;
use App\Console\Commands\NotifyExpiringLeaves;
use App\Jobs\CleanupTenureAwards;
use App\Jobs\CleanupUnassignedLeaders;
use App\Jobs\PartTimeMemberCleanup;
use App\Jobs\PurgeDepartedPendingRegistrations;
use App\Jobs\PurgePendingDiscordRegistrations;
use App\Jobs\ResetOrphanedUnitAssignments;
use App\Jobs\SyncDivisionDns;
use App\Jobs\SyncRolesFromForum;
use Illuminate\Support\Facades\Schedule;

Schedule::command(MemberSync::class)->hourly()
    ->description('Sync member data from AOD forums')
    ->when(fn () => scheduledTaskEnabled('tracker:member-sync'));

Schedule::command(DivisionCensus::class)->weekly()
    ->description('Record weekly division population snapshot')
    ->when(fn () => scheduledTaskEnabled('tracker:census'));

Schedule::command(ClanSnapshot::class)->weekly()
    ->description('Capture clan-wide aggregate stats for trend tracking')
    ->when(fn () => scheduledTaskEnabled('tracker:clan-snapshot'));

Schedule::command(LeaderboardSnapshot::class)->weekly()
    ->description('Capture division leaderboard rankings for trend tracking')
    ->when(fn () => scheduledTaskEnabled('tracker:leaderboard-snapshot'));

Schedule::command(NotifyExpiringLeaves::class)->dailyAt('15:00')
    ->description('Notify division channels of leaves of absence expiring soon or just expired')
    ->when(fn () => scheduledTaskEnabled('tracker:notify-expiring-loas'));

Schedule::command(NotifyExpiredPromotionAcceptances::class)->hourly()
    ->description('Notify division officers of promotions whose acceptance link expired unanswered')
    ->when(fn () => scheduledTaskEnabled('tracker:notify-expired-promotions'));

Schedule::job(new ResetOrphanedUnitAssignments)->weekly()
    ->monitorName('reset-orphaned-unit-assignments')
    ->description('Clear platoon/squad assignments for members with no matching unit')
    ->when(fn () => scheduledTaskEnabled('reset-orphaned-unit-assignments'));

Schedule::job(new CleanupUnassignedLeaders)->weekly()
    ->monitorName('cleanup-unassigned-leaders')
    ->description('Remove leader positions from members no longer assigned to a unit')
    ->when(fn () => scheduledTaskEnabled('cleanup-unassigned-leaders'));

Schedule::job(new CleanupTenureAwards)->dailyAt('17:00')
    ->timezone('America/New_York')
    ->monitorName('cleanup-tenure-awards')
    ->description('Grant tenure awards that members have reached but not received')
    ->when(fn () => scheduledTaskEnabled('cleanup-tenure-awards'));

Schedule::job(new PartTimeMemberCleanup)->weekly()
    ->monitorName('part-time-member-cleanup')
    ->description('Remove stale part-time division assignments')
    ->when(fn () => scheduledTaskEnabled('part-time-member-cleanup'));

Schedule::job(new PurgePendingDiscordRegistrations)->daily()
    ->monitorName('purge-pending-discord-registrations')
    ->description('Delete pending Discord registrations older than 60 days')
    ->when(fn () => scheduledTaskEnabled('purge-pending-discord-registrations'));

Schedule::job(new SyncRolesFromForum)->dailyAt('05:00')
    ->monitorName('sync-roles-from-forum')
    ->description('Re-check officer, senior leader and admin roles against forum groups')
    ->when(fn () => scheduledTaskEnabled('sync-roles-from-forum'));

Schedule::job(new PurgeDepartedPendingRegistrations)->dailyAt('06:00')
    ->monitorName('purge-departed-pending-registrations')
    ->description('Delete pending Discord registrations for users who have left the Discord server')
    ->when(fn () => scheduledTaskEnabled('purge-departed-pending-registrations'));

Schedule::job(new SyncDivisionDns)->daily()
    ->monitorName('sync-division-dns')
    ->description('Sync active division CNAMEs with Cloudflare DNS')
    ->when(fn () => scheduledTaskEnabled('sync-division-dns'));
