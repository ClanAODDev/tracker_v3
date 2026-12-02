<?php

namespace App\Notifications\DM;

class NotifyMemberPromotionPendingAcceptance extends PromotionPendingAcceptance
{
    protected function greeting(): string
    {
        return '**Congratulations!** You have received a promotion!';
    }
}
