<?php

namespace App\Http\Controllers\API\v1;

use App\Http\Requests\API\StoreDiscordTimeout;
use App\Services\DiscordTimeoutService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Routing\Attributes\Controllers\Middleware;

#[Middleware('auth')]
class DiscordTimeoutController extends ApiController
{
    public function store(StoreDiscordTimeout $request, DiscordTimeoutService $timeouts): Response
    {
        $until = $request->input('until');

        $timeouts->record(
            discordId: $request->string('discord_id')->toString(),
            until: $until === null ? null : CarbonImmutable::parse($until),
        );

        return response()->noContent();
    }
}
