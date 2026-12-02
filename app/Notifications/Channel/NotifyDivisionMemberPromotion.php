<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Traits\DivisionSettableNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyDivisionMemberPromotion extends BaseNotification
{
    use DivisionSettableNotification, RetryableNotification;

    private string $alertSetting = 'chat_alerts.member_promoted';

    public function __construct(
        private readonly string $member,
        private readonly string $rank,
        private readonly bool $fromSync = false
    ) {}

    /**
     * @param  mixed  $notifiable
     * @return array
     *
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        return new BotChannelMessage($notifiable)
            ->title($notifiable->name . ' Division')
            ->target($notifiable->chatAlert('member_promoted'))
            ->thumbnail($notifiable->getLogoPath())
            ->message(addslashes(
                $this->fromSync
                    ? ":tools: **PROMOTION**\n{$this->member} rank is now `{$this->rank}` [Forum Sync Change]"
                    : ":tools: **PROMOTION**\n{$this->member} has accepted a promotion to  `{$this->rank}`"
            ))
            ->success()
            ->send();
    }
}
