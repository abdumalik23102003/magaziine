<?php

/* First-run guide (PHASE U, TU.5): 3 steps. */
return [
    'next' => 'Next',
    'done' => 'Got it',
    'skip' => 'Skip',
    'reopen' => 'Guide',
    'step_of' => ':n / :total',
    'courier' => [
        'title' => 'Courier: 3 steps',
        1 => ['title' => 'Start your shift', 'text' => 'Open the shift with the button at the top. With the shift closed you cannot take orders.'],
        2 => ['title' => 'Take an order', 'text' => 'Pick an order in "Open" and tap "Take". The order amount is recorded as your cash on hand.'],
        3 => ['title' => 'One big button', 'text' => 'The big button at the bottom always shows the next step: On the way, Arrived, Cash collected. Hand the cash to the cashier.'],
    ],
    'cashier' => [
        'title' => 'Cashier: 3 steps',
        1 => ['title' => 'Watch the queue', 'text' => 'The screen is split by what needs doing. Each card has one coloured button: press it. Everything else is under "More actions".'],
        2 => ['title' => 'Prepare and assign a courier', 'text' => 'Accept the new order, and when it is ready assign a courier (or a courier takes it).'],
        3 => ['title' => 'Confirm the cash', 'text' => 'In "Waiting for cash" press "Cash received, confirm". Debts and shift handover live in their own section.'],
    ],
];
