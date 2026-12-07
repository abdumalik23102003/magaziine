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

    /*
     * Taxminiy yetib borish (ETA). minutes: kuryer biriktirilgandan keyingi me'yor, on_the_way: yo'lga chiqqandan keyin.
     * slot: shu vaqtdan oldin va'da qilinmaydi; day: buyurtma berilgan kundan necha kun keyin.
     */
    'eta' => [
        'default' => ['minutes' => 60, 'on_the_way' => 40],
        'express' => ['minutes' => 45, 'on_the_way' => 25],
        'evening' => ['minutes' => 60, 'on_the_way' => 40, 'slot' => '20:00', 'day' => 0],
        'morning' => ['minutes' => 60, 'on_the_way' => 40, 'slot' => '09:00', 'day' => 1],
    ],

    /* Yo'l bo'yicha ETA (buyurtmada route_duration_s bo'lsa): tayyorlash vaqti + yo'l vaqti; kuryer joyi shu daqiqadan yangi bo'lsa kuryer -> mijoz yo'li. */
    'route_eta' => [
        'prep_minutes' => (int) env('ETA_PREP_MINUTES', 10),
        'location_fresh_minutes' => 10,
    ],

    // Kuryer oxirgi joyi shuncha kundan keyin (smenadan tashqarida darhol) o'chiriladi.
    'location_retention_days' => 7,

    /* Pul ko'rinishi: so'mga o'tilganda faqat shu ikki qiymat o'zgaradi (masalan prefiks '' va suffiks ' so\'m'). */
    'currency_prefix' => env('COURIER_CURRENCY_PREFIX', ''),
    'currency_suffix' => env('COURIER_CURRENCY_SUFFIX', ''),

];
