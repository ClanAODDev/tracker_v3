<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyMemberAwardReceived extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly string $award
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
                'Congratulations - you received an award! %s. This award has been added to [your profile](%s)',
                $this->award,
                route('member', $notifiable->getUrlParams())
            ))
            ->send();
    }
}
