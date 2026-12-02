<?php

return [

    /* Default "null": testlar va BROADCAST_CONNECTION berilmagan muhit hech qayerga ulanmaydi. */
    'default' => env('BROADCAST_CONNECTION', 'null') ?? 'null',

    'connections' => [

        /* Laravel Reverb (websocket). REVERB_HOST: Laravel hodisani yuboradigan manzil (Sail da "reverb" konteyneri). */
        'reverb' => [
            'driver' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'secret' => env('REVERB_APP_SECRET'),
            'app_id' => env('REVERB_APP_ID'),
            'options' => [
                'host' => env('REVERB_HOST'),
                'port' => env('REVERB_PORT', 443),
                'scheme' => env('REVERB_SCHEME', 'https'),
                'useTLS' => env('REVERB_SCHEME', 'https') === 'https',
            ],
            'client_options' => [],
        ],

        'log' => [
            'driver' => 'log',
        ],

        'null' => [
            'driver' => 'null',
        ],

    ],

];
