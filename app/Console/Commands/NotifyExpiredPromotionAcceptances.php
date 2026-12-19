<?php

namespace App\Console\Commands;

use App\Models\RankAction;
use App\Notifications\Channel\NotifyDivisionPromotionAcceptanceExpired;
use Exception;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;

#[Signature('tracker:notify-expired-promotions
                            {--dry-run : List affected rank actions without sending notifications}')]
#[Description('Notify division officers of promotions whose acceptance link expired without a response')]
class NotifyExpiredPromotionAcceptances extends BaseCommand
{
    protected array $stats = [
        'notified' => 0,
        'skipped'  => 0,
        'errors'   => 0,
    ];

    public function handle(): int
    {
        $dryRun      = (bool) $this->option('dry-run');
        $this->stats = ['notified' => 0, 'skipped' => 0, 'errors' => 0];

        RankAction::acceptanceExpired()
            ->with('member.division')
            ->get()
            ->each(fn (RankAction $action) => $this->process($action, $dryRun));

        $prefix = $dryRun ? '[Dry Run] ' : '';
        $this->info("{$prefix}Expired promotion check complete.");
        $this->line("  Notified: {$this->stats['notified']}");
        $this->line("  Skipped: {$this->stats['skipped']}");

        if ($this->stats['errors'] > 0) {
            $this->warn("  Errors: {$this->stats['errors']}");
        }

        return self::SUCCESS;
    }

    private function process(RankAction $action, bool $dryRun): void
    {
        $division = $action->member?->division;

        if (! $division || ! $action->rank->isPromotion($action->member->rank)) {
            $this->stats['skipped']++;

            return;
        }

        if ($dryRun) {
            $this->line("  {$division->name}: {$action->member->name} to {$action->rank->getLabel()}");
            $this->stats['notified']++;

            return;
        }

        try {
            $division->notify(new NotifyDivisionPromotionAcceptanceExpired($action));
            $action->markAcceptanceExpiryNotified();
            $this->stats['notified']++;
        } catch (Exception $exception) {
            $this->stats['errors']++;
            $this->logError("Failed to notify officers for rank action {$action->id}", $exception);
        }
    }
}
