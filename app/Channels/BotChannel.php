<?php

namespace App\Channels;

use App\Notifications\Channel\NotifyAdminTicketCreated;
use App\Notifications\Contracts\UndeliverableDirectMessage;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Log\Logger;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

class BotChannel
{
    public function __construct(private readonly Client $client, private readonly Logger $logger) {}

    public function send($notifiable, Notification $notification)
    {
        if (method_exists($notification, 'toBot')) {
            $message = (array) $notification->toBot($notifiable);
        } else {
            $message = $notification->toArray($notifiable);
        }

        if (! $message) {
            return;
        }

        $url = sprintf('%s/%s', config('aod.bot_api_base_url'), $message['api_uri']);

        $headers = [
            'Content-Type'  => 'application/json',
            'Authorization' => sprintf('Bearer %s', config('aod.discord_bot_token')),
        ];

        if (auth()->check() && auth()->user()->member?->discord_id) {
            $headers = array_merge($headers, ['X-Requested-By' => auth()->user()->member->discord_id]);
        }

        $request = new Request('POST', $url, $headers, json_encode($message['body']));

        try {
            $response = $this->client->send($request, ['verify' => false]);
        } catch (GuzzleException $e) {
            $context = [
                'url'          => $url,
                'notification' => $notification::class,
                'error'        => $e->getMessage(),
            ];

            if ($e instanceof RequestException && $e->hasResponse()) {
                $context['response_status'] = $e->getResponse()->getStatusCode();
                $context['response_body']   = (string) $e->getResponse()->getBody();
            }

            if ($this->isUnknownMember($message['api_uri'], $context['response_status'] ?? null)) {
                $this->logger->warning('BotChannel: member not found on Discord, skipping', $context);

                if ($notification instanceof UndeliverableDirectMessage) {
                    $notification->undeliverable('They are no longer in the Discord server, or the Discord account linked to the tracker is out of date.');
                }

                return;
            }

            $this->logger->error('BotChannel request failed', $context);

            if ($this->isBotDown($context['response_status'] ?? null, $context['response_body'] ?? null)) {
                $this->alertBotDown($context);
            }

            throw $e;
        }

        if ($notification instanceof NotifyAdminTicketCreated) {
            $response = json_decode($response->getBody());
            $notifiable->update(['external_message_id' => $response->id]);
        }
    }

    /**
     * A 404 on a members/{id} DM means Discord doesn't recognize that
     * member (they've left the guild, or their discord_id is stale) —
     * expected and not worth retrying, unlike a 404 on any other
     * endpoint, which likely signals a real configuration problem.
     */
    private function isUnknownMember(string $apiUri, ?int $responseStatus): bool
    {
        return $responseStatus === 404 && str_starts_with($apiUri, 'members/');
    }

    /**
     * A 503 with this specific body means the bot process is up but its
     * Discord gateway connection isn't - it needs a restart, not a retry.
     */
    private function isBotDown(?int $responseStatus, ?string $responseBody): bool
    {
        return $responseStatus === 503 && str_contains((string) $responseBody, 'Discord client not ready');
    }

    /**
     * Posts straight to Discord's webhook API, bypassing the bot entirely,
     * so IT is alerted even while the bot itself can't relay anything.
     * Throttled since every queued notification will hit this while the
     * bot is down. Throttled to one per hour.
     */
    private function alertBotDown(array $context): void
    {
        $webhook = config('aod.exception_alerts_webhook');

        if (! $webhook || ! Cache::add('bot-down-alert-sent', true, now()->addHour())) {
            return;
        }

        try {
            Http::post($webhook, [
                'content' => sprintf(
                    ":rotating_light: **Discord bot is down** - the bot process is up but its Discord client isn't ready. It likely needs a restart.\nLast failure: `%s` -> %s",
                    $context['notification'],
                    $context['error'],
                ),
            ]);
        } catch (Throwable $alertException) {
            $this->logger->error('Failed to send bot-down alert webhook', ['error' => $alertException->getMessage()]);
        }
    }
}
