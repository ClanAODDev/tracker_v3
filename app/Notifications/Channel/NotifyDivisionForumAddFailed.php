<?php

namespace App\Notifications\Channel;

use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyDivisionForumAddFailed extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private readonly string $memberName,
        private readonly int $clanId,
        private readonly ?string $adderName,
        private readonly string $reason,
    ) {}

    public function toBot($notifiable): array
    {
        return $this->divisionMessage($notifiable)
            ->target('officers')
            ->fields([
                [
                    'name'  => 'Forum account needs attention',
                    'value' => sprintf(
                        '%s [%d] was recruited in the Tracker%s, but their forum account could not be added to AOD, so they will not have forum access yet. Please ask a forum administrator to finish adding them.',
                        $this->memberName,
                        $this->clanId,
                        $this->adderName ? " by {$this->adderName}" : '',
                    ),
                ],
                [
                    'name'  => 'Reason',
                    'value' => $this->reason,
                ],
            ])
            ->error()
            ->send();
    }
}
