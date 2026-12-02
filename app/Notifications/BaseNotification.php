<?php

namespace App\Notifications;

use App\Channels\BotChannel;
use App\Channels\Messages\BotChannelMessage;
use App\Models\Division;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class BaseNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via($notifiable): array
    {
        return [BotChannel::class];
    }

    protected function divisionMessage(Division $division): BotChannelMessage
    {
        return new BotChannelMessage($division)
            ->title($division->name . ' Division')
            ->thumbnail($division->getLogoPath());
    }
}
