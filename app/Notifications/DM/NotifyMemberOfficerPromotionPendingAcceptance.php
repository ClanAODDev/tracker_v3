<?php

namespace App\Notifications\DM;

class NotifyMemberOfficerPromotionPendingAcceptance extends PromotionPendingAcceptance
{
    protected function greeting(): string
    {
        return '**Congratulations on your promotion!**!';
    }
}
