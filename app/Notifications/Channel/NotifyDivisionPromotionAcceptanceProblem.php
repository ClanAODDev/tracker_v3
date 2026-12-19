<?php

namespace App\Notifications\Channel;

use App\Models\RankAction;
use App\Notifications\BaseNotification;

abstract class NotifyDivisionPromotionAcceptanceProblem extends BaseNotification
{
    public function __construct(protected readonly RankAction $action) {}

    protected function resolutionSteps(): string
    {
        return sprintf(
            'Open the [rank action](%s) to **Requeue** the acceptance message once the member can receive it. '
            . "If the member isn't available to accept, a division leader can use **Force Accept** to apply the promotion on their behalf.",
            route('filament.mod.resources.rank-actions.edit', $this->action)
        );
    }
}
