<?php

namespace App\Notifications\Channel;

use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;
use Exception;

class NotifyDivisionMemberNameChanged extends BaseNotification
{
    use RetryableNotification;

    public function __construct(private readonly array $names) {}

    /**
     * @param  mixed  $notifiable
     * @return array
     *
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        return $this->divisionMessage($notifiable)
            ->target('officers')
            ->message(addslashes(sprintf(
                ":tools: **MEMBER STATUS - NAME CHANGE**\n`%s` is now known as `%s`. Please inform the member of this change.",
                $this->names['oldName'],
                $this->names['newName']
            )))
            ->success()
            ->send();
    }
}
