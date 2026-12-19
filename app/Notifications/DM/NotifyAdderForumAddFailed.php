<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyAdderForumAddFailed extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly string $memberName,
        private readonly int $clanId,
        private readonly string $reason,
    ) {}

    public function toBot($notifiable): array
    {
        return new BotDMMessage()
            ->to($notifiable->discord_id)
            ->message(sprintf(
                "**Forum account needs attention**\r\n%s (%d) was recruited in the Tracker, but their forum account could not be added to AOD, so they will not have forum access yet. Please ask a forum administrator to finish adding them.\r\n\r\nReason: %s",
                $this->memberName,
                $this->clanId,
                $this->reason
            ))
            ->send();
    }
}
