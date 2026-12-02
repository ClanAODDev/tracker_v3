<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Illuminate\Notifications\Notification;

class NotifyAdminSgtRequestComplete extends BaseNotification
{
    use RetryableNotification;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        private readonly string $member,
        private readonly string $rank,
    ) {}

    public function toBot($notifiable)
    {
        return new BotChannelMessage($notifiable)
            ->title('SGT+ Request')
            ->target('admin')
            ->message(sprintf(
                "%s's promotion to `%s` was accepted, but additional permissions may be needed.",
                $this->member,
                $this->rank,
            ))
            ->success()
            ->send();
    }
}
