<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotChannelMessage;
use App\Notifications\BaseNotification;
use App\Notifications\Exception;
use App\Traits\RetryableNotification;

class NotifyAdminTicketCreated extends BaseNotification
{
    use RetryableNotification;

    /**
     * @throws Exception
     */
    public function toBot($notifiable)
    {
        $fields = [
            [
                'name' => "Ticket: {$notifiable->type->name} - " . ($notifiable->caller
                        ? $notifiable->caller->name
                        : 'UNK'
                ),
                'value' => sprintf('[Open Ticket](%s)', route('help.tickets.show', $notifiable)),
            ],
        ];

        if ($notifiable->type->include_content_in_notification) {
            $fields[] = [
                'name'  => 'Description',
                'value' => str($notifiable->description)->limit(1024),
            ];
        }

        return new BotChannelMessage($notifiable)
            ->title('ClanAOD Tracker')
            ->target('help')
            ->fields($fields)
            ->info()
            ->send();
    }
}
