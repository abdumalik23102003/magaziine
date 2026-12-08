<?php

return [

    /* Demo ma'lumot tasodifiy qismi (izoh taqsimoti, tarixiy buyurtmalar) shu seed bilan qayta ishlab chiqariladi. */
    'seed' => (int) env('DEMO_SEED', 2026),

    /* `db:seed` demo to'plamni ham yaratsinmi (faqat DemoGuard ruxsat bergan muhitda). Standart: yo'q. */
    'on_db_seed' => (bool) env('DEMO_ON_DB_SEED', false),

    /* Demo yaratish rad etiladigan bazalar (production bazasi nomi), vergul bilan. */
    'protected_databases' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEMO_PROTECTED_DATABASES', ''))))),

    /* Har kuni 04:00 da demo ma'lumotni qayta yaratish (faqat staging/local). */
    'reset_daily' => (bool) env('DEMO_RESET_DAILY', false),

    /* Internetga ochiq demo: banner, login sahifasida demo hisoblar, demo hisoblarning kirish ma'lumotlari qulflanadi. Productionda ishlamaydi. */
    'public' => (bool) env('DEMO_PUBLIC', false),

    /* Demo hisoblar domeni (database/seeders/Demo/data/people.php bilan bir xil). */
    'account_domain' => 'demo.test',

    /* Tarixiy buyurtmalar kunlari. */
    'history_days' => (int) env('DEMO_HISTORY_DAYS', 60),

    /* BaseSeeder (production) birinchi adminni faqat shu qiymatlar berilganda yaratadi. */
    'admin_email' => env('ADMIN_EMAIL'),
    'admin_password' => env('ADMIN_PASSWORD'),

    /* demo:fresh tozalamaydigan tizim jadvallari (navbat, kesh, sessiya, migratsiya va sozlamalar). */
    'keep_tables' => ['migrations', 'jobs', 'job_batches', 'failed_jobs', 'cache', 'cache_locks', 'sessions', 'settings'],

];
