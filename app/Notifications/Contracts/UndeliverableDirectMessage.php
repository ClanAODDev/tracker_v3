<?php

namespace App\Notifications\Contracts;

interface UndeliverableDirectMessage
{
    public function undeliverable(string $reason): void;
}
