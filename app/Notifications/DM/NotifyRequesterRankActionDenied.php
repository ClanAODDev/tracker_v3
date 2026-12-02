<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Models\RankAction;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyRequesterRankActionDenied extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly RankAction $action,
        private readonly string $denialReason,
    ) {}

    /**
     * @return array
     *
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        return new BotDMMessage()
            ->to($notifiable->discord_id)
            ->message(sprintf(
                'A rank action you requested [%s to %s] was denied. The reason for the denial was: %s',
                $this->action->member->name,
                $this->action->rank->getLabel(),
                $this->denialReason
            ))
            ->send();
    }
}
