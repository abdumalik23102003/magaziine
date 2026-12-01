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
            self::None => "Yo'q (piyoda)",
            self::Bike => 'Velosiped',
            self::Moto => 'Moto',
            self::Car => 'Mashina',
        };
    }
}
