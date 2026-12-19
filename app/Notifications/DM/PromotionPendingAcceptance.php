<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Models\RankAction;
use App\Notifications\BaseNotification;
use App\Notifications\Channel\NotifyDivisionFailedPromotionAcceptance;
use App\Notifications\Contracts\UndeliverableDirectMessage;
use App\Traits\RetryableNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

abstract class PromotionPendingAcceptance extends BaseNotification implements UndeliverableDirectMessage
{
    use RetryableNotification;

    public function __construct(protected readonly RankAction $action) {}

    abstract protected function greeting(): string;

    public function failed(?Throwable $exception = null): void
    {
        Log::error('Promotion acceptance message failed', [
            'rank_action_id' => $this->action->id,
            'error'          => $exception?->getMessage(),
        ]);

        $this->undeliverable('Their Discord privacy settings may block direct messages, or the bot may have been unavailable.');
    }

    public function undeliverable(string $reason): void
    {
        $this->action->clearAcceptanceSent();

        $this->action->member->division?->notify(
            new NotifyDivisionFailedPromotionAcceptance($this->action, $reason)
        );
    }

    public function toBot($notifiable): array
    {
        if (! $notifiable->discord_id) {
            $this->undeliverable('They have no Discord account linked to the tracker.');

            return [];
        }

        $this->action->markAcceptanceSent();

        $route = URL::temporarySignedRoute('promotion.confirm', now()->addMinutes(
            config('aod.rank.promotion_acceptance_mins')
        ), [
            $notifiable,
            $this->action,
        ]);

        return new BotDMMessage()
            ->to($notifiable->discord_id)
            ->message(sprintf(
                "{$this->greeting()} Visit the following URL to accept or decline this promotion!\r\n\r\n[View Promotion](%s)",
                $route
            ))->send();
    }
}
