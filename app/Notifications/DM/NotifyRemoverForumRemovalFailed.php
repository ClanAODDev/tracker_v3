<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyRemoverForumRemovalFailed extends BaseNotification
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
                "**Forum removal needs attention**\r\n%s (%d) was removed from the Tracker, but their forum account could not be updated, so they may still have AOD access on the forums. Please ask a forum administrator to finish the removal.\r\n\r\nReason: %s",
                $this->memberName,
                $this->clanId,
                $this->reason
            ))
            ->send();
    }
}
