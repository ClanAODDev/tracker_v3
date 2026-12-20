<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyAdminCompromisedLogin extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly string $memberName,
        private readonly int $clanId,
    ) {}

    public function toBot($notifiable): array
    {
        return new BotChannelMessage($notifiable)
            ->title('Compromised Account Login')
            ->target('admin')
            ->message("**{$this->memberName}** ({$this->clanId}) signed in with forum credentials while tagged Compromised.")
            ->warning()
            ->send();
    }
}
