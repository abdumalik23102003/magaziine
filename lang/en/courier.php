<?php

return [
    'app' => [
        'title' => 'Courier',
        'hello' => 'Hello, :name!',
        'intro' => 'Start your shift and take orders from the open list.',
    ],
    'nav' => [
        'open' => 'Open',
        'mine' => 'Mine',
        'done' => 'Done',
    ],
    'denied' => [
        'not_courier' => 'This section is for couriers only. Ask the administrator for an invite link to become a courier.',
        'blocked' => 'Your courier profile is blocked. Contact the administrator.',
    ],
    'shift' => [
        'off' => 'Shift closed',
        'on' => 'On shift',
        'paused_label' => 'Paused',
        'since' => 'since :time',
        'start' => 'Start shift',
        'pause' => 'Pause',
        'resume' => 'Resume',
        'end' => 'End',
        'end_confirm' => 'End your shift?',
        'started' => 'Shift started.',
        'paused' => 'You are paused: you cannot take new orders.',
        'resumed' => 'Shift resumed.',
        'summary_title' => 'Shift summary',
        'summary_time' => 'Time',
        'summary_orders' => 'Orders delivered',
        'summary_collected' => 'Cash collected',
        'summary_hand_over' => 'To hand over at the cashier',
    ],
    'error' => [
        'blocked' => 'Your courier profile is blocked.',
        'shift_on' => 'The shift has already started.',
        'not_on_shift' => 'Start your shift first.',
        'orders_in_hand' => 'You have :count unfinished orders. Deliver or return them first.',
    ],
];
