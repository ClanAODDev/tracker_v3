<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Models\Division;
use App\Models\Member;
use App\Notifications\BaseNotification;
use App\Traits\DivisionSettableNotification;
use App\Traits\RetryableNotification;
use Exception;
use Illuminate\Notifications\Notification;

class NotifyDivisionPartTimeMemberRemoved extends BaseNotification
{
    use DivisionSettableNotification, RetryableNotification;

    private Division $primaryDivision;

    private string $alertSetting = 'chat_alerts.pt_member_removed';

    /**
     * Create a new notification instance.
     *
     * @param  $partTimeDivision
     */
    public function __construct(private readonly Member $member, private readonly string $removalReason)
    {
        $this->primaryDivision = $this->member->division;
    }

    /**
     * @return array
     *
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        return new BotChannelMessage($notifiable)
            ->title($this->primaryDivision->name . ' Division')
            ->target($notifiable->settings()->get($this->alertSetting))
            ->thumbnail($this->primaryDivision->getLogoPath())
            ->fields([
                [
                    'name'  => 'Part Time Member Removed',
                    'value' => sprintf(
                        ':door: [%s](%s) [%d] was removed from %s and they were a part-time member in your division',
                        $this->member->name,
                        route('member', $this->member->getUrlParams()),
                        $this->member->clan_id,
                        $this->primaryDivision->name,
                    ),
                ],
                [
                    'name'  => 'Reason',
                    'value' => $this->removalReason,
                ],
                $notifiable->handleFieldFor($this->member),
            ])->error()
            ->send();
    }
}
