<?php

namespace App\Notifications\Channel;

use App\Channels\Messages\BotDMMessage;
use App\Models\Ticket;
use App\Notifications\BaseNotification;
use App\Traits\RetryableNotification;

class NotifyAdminTicketUpdated extends BaseNotification
{
    use RetryableNotification;

    public function __construct(
        private Ticket $ticket,
        private string $update
    ) {}

    public function toBot($notifiable)
    {
        if (! $this->ticket->owner?->settings()?->get('ticket_notifications')) {
            return [];
        }

        $ticketUrl = route('help.tickets.show', $this->ticket);

        return new BotDMMessage()
            ->to($this->ticket->owner?->member?->discord)
            ->message("Ticket #{$this->ticket->id} has a new comment: {$this->update}\n{$ticketUrl}")
            ->send();
    }
}
