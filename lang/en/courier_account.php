<?php

return [
    'title' => 'Account',
    'debt' => 'Owed to the cashier',
    'debt_hint' => 'Cash you still have to hand over',
    'balance' => 'Pay due',
    'today' => 'Earned today',
    'history' => 'Recent entries',
    'empty' => 'No entries yet.',
    'type' => [
        'collect' => 'Cash collected',
        'handover' => 'Handed to the cashier',
        'earning' => 'Delivery fee',
        'bonus' => 'Bonus',
        'penalty' => 'Penalty',
        'payout' => 'Pay paid out',
        'adjustment' => 'Adjustment',
    ],
    'error' => [
        'amount_zero' => 'The amount must not be 0.',
        'note_required' => 'Please give a reason.',
        'payout_too_big' => 'The payout is larger than the pay balance (balance: :balance).',
        'forbidden' => 'You are not allowed to do this.',
        'not_confirmable' => 'The order cannot be confirmed: it must be delivered and the cash collected.',
        'shift_open' => 'The shift is not closed yet.',
        'shift_settled' => 'This shift has already been settled.',
        'difference_note' => 'The amounts do not match: please give a reason for the difference.',
        'amount_negative' => 'The amount must not be negative.',
    ],
];
