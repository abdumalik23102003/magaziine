<?php

/** Admin paneldagi "?" yordam matnlari: nima qiladi va oqibati nima. Kalit: App\Support\Help. */
return [
    'apartment' => [
        'name' => "Punktning ko'rinadigan nomi. Mijoz va xodimlar shu nomni ko'radi.",
        'slug' => "Ichki qisqa nom (lotin harf, raqam, tire). Havolalarda ishlatiladi; keyin o'zgartirmaslik tavsiya etiladi.",
        'address' => "Punktning matnli manzili. Xaritadan pin qo'ysangiz o'zi to'ladi.",
        'phone' => "Mijoz va kuryer bog'lanadigan punkt telefoni.",
        'lat' => "Punktning kengligi. Xaritadan belgilang. Bo'sh qoldirish mumkin, lekin lat va lng birga kerak.",
        'lng' => "Punktning uzunligi. Bo'sh bo'lsa punkt mijoz masofasi bo'yicha avtomatik tanlanmaydi, uni mijoz qo'lda tanlaydi.",
        'radius' => "Shu punkt necha km gacha yetkazadi. Mijoz manzili radiusdan tashqarida bo'lsa, boshqa punkt tanlanadi.",
        'timezone' => "Punktdagi \"bugun\" va hisobotlar shu vaqt zonasi bo'yicha hisoblanadi.",
        'active' => "O'chirilsa punkt mijozga ko'rinmaydi va yangi buyurtma olmaydi. Eski buyurtmalar saqlanadi.",
    ],
    'products' => [
        'attach' => "Tanlangan mahsulotlarni shu punktga qo'shadi. Qoldiq va narx bo'sh bo'lsa, umumiy qoldiq va narx ishlatiladi.",
        'stock' => "Shu punktdagi qoldiq. Bo'sh = umumiy qoldiq. 0 bo'lsa tovar shu punktda ko'rinmaydi.",
        'price' => "Shu punkt uchun alohida narx. Bo'sh = mahsulotning umumiy narxi.",
        'attach_all' => "Katalogdagi hamma faol mahsulotni shu punktga qo'shadi. Allaqachon bor mahsulotlar o'zgarmaydi.",
        'bulk_edit' => "Tanlangan mahsulotlarning qoldig'i va narxini birdaniga o'zgartiradi. Bo'sh qoldirilgan maydon o'zgarmaydi.",
        'detach' => "Mahsulotni punktdan olib tashlaydi (mahsulotning o'zi o'chmaydi).",
        'import' => 'Excel yoki CSV fayldan mahsulot, qoldiq va narxlarni ommaviy yuklaydi.',
        'template' => "To'g'ri ustunlar bilan namuna faylni yuklab oladi.",
        'file' => 'Birinchi qator sarlavha: sku (yoki name), stock, price. Fayl .xlsx yoki .csv, 2 MB gacha.',
    ],
    'staff' => [
        'attach' => "Tanlangan xodimlar shu punktdagi buyurtmalarni ko'ra va boshqara oladi. Admin hamma punktni ko'radi.",
        'detach' => "Xodimning shu punktga ruxsatini olib tashlaydi. Xodimning hisobi o'chmaydi.",
    ],
    'couriers' => [
        'attach' => "Kuryerni shu punktga biriktiradi: u faqat shu punktning buyurtmalarini ko'radi va oladi. Boshqa punktda bo'lsa ko'chiriladi.",
        'detach' => "Kuryerni punktdan ajratadi. Ochiq buyurtmalari bo'lsa avval ularni qayta biriktiring.",
    ],
    'courier' => [
        'add_by_phone' => "Saytda yoki botda ro'yxatdan o'tgan mijozni telefon raqami bo'yicha topib, kuryer qiladi.",
        'invite' => "Bir martalik havola (24 soat). Uni yuborganingiz odam botda telefonini yuborsa, kuryer bo'ladi.",
        'block' => "Kuryer yangi buyurtma ola olmaydi, smenasi yopiladi. Qo'lidagi buyurtmalarni qayta biriktirish kerak.",
        'unblock' => "Kuryer yana buyurtma olishi mumkin bo'ladi.",
        'remove' => "Kuryerlik olib tashlanadi. Mijoz hisobi va kassa tarixi saqlanadi, qayta qo'shish mumkin.",
        'vehicle' => "Kuryerning transporti. Hisobotlarda ko'rinadi.",
        'rate' => "Har muvaffaqiyatli yetkazish uchun kuryerga yoziladigan haq (so'm). Kassir buyurtmani yopganda hisoblanadi.",
    ],
    'order' => [
        'assign' => "Buyurtmani tanlangan smenadagi kuryerga beradi va kuryerga xabar boradi. Kuryer qo'lidagi buyurtmalar soni qavsda.",
        'reassign_reason' => 'Kuryerni almashtirganda sabab majburiy: u buyurtma jurnaliga yoziladi.',
        'unassign' => 'Kuryerni olib tashlaydi. Buyurtma "Tayyor" holatiga qaytadi va kuryerga xabar boradi.',
        'unassign_reason' => 'Sabab buyurtma jurnaliga yoziladi.',
    ],
    'user' => [
        'role' => 'Foydalanuvchi huquqlari: admin hammasini, moderator kontentni, operator buyurtmalarni boshqaradi, mijoz faqat xarid qiladi.',
        'active' => "O'chirilsa foydalanuvchi tizimga kira olmaydi. Ma'lumotlari saqlanadi.",
    ],
    'cashier' => [
        'confirm' => "Kuryer topshirgan pulni qabul qilganingizni tasdiqlaydi va buyurtmani yopadi. Qaytarib bo'lmaydi.",
    ],
    'settings' => [
        'locale' => "Butun sayt, admin panel, Mini App, bot va API uchun standart til. Foydalanuvchi o'zi boshqa til tanlagan bo'lsa, uniki ishlatiladi.",
    ],
    'link' => [
        'merge' => "Ikki hisobni bittaga birlashtiradi: buyurtma, savat, sevimlilar va chatlar bittasiga o'tadi. Bu qaytmaydi.",
    ],
];
