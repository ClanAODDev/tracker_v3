<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Traits\DivisionSettableNotification;
use App\Traits\RetryableNotification;
use Exception;
use Illuminate\Support\Collection;

class NotifyDivisionLoaExpiring extends BaseNotification
{
    use DivisionSettableNotification, RetryableNotification;

    private string $alertSetting = 'chat_alerts.loa_expiring';

    /**
     * @param  Collection<int, array{name: string, reason: string, end_date: string}>  $leaves
     */
    public function __construct(private readonly Collection $leaves) {}

    /**
     * @throws Exception
     */
    public function toBot($notifiable): array
    {
        $list = $this->leaves
            ->map(fn (array $l) => "• **{$l['name']}** — {$l['reason']}, returns {$l['end_date']}")
            ->join("\n");

        return new BotChannelMessage($notifiable)
            ->title($notifiable->name . ' Division')
            ->target($notifiable->settings()->get($this->alertSetting))
            ->thumbnail($notifiable->getLogoPath())
            ->message(
                ":calendar: **Leave of Absence Ending Soon**\n\n"
                . "The following member(s) are scheduled to return from leave in 3 days:\n\n"
                . $list
            )
            ->warning()
            ->send();
    }
}
