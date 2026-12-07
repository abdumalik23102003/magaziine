<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Kuryer holati: bloklangan kuryer smena boshlay olmaydi va buyurtma ola olmaydi. */
enum CourierStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Blocked = 'blocked';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => __('Faol'),
            self::Blocked => __('Bloklangan'),
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Blocked => 'danger',
        };
    }
}
