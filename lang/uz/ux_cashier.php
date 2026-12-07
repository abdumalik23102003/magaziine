<?php

/* Kassa terminali: "Nima qilish kerak" navbati (FAZA U, TU.2). */
return [
    'tabs' => ['queue' => 'Navbat', 'all' => 'Buyurtmalar', 'money' => 'Hisob-kitob'],
    'sound_on' => 'Tovushni yoqish',
    'sound_enabled' => 'Tovush yoqilgan',
    'queue_empty' => "Hammasi joyida: hozir bajariladigan ish yo'q.",
    'more' => "Yana :n ta buyurtma bor. «Buyurtmalar» bo'limida ko'ring.",
    'sections' => [
        'new' => ['title' => 'Yangi', 'hint' => 'Qabul qilish kerak', 'empty' => "Yangi buyurtma yo'q."],
        'cooking' => ['title' => 'Tayyorlanmoqda', 'hint' => "Yig'ib tayyor qilish kerak", 'empty' => "Hozir tayyorlanayotgan buyurtma yo'q."],
        'courier' => ['title' => 'Kuryer kerak', 'hint' => 'Kuryer biriktiring', 'empty' => "Kuryer kutayotgan buyurtma yo'q."],
        'road' => ['title' => "Yo'lda", 'hint' => 'Kuryer yetkazmoqda', 'empty' => "Yo'lda buyurtma yo'q."],
        'cash' => ['title' => 'Pul kutilmoqda', 'hint' => 'Kuryer pulni olgan, kassa tasdiqlaydi', 'empty' => "Tasdiq kutayotgan pul yo'q."],
    ],
    'main' => [
        'accept' => 'Qabul qilish',
        'start' => 'Tayyorlashni boshlash',
        'ready' => 'Tayyor',
        'assign' => 'Kuryer biriktirish',
        'call_courier' => "Kuryerga qo'ng'iroq",
        'confirm' => 'Pul olindi, tasdiqlash',
    ],
    'menu' => [
        'more' => 'Boshqa amallar',
        'view' => "Buyurtmani ko'rish",
        'call_customer' => "Mijozga qo'ng'iroq",
        'call_courier' => "Kuryerga qo'ng'iroq",
        'reassign' => 'Kuryerni almashtirish',
        'cancel' => 'Bekor qilish',
    ],
    'card' => [
        'no_courier' => "Kuryer yo'q",
        'courier_cash' => 'Kuryerda: :sum',
        'confirmed' => 'Tasdiqlangan',
        'new' => 'Yangi',
        'more_items' => '+:n',
    ],
    'done' => ['advanced' => 'Buyurtma holati yangilandi', 'cancelled' => 'Buyurtma bekor qilindi'],
    'cancel' => ['heading' => 'Buyurtmani bekor qilasizmi?', 'description' => 'Tovar omborga qaytariladi. Bu amalni qaytarib bo\'lmaydi.'],
    'money' => [
        'stand_title' => 'Kuryerlar',
        'stand_hint' => '«+ Kassaga» kuryer naqd pul olib kelganda, «Qabul qilish» smenani yopganda bosiladi.',
    ],
    'all' => ['search' => 'Raqam, ism yoki telefon', 'empty' => "Buyurtma yo'q."],
];
