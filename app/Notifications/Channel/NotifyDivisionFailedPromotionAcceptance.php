<?php

namespace App\Notifications\Channel;

use App\Models\RankAction;
use App\Traits\RetryableNotification;
use Exception;

class NotifyDivisionFailedPromotionAcceptance extends NotifyDivisionPromotionAcceptanceProblem
{
    use RetryableNotification;

    public function __construct(RankAction $action, private readonly string $reason)
    {
        parent::__construct($action);
    }

    /**
     * @throws Exception
     */
    public function toBot($notifiable): array
    {
        $member = $this->action->member;

        return $this->divisionMessage($notifiable)
            ->target('officers')
            ->fields([
                [
                    'name' => sprintf(
                        '%s was approved for promotion to %s, but the acceptance message could not be sent.',
                        $member->name,
                        $this->action->rank->getLabel()
                    ),
                    'value' => sprintf(
                        "%s\n\nDiscord: %s (%s)\n\n%s",
                        $this->reason,
                        $member->discord ?: 'not linked',
                        $member->discord_id ?: 'none',
                        $this->resolutionSteps()
                    ),
                ],
            ])
            ->error()
            ->send();
    }
}
