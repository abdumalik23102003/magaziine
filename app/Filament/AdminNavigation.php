<?php

namespace App\Filament;

use App\Filament\Pages\Cashier;
use App\Filament\Pages\CourierAccounts;
use App\Filament\Pages\CourierReports;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\ModerationQueue;
use App\Filament\Pages\OperationsBoard;
use App\Filament\Pages\QaCenter;
use App\Filament\Pages\QaOrderConsole;
use App\Filament\Pages\SiteSettings;
use App\Filament\Pages\StaffTelegram;
use App\Filament\Pages\SupportInbox;
use App\Filament\Resources\Activities\ActivityResource;
use App\Filament\Resources\Apartments\ApartmentResource;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\CannedReplies\CannedReplyResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Couriers\CourierResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Posts\PostResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Units\UnitResource;
use App\Filament\Resources\Users\UserResource;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationGroup;

/**
 * Admin panel chap menyusi: ochiladigan (dropdown) guruhlar. Elementlar o'z ruxsatiga qarab o'zi yashirinadi
 * (rol ko'rmaydigan sahifa menyuda chiqmaydi), elementi qolmagan guruh ham chiqmaydi.
 */
final class AdminNavigation
{
    /**
     * Guruh nomi => [boshida yopiqmi, sinflar]. Kundalik ish (buyurtma, kuryer, mijoz) tepada ochiq,
     * kam ishlatiladiganlar pastda yopiq.
     *
     * @return array<string, array{0: bool, 1: list<class-string>}>
     */
    public static function layout(): array
    {
        return [
            'Buyurtmalar' => [false, [
                Cashier::class,
                OperationsBoard::class,
                OrderResource::class,
            ]],
            'Kuryerlar' => [false, [
                CourierResource::class,
                CourierAccounts::class,
                CourierReports::class,
            ]],
            'Mijozlar bilan ishlash' => [false, [
                SupportInbox::class,
                CannedReplyResource::class,
                ModerationQueue::class,
            ]],
            'Katalog' => [true, [
                ProductResource::class,
                CategoryResource::class,
                BrandResource::class,
                UnitResource::class,
            ]],
            'Kontent' => [true, [
                PostResource::class,
            ]],
            'Sozlamalar' => [true, [
                SiteSettings::class,
                ApartmentResource::class,
                StaffTelegram::class,
            ]],
            'Kirish boshqaruvi' => [true, [
                UserResource::class,
                ActivityResource::class,
            ]],
            // QA sahifalari faqat test rejimi yoqilganda ko'rinadi (Qa::enabled), ishlab chiqarishda guruh chiqmaydi.
            'Test rejimi (QA)' => [true, [
                QaCenter::class,
                QaOrderConsole::class,
            ]],
        ];
    }

    /** Maxsus menyu Filament ning odatiy tekshiruvini chetlab o'tadi: ruxsati yo'q sahifa va resurs bu yerda yashiriladi. */
    private static function visibleTo(string $class): bool
    {
        if (method_exists($class, 'shouldRegisterNavigation') && ! $class::shouldRegisterNavigation()) {
            return false;
        }

        if (method_exists($class, 'canAccess') && ! $class::canAccess()) {
            return false;
        }

        return true;
    }

    public static function build(NavigationBuilder $builder): NavigationBuilder
    {
        $groups = [];

        foreach (self::layout() as $label => [$collapsed, $classes]) {
            $items = [];

            foreach ($classes as $class) {
                if (class_exists($class) && self::visibleTo($class)) {
                    array_push($items, ...$class::getNavigationItems());
                }
            }

            if ($items !== []) {
                $groups[] = NavigationGroup::make(__($label))->items($items)->collapsible()->collapsed($collapsed);
            }
        }

        return $builder->items(Dashboard::getNavigationItems())->groups($groups);
    }
}
