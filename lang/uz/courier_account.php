<?php

return [
    'title' => 'Hisob',
    'debt' => 'Kassaga qarz',
    'debt_hint' => 'Kassaga topshirishingiz kerak',
    'balance' => "To'lanadigan ish haqi",
    'today' => 'Bugungi daromad',
    'history' => 'Oxirgi yozuvlar',
    'empty' => "Hali yozuv yo'q.",
    'type' => [
        'collect' => "Pul yig'ildi",
        'handover' => 'Kassaga topshirildi',
        'earning' => 'Yetkazish haqi',
        'bonus' => 'Bonus',
        'penalty' => 'Jarima',
        'payout' => "Ish haqi to'landi",
        'adjustment' => 'Tuzatish',
    ],
    'error' => [
        'amount_zero' => "Summa 0 bo'lmasligi kerak.",
        'note_required' => 'Sababni yozing.',
        'payout_too_big' => "To'lov ish haqi qoldig'idan oshib ketdi (qoldiq: :balance).",
        'forbidden' => 'Bu amal uchun ruxsat yoq.',
        'not_confirmable' => "Buyurtma tasdiqlashga tayyor emas: u topshirilgan va puli olingan bo'lishi kerak.",
        'shift_open' => 'Smena hali yopilmagan.',
        'shift_settled' => 'Bu smena allaqachon qabul qilingan.',
        'difference_note' => "Summa mos kelmayapti: farq sababini yozing.",
        'amount_negative' => "Summa manfiy bo'lmasligi kerak.",
    ],
];
