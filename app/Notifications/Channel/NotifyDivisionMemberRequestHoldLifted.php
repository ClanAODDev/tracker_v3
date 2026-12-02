<?php

namespace App\Notifications\Channel;

use App\Models\Member;
use App\Models\MemberRequest;
use App\Notifications\BaseNotification;
use App\Notifications\Exception;
use Illuminate\Notifications\Notification;

class NotifyDivisionMemberRequestHoldLifted extends BaseNotification
{
    /**
     * Create a new notification instance.
     */
    public function __construct(private readonly MemberRequest $request, private readonly Member $member) {}

    /**
     * @param  mixed  $notifiable
     * @return mixed
     *
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        return $this->divisionMessage($notifiable)
            ->target('officers')
            ->message(addslashes("**MEMBER STATUS REQUEST ON HOLD** - :hourglass: The hold placed on `{$this->member->name}` has been lifted. Your request will be processed soon."))
            ->success()
            ->send();
    }
}
