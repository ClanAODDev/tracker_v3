<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyRequesterAwardDenied extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly string $award,
        private readonly string $member,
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
                'Unfortunately the award [%s] you requested for %s was denied - . The reason for the denial was: %s',
                $this->award,
                $this->member,
                $this->denialReason
            ))
            ->send();
    }
}
