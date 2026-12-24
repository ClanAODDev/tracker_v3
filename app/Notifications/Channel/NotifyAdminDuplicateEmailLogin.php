<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyAdminDuplicateEmailLogin extends BaseNotification
{
    use RetryableNotification;

    /**
     * @param  string[]  $usernames
     */
    public function __construct(
        public readonly array $usernames,
        private readonly ?string $ip,
    ) {}

    public function toBot($notifiable): array
    {
        $accounts = implode(', ', array_map(fn ($name) => "`{$name}`", $this->usernames));

        return new BotChannelMessage($notifiable)
            ->title('Forum Login: Duplicate Email')
            ->target('admin')
            ->message(sprintf(
                "A login was rejected because the email matches %d forum accounts: %s\nIP: `%s`\nTime: %s UTC",
                count($this->usernames),
                $accounts,
                $this->ip ?? 'unknown',
                now()->utc()->format('Y-m-d H:i:s'),
            ))
            ->warning()
            ->send();
    }
}
