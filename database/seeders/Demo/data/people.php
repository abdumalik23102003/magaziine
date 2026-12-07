<?php

use App\Enums\CourierVehicle;

/*
 * Demo odamlar. Parol hamma hisobda "password".
 * Kuryer: [email, ism, telefon, transport, haq (so'm), punkt slugi, holat]
 * Holat: 'on' (smenada) | 'off' | 'pause' | 'blocked'
 */

return [
    'domain' => 'demo.test',

    'apartments' => [
        // slug => [nom, manzil, lat, lng, radius km, vaqt zonasi, faol]
        'chilonzor' => ['Chilonzor', "Bunyodkor ko'chasi, Toshkent", 41.2750, 69.2040, 8, 'Asia/Tashkent', true],
        'yunusobod' => ['Yunusobod', "Amir Temur shoh ko'chasi, Toshkent", 41.3640, 69.2890, 8, 'Asia/Tashkent', true],
        'sergeli' => ['Sergeli', 'Sergeli 7-mavze, Toshkent', 41.2230, 69.2210, 10, 'Asia/Samarkand', true],
        'yakkasaroy-yopiq' => ['Yakkasaroy (yopiq)', 'Joylashuv belgilanmagan', null, null, 5, 'Asia/Tashkent', false],
    ],

    'couriers' => [
        ['courier1', 'Ali Kuryer', '+998900000001', CourierVehicle::Moto, 35000, 'chilonzor', 'on'],
        ['courier2', 'Bekzod Kuryer', '+998900000002', CourierVehicle::Car, 50000, 'chilonzor', 'off'],
        ['courier3', 'Dilshod Kuryer', '+998900000003', CourierVehicle::Bike, 35000, 'yunusobod', 'on'],
        ['courier4', 'Eldor Kuryer', '+998900000004', CourierVehicle::None, 20000, 'yunusobod', 'blocked'],
        ['courier5', 'Farhod Kuryer', '+998900000005', CourierVehicle::Moto, 40000, 'sergeli', 'pause'],
    ],

    // [email boshi, ism, telefon, til (null = sayt tili), telegram]
    'customers' => [
        ['customer1', 'Aziza Karimova', '+998901000001', null, false],
        ['customer2', 'Jasur Tursunov', '+998901000002', null, false],
        ['customer3', 'Malika Yusupova', '+998901000003', 'ru', true],
        ['customer4', 'Sardor Rahimov', '+998901000004', null, false],
        ['customer5', 'Nigora Aliyeva', '+998901000005', 'en', true],
        ['customer6', 'Bobur Ismoilov', '+998901000006', null, false],
        ['customer7', 'Dilnoza Qodirova', '+998901000007', null, false],
        ['customer8', 'Otabek Normatov', '+998901000008', null, false],
    ],

    'addresses' => [
        'chilonzor' => ["Bunyodkor ko'chasi 12", 'Chilonzor 9-kvartal, 24-uy', "Muqimiy ko'chasi 31"],
        'yunusobod' => ["Amir Temur shoh ko'chasi 88", 'Yunusobod 4-mavze, 15-uy', "Ahmad Donish ko'chasi 7"],
        'sergeli' => ['Sergeli 7-mavze, 3-uy', "Yangi Sergeli ko'chasi 40", 'Sergeli 5-mavze, 18-uy'],
    ],
];
