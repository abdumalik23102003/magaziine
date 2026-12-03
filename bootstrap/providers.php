<?php

use App\Providers\AppServiceProvider;
use App\Providers\GeoServiceProvider;
use App\Providers\Filament\AdminPanelProvider;
use App\Providers\Filament\PartnerPanelProvider;
use App\Providers\PlatformServiceProvider;
use App\Providers\TelegramBotServiceProvider;

return [
    AppServiceProvider::class,
    GeoServiceProvider::class,
    PlatformServiceProvider::class,
    AdminPanelProvider::class,
    PartnerPanelProvider::class,
    TelegramBotServiceProvider::class,
];
