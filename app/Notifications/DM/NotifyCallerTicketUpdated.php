<?php

namespace App\Notifications\DM;

use App\Channels\Messages\BotDMMessage;
use App\Models\Ticket;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyCallerTicketUpdated extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private Ticket $ticket,
        private string $update
    ) {}

    public function toBot($notifiable)
    {
        if (! $this->ticket->caller?->settings()?->get('ticket_notifications')) {
            return [];
        }

        $ticketUrl = route('help.tickets.show', $this->ticket);

        return new BotDMMessage()
            ->to($this->ticket->caller?->member?->discord_id)
            ->message("Your ticket ({$ticketUrl}) has been updated: {$this->update}")
            ->send();
    }
}
