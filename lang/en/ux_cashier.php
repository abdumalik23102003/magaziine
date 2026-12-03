<?php

/* Cashier terminal: the "What to do" queue (PHASE U, TU.2). */
return [
    'tabs' => ['queue' => 'Queue', 'all' => 'Orders', 'money' => 'Accounts'],
    'sound_on' => 'Turn sound on',
    'sound_enabled' => 'Sound on',
    'queue_empty' => 'All clear: nothing to do right now.',
    'more' => ':n more orders. See them under "Orders".',
    'sections' => [
        'new' => ['title' => 'New', 'hint' => 'Needs accepting', 'empty' => 'No new orders.'],
        'cooking' => ['title' => 'Preparing', 'hint' => 'Needs packing', 'empty' => 'Nothing is being prepared.'],
        'courier' => ['title' => 'Needs a courier', 'hint' => 'Assign a courier', 'empty' => 'No orders waiting for a courier.'],
        'road' => ['title' => 'On the way', 'hint' => 'Courier is delivering', 'empty' => 'No orders on the way.'],
        'cash' => ['title' => 'Awaiting cash', 'hint' => 'Courier took the cash, the cashier confirms', 'empty' => 'No cash awaiting confirmation.'],
    ],
    'main' => [
        'accept' => 'Accept',
        'start' => 'Start preparing',
        'ready' => 'Ready',
        'assign' => 'Assign courier',
        'call_courier' => 'Call courier',
        'confirm' => 'Cash received, confirm',
    ],
    'menu' => [
        'more' => 'More actions',
        'view' => 'View order',
        'call_customer' => 'Call customer',
        'call_courier' => 'Call courier',
        'reassign' => 'Change courier',
        'cancel' => 'Cancel',
    ],
    'card' => [
        'no_courier' => 'No courier',
        'courier_cash' => 'With courier: :sum',
        'confirmed' => 'Confirmed',
        'new' => 'New',
        'more_items' => '+:n',
    ],
    'done' => ['advanced' => 'Order status updated', 'cancelled' => 'Order cancelled'],
    'cancel' => ['heading' => 'Cancel this order?', 'description' => 'The stock goes back to the warehouse. This cannot be undone.'],
    'money' => [
        'stand_title' => 'Couriers',
        'stand_hint' => 'Press "+ To cash desk" when a courier brings cash, "Accept" when a courier closes the shift.',
    ],
    'all' => ['search' => 'Number, name or phone', 'empty' => 'No orders.'],
];
