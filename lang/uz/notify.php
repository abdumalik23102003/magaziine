<?php

return [
    'order_placed' => "✅ <b>Buyurtma :number qabul qilindi</b>\n\n:items\n\n💰 Jami: <b>$:total</b>\n📍 :address\n\nHolati o'zgarsa shu yerga xabar beramiz.",
    'status' => [
        'pending' => '🕒 Buyurtma <b>:number</b> navbatga qaytarildi.',
        'confirmed' => '✅ Buyurtma <b>:number</b> tasdiqlandi.',
        'preparing' => '👨‍🍳 Buyurtma <b>:number</b> tayyorlanmoqda.',
        'assigned' => '🛵 Buyurtma <b>:number</b> uchun kuryer tayinlandi.',
        'on_the_way' => "🚚 Buyurtma <b>:number</b> yo'lga chiqdi. Telefoningiz yoningizda bo'lsin.",
        'arrived' => '📍 Kuryer buyurtma <b>:number</b> bilan manzilingizga yetib keldi.',
        'delivered' => '🎉 Buyurtma <b>:number</b> yetkazildi. Xaridingiz uchun rahmat!',
        'failed' => '⚠️ Buyurtma <b>:number</b> yetkazilmadi. Operator siz bilan bog\'lanadi.',
        'cancelled' => '❌ Buyurtma <b>:number</b> bekor qilindi ($:total).',
    ],
    'courier_order_available' => "🔔 Yangi buyurtma: <b>:number</b>\n📍 :address\n💵 Olinadigan summa: :total\nKuryer ilovasida \"Ochiq\" bo'limida ko'ring.",
    'courier_order_cancelled' => "❌ <b>:number</b> buyurtmasi bekor qilindi. Uni endi yetkazmang.",
    'courier_assigned' => "🛵 Sizga <b>:number</b> buyurtmasi biriktirildi.\n📍 :address\n💵 Olinadigan summa: :total",
    'courier_unassigned' => "↩️ <b>:number</b> buyurtmasi sizdan olib qo'yildi.",
    'courier_changed' => "🛵 <b>:number</b> buyurtmangiz kuryeri almashdi: :name, :phone",
    'eta_changed' => "⏱ <b>:number</b> buyurtmangiz taxminan :time da yetib boradi.",
    'courier_location' => "📍 Kuryer <b>:number</b> buyurtmangiz bo'yicha jonli joylashuvini ulashmoqda.",
    'view_order' => "📦 Buyurtmani ko'rish",
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Operator:</b>\n:body",
    'reply' => '✍️ Javob yozish',
    'linked' => '🔗 Tayyor, <b>:name</b>! Sayt, bot va Mini App endi bitta hisob.',
    'courier_order_changed' => "✏️ <b>:number</b> buyurtmasi o'zgardi. Mijozdan olinadigan summa: :total. Buyurtma tarkibini qayta tekshiring.",
];
