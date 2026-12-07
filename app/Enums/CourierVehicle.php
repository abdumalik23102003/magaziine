<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kuryer transporti (yo'q = piyoda). */
enum CourierVehicle: string implements HasLabel
{
    case None = 'none';
    case Bike = 'bike';
    case Moto = 'moto';
    case Car = 'car';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => __("Yo'q (piyoda)"),
            self::Bike => __('Velosiped'),
            self::Moto => __('Moto'),
            self::Car => __('Mashina'),
        };
    }
}
