<?php

namespace App\Observers;

use App\Models\Apartment;
use App\Models\User;

/** Xodim roli berilganda nuqtasi bo'lmasa Asosiy apartmentga biriktiriladi (admin istasa o'zgartiradi). */
class StaffApartmentObserver
{
    public function saved(User $user): void
    {
        if (! $user->isStaff() || $user->isAdmin()) {
            return;
        }
        if ($user->apartments()->exists()) {
            return;
        }

        $main = Apartment::main();
        if ($main) {
            $user->apartments()->syncWithoutDetaching([$main->id]);
        }
    }
}
