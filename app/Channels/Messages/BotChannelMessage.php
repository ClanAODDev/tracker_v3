<?php

namespace App\Channels\Messages;

use Exception;

class BotChannelMessage
{
    /**
     * Message color codes - only relevant to embeds
     */
    private const int SUCCESS = 3066993;

    private const int ERROR = 15158332;

    private const int INFO = 10181046;

    private const int WARNING = 16776960;

    private const int MAX_TITLE = 256;

    private const int MAX_DESCRIPTION = 4096;

    private const int MAX_FIELD_NAME = 256;

    private const int MAX_FIELD_VALUE = 1024;

    private array $fields = [];

    private mixed $message;

    private int $color;

    private mixed $title;

    private $target;

    private $thumbnail = [];

    /**
     * Target resolved on the notifiable
     */
    private array $allowableTargets = [
        'officers',  // division-specific
        'members',   // division-specific
        'help',      // #admin
        'admin',     // #aod-msgt-up
        'it_team',   // #it-team
    ];

    public function __construct(private $notifiable) {}

    public function title($title)
    {
        $this->title = $title;

        return $this;
    }

    public function thumbnail($thumbnail): static
    {
        $this->thumbnail = ['url' => $thumbnail];

        return $this;
    }

    /**
     * Use info-coded color.
     *
     * @return $this
     */
    public function info(): static
    {
        $this->color = self::INFO;

        return $this;
    }

    public function warning(): static
    {
        $this->color = self::WARNING;

        return $this;
    }

    /**
     * Use success-code color.
     */
    public function success(): static
    {
        $this->color = self::SUCCESS;

        return $this;
    }

    /**
     * Use danger-code color.
     */
    public function error(): static
    {
        $this->color = self::ERROR;

        return $this;
    }

    /**
     * @return $this
     *
     * @throws Exception
     */
    public function fields($fields)
    {
        foreach ($fields as $field) {
            if (! array_key_exists('name', $field) || (! array_key_exists('value', $field))) {
                throw new Exception('Fields must include a name and value pair');
            }
        }

        $this->fields = $fields;

        return $this;
    }

    /**
     * @return $this
     */
    public function message($message): static
    {
        $this->message = $message;

        return $this;
    }

    /**
     * @return $this
     */
    public function target($target): static
    {
        if (! in_array($target, $this->allowableTargets)) {
            $targets = implode(', ', $this->allowableTargets);
            throw new Exception(sprintf(
                "Invalid channel target [%s]. Must be one of {$targets}",
                $target
            ));
        }

        $this->target = $target;

        return $this;
    }

    /**
     * @throws Exception
     */
    public function send(): array
    {
        if (! isset($this->title)) {
            throw new Exception('A title must be defined');
        }

        if (! isset($this->message) && ! isset($this->fields)) {
            throw new Exception('A message or fields must be defined');
        }

        $routeTarget = $this->notifiable->routeNotificationFor($this->target);

        if (! isset($this->target)) {
            throw new Exception('A channel target must be defined');
        }

        if (empty($routeTarget)) {
            \Log::debug('Notification skipped - no channel configured', [
                'target'     => $this->target,
                'notifiable' => get_class($this->notifiable) . ':' . $this->notifiable->getKey(),
            ]);

            return [];
        }

        $message = [
            'api_uri' => sprintf('channels/%s', $routeTarget ?? $this->target),
            'body'    => [
                'embeds' => [[
                    'color'       => $this->color ?? 0,
                    'description' => self::limit((string) ($this->message ?? ''), self::MAX_DESCRIPTION),
                    'author'      => [
                        'name'     => self::limit((string) $this->title, self::MAX_TITLE),
                        'icon_url' => asset('images/logo-tron.png'),
                        'url'      => $this->url ?? config('app.url'),
                    ],
                    'fields' => array_map(fn (array $field) => [
                        ...$field,
                        'name'  => self::limit((string) $field['name'], self::MAX_FIELD_NAME),
                        'value' => self::limit((string) $field['value'], self::MAX_FIELD_VALUE),
                    ], $this->fields ?? []),
                ]],
            ],
        ];

        if ($this->thumbnail) {
            $message['body']['embeds'][0]['thumbnail'] = $this->thumbnail;
        }

        /**
         * https://discordjs.guide/popular-topics/embeds.html#using-an-embed-object
         *
         * Example of an error discord message
         *
         **** (new BotChannelMessage($notifiable))->title('Something bad happened')
         **** ->message('Your approval could not be processed')
         **** ->url('relevant/error/page/here')
         **** ->error()
         */
        return $message;
    }

    private static function limit(string $text, int $max): string
    {
        return mb_strlen($text) > $max ? mb_substr($text, 0, $max - 1) . '…' : $text;
    }
}
