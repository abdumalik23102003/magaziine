<?php

return [
    'order_placed' => "✅ <b>Order :number received</b>\n\n:items\n\n💰 Total: <b>$:total</b>\n📍 :address\n\nWe will message you here when its status changes.",
    'status' => [
        'pending' => '🕒 Order <b>:number</b> is back in the queue.',
        'confirmed' => '✅ Order <b>:number</b> is confirmed.',
        'preparing' => '👨‍🍳 Order <b>:number</b> is being prepared.',
        'assigned' => '🛵 A courier was assigned to order <b>:number</b>.',
        'on_the_way' => '🚚 Order <b>:number</b> is on the way. Keep your phone close.',
        'arrived' => '📍 Your courier has arrived with order <b>:number</b>.',
        'delivered' => '🎉 Order <b>:number</b> was delivered. Thank you!',
        'failed' => '⚠️ Order <b>:number</b> could not be delivered. Our operator will contact you.',
        'cancelled' => '❌ Order <b>:number</b> was cancelled ($:total).',
    ],
    'view_order' => '📦 View order',
    'open_app' => '🛍 Mini App',
    'support' => "💬 <b>Support:</b>\n:body",
    'reply' => '✍️ Reply',
    'linked' => '🔗 Done, <b>:name</b>! The website, the bot and the Mini App are now one account.',
    'courier_order_changed' => "✏️ Order <b>:number</b> was changed. Amount to collect from the customer: :total. Please re-check the items.",
];
