<?php

/* Birinchi kirish yo'riqnomasi (FAZA U, TU.5): 3 qadam, kuryer 2 daqiqada, kassir 5 daqiqada o'rganadi. */
return [
    'next' => 'Keyingi',
    'done' => 'Tushundim',
    'skip' => "O'tkazib yuborish",
    'reopen' => "Yo'riqnoma",
    'step_of' => ':n / :total',
    'courier' => [
        'title' => 'Kuryer: 3 qadam',
        1 => ['title' => 'Smenani boshlang', 'text' => "Tepadagi tugma bilan smenani oching. Smena yopiq bo'lsa buyurtma ololmaysiz."],
        2 => ['title' => 'Buyurtmani oling', 'text' => "\"Ochiq\" bo'limidan buyurtmani tanlab \"Oldim\" ni bosing. Buyurtma sizning zimmangizga yoziladi."],
        3 => ['title' => 'Bitta katta tugma', 'text' => "Pastdagi katta tugma har safar keyingi qadamni ko'rsatadi: Yo'ldaman, Yetib keldim, Pul olindi. Pulni kassirga topshiring."],
    ],
    'cashier' => [
        'title' => 'Kassir: 3 qadam',
        1 => ['title' => 'Navbatga qarang', 'text' => 'Ekran "nima qilish kerak" bo\'yicha bo\'lingan. Har kartada bitta rangli tugma bor, shuni bosing. Qolgan amallar "Boshqa amallar" menyusida.'],
        2 => ['title' => 'Tayyorlang va kuryer biriktiring', 'text' => "Yangi buyurtmani qabul qiling, tayyor bo'lgach kuryer biriktiring (yoki kuryer o'zi oladi)."],
        3 => ['title' => 'Pulni tasdiqlang', 'text' => '"Pul kutilmoqda" bo\'limida kuryer pul olganini ko\'rasiz: "Pul olindi, tasdiqlash" ni bosing. Qarz va smena qabuli alohida bo\'limda.'],
    ],
];
