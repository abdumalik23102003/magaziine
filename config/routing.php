<?php

return [

    /* osrm | haversine. OSRM ishlamasa avtomatik to'g'ri chiziq hisobiga o'tadi (source = estimate). */
    'driver' => env('ROUTING_DRIVER', 'haversine'),

    /* Sinov uchun jamoat serveri; productionda o'z serveringiz. */
    'osrm_url' => env('OSRM_URL', 'https://router.project-osrm.org'),
    'timeout' => (int) env('OSRM_TIMEOUT', 2),
    'cache_minutes' => (int) env('ROUTING_CACHE_MINUTES', 10),

    /* To'g'ri chiziq zaxirasi: o'rtacha tezlik (km/soat) va yo'l egriligi koeffitsiyenti. */
    'speeds_kmh' => ['none' => 5, 'bike' => 15, 'moto' => 30, 'car' => 25],
    'default_vehicle' => env('ROUTING_VEHICLE', 'car'),
    'detour_factor' => (float) env('ROUTING_DETOUR', 1.3),

    /* true bo'lsa: punkt topilmasa (radiusdan tashqari, tovar yetmaydi, joy noma'lum) buyurtma qabul qilinmaydi. false: Asosiy punktga tushadi. */
    'enforce' => (bool) env('ROUTING_ENFORCE', false),

    /* Eng yaqin punkt: Haversine bilan nechtasi OSRM ga yuboriladi. */
    'candidates' => 3,

];
