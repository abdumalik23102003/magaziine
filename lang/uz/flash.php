<?php

/* Sayt controller'lari amal bajarilgandan keyin qaytaradigan qisqa xabarlar. */
return [
    'cart' => [
        'added' => 'Savatga qo\'shildi',
        'updated' => 'Savat yangilandi',
        'removed' => 'Mahsulot olib tashlandi',
        'cleared' => 'Savat tozalandi',
        'empty' => 'Savatingiz bo\'sh. Avval mahsulot qo\'shing.',
    ],
    'wishlist' => [
        'added' => 'Sevimlilarga saqlandi',
        'removed' => 'Sevimlilardan olib tashlandi',
        'cleared' => 'Sevimlilar tozalandi',
        'moved' => ':count ta mahsulot savatga o\'tkazildi',
    ],
    'order' => [
        'placed' => ':number buyurtma qabul qilindi. Rahmat!',
        'updated' => ':number buyurtma yangilandi.',
        'cancelled' => ':number buyurtma bekor qilindi.',
        'not_cancellable' => 'Bu buyurtmani endi bekor qilib bo\'lmaydi.',
        'reordered' => ':count ta mahsulot savatingizga qo\'shildi.',
        'reorder_none' => 'Bu mahsulotlarning hech biri hozir mavjud emas.',
    ],
    'location' => [
        'failed' => 'Shahringizni aniqlab bo\'lmadi. Qayta urinib ko\'ring.',
    ],
    'comment' => [
        'deleted' => 'Izoh o\'chirildi.',
        'posted' => 'Rahmat, izohingiz joylandi.',
    ],
    'profile' => [
        'updated' => 'Profil yangilandi.',
        'password' => 'Parol o\'zgartirildi.',
        'photo_updated' => 'Profil rasmi yangilandi.',
        'photo_removed' => 'Profil rasmi o\'chirildi.',
    ],
    'auth' => [
        'failed' => 'Email yoki parol noto\'g\'ri.',
        'welcome' => 'FoodMart\'ga xush kelibsiz! Hisobni sozlashni yakunlash uchun profilingizda emailni tasdiqlang.',
        'welcome_code' => 'FoodMart\'ga xush kelibsiz! :email manziliga 6 xonali kod yubordik.',
        'code_sent' => ':email manziliga 6 xonali kod yubordik.',
        'code_required' => 'Emaildagi 6 xonali kodni kiriting.',
        'code_invalid' => 'Kod noto\'g\'ri yoki muddati o\'tgan. Yangisini so\'rashingiz mumkin.',
        'social_cancelled' => ':provider orqali kirish bekor qilindi.',
        'social_failed' => ':provider orqali kirib bo\'lmadi. Qayta urinib ko\'ring.',
    ],
    'email' => [
        'already_verified' => 'Bu allaqachon tasdiqlangan emailingiz.',
        'verified' => 'Emailingiz tasdiqlandi.',
        'merged' => 'Hisoblar birlashtirildi. Buyurtmalar, savat va sevimlilar endi bitta hisobda.',
        'telegram_conflict' => 'Ikkala hisob ham turli Telegram hisoblariga ulangan. Avval ulardan birida Telegramni uzing.',
        'taken' => 'Bu email boshqa hisobga tegishli, shuning uchun bu yerga qo\'shib bo\'lmaydi.',
    ],
    'telegram' => [
        'staff' => 'Xodim va hamkor hisoblarini Telegramga ulab bo\'lmaydi.',
        'not_configured' => 'Telegram bot hali sozlanmagan.',
        'saved' => 'Telegram sozlamalari saqlandi.',
        'disconnected' => 'Telegram uzildi.',
        'signed_in' => 'Telegram orqali kirdingiz.',
    ],
];
