<?php

namespace App\Notifications\Channel;

use App\Notifications\BaseNotification;
use App\Traits\DivisionSettableNotification;
use App\Traits\RetryableNotification;
use Exception;
use Illuminate\Support\Collection;

class NotifyDivisionLoaExpired extends BaseNotification
{
    use DivisionSettableNotification, RetryableNotification;

    private string $alertSetting = 'chat_alerts.loa_expired';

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
            ->map(fn (array $l) => "• **{$l['name']}** — {$l['reason']}, expired {$l['end_date']}")
            ->join("\n");

        return $this->divisionMessage($notifiable)
            ->target($notifiable->settings()->get($this->alertSetting))
            ->message(
                ":calendar: **Leave of Absence Expired**\n\n"
                . "The following member(s)' leave of absence has expired. Confirm they've returned or follow up:\n\n"
                . $list
            )
            ->warning()
            ->send();
    }
}
