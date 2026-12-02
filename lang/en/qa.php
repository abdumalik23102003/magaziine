<?php

return [
    'banner' => 'TEST MODE: as :name (:role)',
    'exit' => 'Exit',
    'role' => ['customer' => 'customer', 'courier' => 'courier'],
    'error' => [
        'disabled' => 'Test mode is off.',
        'admin_only' => 'Test mode is for admins only.',
        'bad_role' => 'Invalid role.',
        'target_not_allowed' => 'Only customer (or courier) accounts can be impersonated.',
        'not_courier' => 'This person is not a courier.',
        'link_invalid' => 'The link has expired or was already used.',
    ],
];
