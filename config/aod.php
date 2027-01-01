<?php

use App\Enums\Rank;

return [
    'logo' => env('LOGO', 'images/logo-tron.png'),

    'discord_webhook'            => env('DISCORD_WEBHOOK'),
    'exception_alerts_webhook'   => env('EXCEPTION_ALERTS_WEBHOOK'),
    'token'                      => env('AOD_TOKEN'),
    'application_archive_months' => env('APPLICATION_ARCHIVE_MONTHS'),
    'discord_bot_token'          => env('AOD_BOT_TOKEN'),
    'bot_api_base_url'           => env('BOT_API_BASE_URL'),
    'bot_api_verify_tls'         => env('BOT_API_VERIFY_TLS', false),
    'bot_cmd_tokens'             => env('BOT_COMMAND_TOKENS'),
    'maximum_days_inactive'      => env('MAX_DAYS_INACTIVE', 90),

    'external_request' => [
        'timeout'         => 10,
        'connect_timeout' => 5,
        'retry_times'     => 2,
        'retry_delay_ms'  => 200,
    ],

    'request_grace_period'    => env('REQUEST_GRACE_PERIOD', 2),
    'stream_calendar'         => env('STREAM_CALENDAR_ID'),
    'admin-ticketing-channel' => env('ADMIN_TICKETING_CHANNEL', 'aod-admins'),
    'msgt-channel'            => env('MSGT_CHANNEL', 'aod-msgt-up'),
    'it-team-channel'         => env('IT_TEAM_CHANNEL'),

    'member_search' => [
        'min_chars' => 2,
    ],

    'rank' => [
        'promotion_acceptance_mins' => 1440,
        'rank_action_min_days'      => 7,
        'update_forums'             => true,
        'max_squad_leader'          => Rank::SPECIALIST,
        'max_platoon_leader'        => Rank::CORPORAL,
        'max_division_leader'       => Rank::STAFF_SERGEANT,
    ],

    'transfer' => [
        'cooldown_days' => env('TRANSFER_COOLDOWN_DAYS', 7),
    ],

    'awards' => [
        'cache_minutes' => env('AWARDS_CACHE_MINUTES', 1440),
        'rarity'        => [
            'unclaimed' => [
                'min'   => 0,
                'max'   => 0,
                'label' => 'Unclaimed',
                'color' => [74, 74, 74],
            ],
            'mythic' => [
                'min'   => 1,
                'max'   => 5,
                'label' => 'Mythic',
                'color' => [255, 107, 107],
            ],
            'legendary' => [
                'min'   => 6,
                'max'   => 15,
                'label' => 'Legendary',
                'color' => [255, 159, 67],
            ],
            'epic' => [
                'min'   => 16,
                'max'   => 35,
                'label' => 'Epic',
                'color' => [165, 94, 234],
            ],
            'rare' => [
                'min'   => 36,
                'max'   => 60,
                'label' => 'Rare',
                'color' => [69, 170, 242],
            ],
            'common' => [
                'min'   => 61,
                'max'   => null,
                'label' => 'Common',
                'color' => [119, 140, 163],
            ],
        ],
    ],
];
