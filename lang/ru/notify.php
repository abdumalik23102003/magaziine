<?php

return [
    'order_placed' => "✅ <b>Заказ :number принят</b>\n\n:items\n\n💰 Итого: <b>$:total</b>\n📍 :address\n\nМы сообщим здесь, когда статус изменится.",
    'status' => [
        'pending' => '🕒 Заказ <b>:number</b> снова в очереди.',
        'confirmed' => '✅ Заказ <b>:number</b> подтверждён.',
        'preparing' => '👨‍🍳 Заказ <b>:number</b> собирается.',
        'assigned' => '🛵 Для заказа <b>:number</b> назначен курьер.',
        'on_the_way' => '🚚 Заказ <b>:number</b> в пути. Держите телефон рядом.',
        'arrived' => '📍 Курьер прибыл с заказом <b>:number</b>.',
        'delivered' => '🎉 Заказ <b>:number</b> доставлен. Спасибо за покупку!',
        'failed' => '⚠️ Заказ <b>:number</b> не удалось доставить. Оператор свяжется с вами.',
        'cancelled' => '❌ Заказ <b>:number</b> отменён ($:total).',
    ],
    'view_order' => '📦 Открыть заказ',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Оператор:</b>\n:body",
    'reply' => '✍️ Ответить',
    'linked' => '🔗 Готово, <b>:name</b>! Сайт, бот и Mini App теперь один аккаунт.',
    'courier_order_changed' => "✏️ Заказ <b>:number</b> изменён. Сумма к получению от клиента: :total. Перепроверьте состав заказа.",
];
