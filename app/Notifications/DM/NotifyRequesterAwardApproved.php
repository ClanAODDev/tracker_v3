<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Models\MemberAward;
use App\Notifications\BaseNotification;
use App\Notifications\Channel\NotifyDivisionFailedAwardApprovalNotice;
use App\Traits\RetryableNotification;

class NotifyRequesterAwardApproved extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly MemberAward $memberAward,
    ) {}

    public function failed(): void
    {
        $this->memberAward->member->division?->notify(
            new NotifyDivisionFailedAwardApprovalNotice(
                $this->memberAward->requester,
                $this->memberAward->member->name,
                $this->memberAward->award->name
            )
        );
    }

    public function toBot($notifiable)
    {
        return new BotDMMessage()
            ->to($notifiable->discord_id)
            ->message(sprintf(
                'An award you requested for %s was approved! They have been notified and their profile was updated with the award: %s',
                $this->memberAward->member->name,
                $this->memberAward->award->name,
            ))
            ->send();
    }
}
