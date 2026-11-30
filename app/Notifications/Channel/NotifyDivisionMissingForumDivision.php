<?php

namespace App\Notifications\Channel;

use App\Channels\BotChannel;
use App\Channels\Messages\BotChannelMessage;
use App\Traits\RetryableNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class NotifyDivisionMissingForumDivision extends Notification implements ShouldQueue
{
    use Queueable, RetryableNotification;

    /**
     * @param  list<array{name: string, url: string}>  $members
     */
    public function __construct(private readonly array $members) {}

    public function via($notifiable): array
    {
        return [BotChannel::class];
    }

    public function toBot($notifiable): array
    {
        $names = implode("\n", array_map(fn (array $member) => "- [{$member['name']}]({$member['url']})", $this->members));

        return new BotChannelMessage($notifiable)
            ->title($notifiable->name . ' Division')
            ->target('officers')
            ->thumbnail($notifiable->getLogoPath())
            ->fields([
                [
                    'name'  => 'Members missing a forum division',
                    'value' => "The forum lists these members in no division, so their voice activity has stopped updating in the Tracker and they may show as inactive. Please ask a forum administrator to set their division.\n{$names}",
                ],
            ])
            ->warning()
            ->send();
    }
}
