<?php

return [

    /* null bo'lsa BROADCAST_CONNECTION=reverb bo'yicha avtomatik; LIVE_ENABLED=false bilan majburan o'chiriladi. */
    'enabled' => env('LIVE_ENABLED'),

    /* Brauzer ulanadigan websocket: server tomoni REVERB_HOST dan farq qilishi mumkin (Sail da "reverb" va "localhost"). */
    'key' => env('REVERB_APP_KEY'),
    'host' => env('LIVE_WS_HOST'),
    'port' => (int) env('LIVE_WS_PORT', env('REVERB_PORT', 8080)),

    /* http -> ws, https -> wss (https saytda faqat wss ishlaydi). */
    'scheme' => env('LIVE_WS_SCHEME', env('REVERB_SCHEME', 'http')),

];
