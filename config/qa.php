<?php

return [

    /* Test rejimi (QA): admin boshqa odam nomidan kiradi. Productionda default o'chiq. */
    'enabled' => (bool) env('QA_MODE', false),

    /* QA yoqilgan muhitda botdan chiqadigan xabarlar haqiqiy Telegramga ketmaydi (qa_outbox). */
    'fake_telegram' => (bool) env('QA_FAKE_TELEGRAM', true),

    /* Productionda QA faqat shu bayroq ham yoqilgan bo'lsa ishlaydi. */
    'allow_production' => (bool) env('QA_ALLOW_PRODUCTION', false),

    /* Bir martalik kirish havolasi umri (soniya). */
    'link_ttl' => (int) env('QA_LINK_TTL', 300),

    /* Test uchun: kuryer o'zi bergan buyurtmani ola oladi / unga biriktiriladi. Productionda hech qachon ishlamaydi. */
    'allow_own_orders' => (bool) env('QA_ALLOW_OWN_ORDERS', false),

];
