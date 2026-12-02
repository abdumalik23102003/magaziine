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
    'courier_order_available' => "🔔 Новый заказ: <b>:number</b>\n📍 :address\n💵 К оплате: :total\nСмотрите во вкладке \"Открытые\" в приложении курьера.",
    'courier_order_cancelled' => "❌ Заказ <b>:number</b> отменён. Не доставляйте его.",
    'courier_assigned' => "🛵 Вам назначен заказ <b>:number</b>.\n📍 :address\n💵 Получить с клиента: :total",
    'courier_unassigned' => "↩️ Заказ <b>:number</b> снят с вас.",
    'courier_changed' => "🛵 По заказу <b>:number</b> сменился курьер: :name, :phone",
    'eta_changed' => "⏱ Новое время прибытия заказа <b>:number</b>: :time.",
    'courier_location' => '📍 Курьер транслирует геопозицию по заказу <b>:number</b>.',
    'view_order' => '📦 Открыть заказ',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Оператор:</b>\n:body",
    'reply' => '✍️ Ответить',
    'linked' => '🔗 Готово, <b>:name</b>! Сайт, бот и Mini App теперь один аккаунт.',
    'courier_order_changed' => "✏️ Заказ <b>:number</b> изменён. Сумма к получению от клиента: :total. Перепроверьте состав заказа.",
];
