<?php

return [

    /* Bir vaqtda kuryerning qo'lidagi faol (assigned, on_the_way, arrived) buyurtmalar soni. */
    'max_active_orders' => (int) env('COURIER_MAX_ACTIVE_ORDERS', 3),

    /* "Ochiq" va "Tugatilgan" ro'yxatlarida ko'rinadigan eng ko'p buyurtma. */
    'open_orders_limit' => 30,
    'done_limit' => 40,

    /* "Yetkazilmadi" sabablari: tarjima faylidagi failed bo'limi. */
    'failed_reasons' => ['no_answer', 'wrong_address', 'refused', 'no_money', 'other'],

    /* "Tovar yo'q" sabablari: tarjima faylidagi unavailable bo'limi. */
    'unavailable_reasons' => ['out_of_stock', 'damaged', 'other'],

    /* Pul ko'rinishi: so'mga o'tilganda faqat shu ikki qiymat o'zgaradi (masalan prefiks '' va suffiks ' so\'m'). */
    'currency_prefix' => env('COURIER_CURRENCY_PREFIX', '$'),
    'currency_suffix' => env('COURIER_CURRENCY_SUFFIX', ''),

];
