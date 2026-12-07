<?php

/** "?" help texts in the admin panel: what a field or button does and what follows. Key: App\Support\Help. */
return [
    'apartment' => [
        'name' => 'The visible name of the pickup point. Customers and staff see this name.',
        'slug' => 'Internal short name (Latin letters, digits, dashes). Used in links; better not to change it later.',
        'address' => 'The text address of the point. It fills in by itself when you drop a pin on the map.',
        'phone' => 'The point phone that customers and couriers call.',
        'lat' => 'Latitude of the point. Pick it on the map. It may stay empty, but lat and lng go together.',
        'lng' => 'Longitude of the point. If empty, the point is not picked automatically by customer distance; the customer picks it by hand.',
        'radius' => 'How many km this point delivers to. If the customer address is outside the radius, another point is picked.',
        'timezone' => '"Today" and reports for the point are counted in this time zone.',
        'active' => 'When off, the point is hidden from customers and takes no new orders. Old orders are kept.',
    ],
    'products' => [
        'attach' => 'Adds the selected products to this point. If stock and price are empty, the shared stock and price are used.',
        'stock' => 'Stock at this point. Empty = shared stock. At 0 the product is not shown at this point.',
        'price' => 'A separate price for this point. Empty = the product\'s shared price.',
        'attach_all' => 'Adds every active catalog product to this point. Products already there do not change.',
        'bulk_edit' => 'Changes stock and price of the selected products at once. Fields left empty do not change.',
        'detach' => 'Removes the product from the point (the product itself is not deleted).',
        'import' => 'Bulk upload of products, stock and prices from an Excel or CSV file.',
        'template' => 'Downloads a sample file with the right columns.',
        'file' => 'First row is the header: sku (or name), stock, price. File .xlsx or .csv, up to 2 MB.',
    ],
    'staff' => [
        'attach' => 'The selected staff can see and manage orders of this point. Admins see every point.',
        'detach' => 'Removes the staff member\'s access to this point. Their account is not deleted.',
    ],
    'couriers' => [
        'attach' => 'Assigns the courier to this point: they see and take only this point\'s orders. If they belong to another point, they are moved.',
        'detach' => 'Detaches the courier from the point. Reassign their open orders first.',
    ],
    'courier' => [
        'add_by_phone' => 'Finds a customer registered on the website or in the bot by phone number and makes them a courier.',
        'invite' => 'A one-time link (24 hours). When the person you send it to shares their phone in the bot, they become a courier.',
        'block' => 'The courier cannot take new orders and their shift closes. Orders in hand need to be reassigned.',
        'unblock' => 'The courier can take orders again.',
        'remove' => 'Removes the courier role. The customer account and cash history are kept; they can be added again.',
        'vehicle' => 'The courier\'s vehicle. Shown in reports.',
        'rate' => 'Pay credited to the courier for each successful delivery (UZS). Counted when the cashier closes the order.',
    ],
    'order' => [
        'assign' => 'Gives the order to the selected courier on shift and notifies them. The number in brackets is the orders they hold.',
        'reassign_reason' => 'A reason is required when changing the courier: it is written to the order log.',
        'unassign' => 'Removes the courier. The order returns to "Ready" and the courier is notified.',
        'unassign_reason' => 'The reason is written to the order log.',
    ],
    'user' => [
        'role' => 'User rights: admin manages everything, moderator manages content, operator manages orders, customer only shops.',
        'active' => 'When off, the user cannot sign in. Their data is kept.',
    ],
    'cashier' => [
        'confirm' => 'Confirms that you received the courier\'s money and closes the order. This cannot be undone.',
    ],
    'settings' => [
        'locale' => 'The default language for the website, admin panel, Mini App, bot and API. If a user picked another language, theirs is used.',
    ],
    'link' => [
        'merge' => 'Merges two accounts into one: orders, cart, favorites and chats move to one. This cannot be undone.',
    ],
];
