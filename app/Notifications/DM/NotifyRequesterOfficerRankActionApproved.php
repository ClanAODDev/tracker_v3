<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Models\RankAction;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyRequesterOfficerRankActionApproved extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly RankAction $action,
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
                '*Action required*: An officer rank action you requested [%s to %s] was approved. Please coordinate with the member to award the promotion.',
                $this->action->member->name,
                $this->action->rank->getLabel(),
            ))
            ->send();
    }
}
