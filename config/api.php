<?php

return [
    // API token amal qilish muddati (kun).
    'token_days' => (int) env('API_TOKEN_DAYS', 30),

    // So'rov limiti (daqiqada): umumiy va kirish (login/kod) endpointlari uchun.
    'rate_limit' => (int) env('API_RATE_LIMIT', 120),
    'auth_rate_limit' => (int) env('API_AUTH_RATE_LIMIT', 10),

    // Sahifalash: sukut va eng ko'p element soni.
    'per_page' => 20,
    'max_per_page' => 100,
];
