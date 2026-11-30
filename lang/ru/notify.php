<?php

return [
    'order_placed' => "✅ <b>Заказ :number принят</b>\n\n:items\n\n💰 Итого: <b>$:total</b>\n📍 :address\n\nМы сообщим здесь, когда статус изменится.",
    'status' => [
        'pending' => '🕒 Заказ <b>:number</b> снова в очереди.',
        'processing' => '👨‍🍳 Заказ <b>:number</b> собирается.',
        'shipped' => '🚚 Заказ <b>:number</b> в пути. Держите телефон рядом.',
        'completed' => '🎉 Заказ <b>:number</b> доставлен. Спасибо за покупку!',
        'cancelled' => '❌ Заказ <b>:number</b> отменён ($:total).',
    ],
    'view_order' => '📦 Открыть заказ',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Оператор:</b>\n:body",
    'reply' => '✍️ Ответить',
    'linked' => '🔗 Готово, <b>:name</b>! Сайт, бот и Mini App теперь один аккаунт.',
];
