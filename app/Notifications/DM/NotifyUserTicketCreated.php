<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyUserTicketCreated extends BaseNotification
{
    use RetryableNotification;

    public function toBot($ticket)
    {
        $ticketUrl = route('help.tickets.show', $ticket);

        return new BotDMMessage()
            ->to($ticket->caller?->member?->discord_id)
            ->message("Your ticket ({$ticketUrl}) has been created. Any future updates to your ticket will be sent here.")
            ->send();
    }
}
