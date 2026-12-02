<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Models\Division;
use App\Models\Member;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\BaseNotification;
use App\Traits\DivisionSettableNotification;
use App\Traits\RetryableNotification;
use Exception;
use Illuminate\Notifications\Notification;

class NotifyDivisionMemberRemoved extends BaseNotification
{
    use DivisionSettableNotification, RetryableNotification;

    private string $alertSetting = 'chat_alerts.member_removed';

    /**
     * Create a new notification instance.
     */
    public function __construct(
        private readonly Member $member,
        private readonly ?User $remover,
        private readonly ?string $removalReason,
        private readonly ?Unit $unit = null
    ) {}

    /**
     * @param  mixed  $notifiable
     * @return array
     *
     * @throws Exception
     */
    public function toBot(Division $notifiable)
    {
        $removerName = $this->remover?->name ?? 'Forum sync';

        $reason = $this->removalReason
            ? ['name' => 'Reason', 'value' => $this->removalReason]
            : null;

        return new BotChannelMessage($notifiable)
            ->title($notifiable->name . ' Division')
            ->target($notifiable->settings()->get($this->alertSetting))
            ->thumbnail($notifiable->getLogoPath())->fields(array_values(array_filter([
                [
                    'name'  => 'Member Removed',
                    'value' => sprintf(
                        ':door: [%s](%s) [%d] was removed from %s by %s.',
                        $this->member->name,
                        route('member', $this->member->getUrlParams()),
                        $this->member->clan_id,
                        $notifiable->name,
                        $removerName,
                    ),
                ],
                $reason,
                [
                    'name'  => 'Unit',
                    'value' => $this->unit?->trailLabel() ?? 'Unassigned',
                ],
                $notifiable->handleFieldFor($this->member),
            ], fn ($field) => $field !== null)))->error()
            ->send();
    }
}
