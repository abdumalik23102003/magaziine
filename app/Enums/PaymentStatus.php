<?php

namespace App\Enums;

/** Pul holati yetkazish holatidan alohida: kuryer oldi, kassir tasdiqladi. */
enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case Collected = 'collected';
    case Confirmed = 'confirmed';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::Collected => 'Collected by courier',
            self::Confirmed => 'Confirmed at the cashier',
        };
    }
}
