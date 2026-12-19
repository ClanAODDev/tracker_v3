<?php

namespace App\Notifications\Channel;

use App\Traits\RetryableNotification;
use Exception;

class NotifyDivisionPromotionAcceptanceExpired extends NotifyDivisionPromotionAcceptanceProblem
{
    use RetryableNotification;

    /**
     * @throws Exception
     */
    public function toBot($notifiable): array
    {
        return $this->divisionMessage($notifiable)
            ->target('officers')
            ->message(sprintf(
                ":hourglass: **Promotion Not Accepted**\n\n**%s** was sent a promotion to `%s` on %s, but the acceptance link expired without a response.\n\n%s",
                $this->action->member->name,
                $this->action->rank->getLabel(),
                $this->action->acceptance_sent_at->format('M j'),
                $this->resolutionSteps()
            ))
            ->warning()
            ->send();
    }
}
