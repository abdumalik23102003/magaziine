<?php

use App\Models\SupportConversation;
use App\Models\User;
use App\Services\Apartments\ApartmentContext;
use Illuminate\Support\Facades\Broadcast;

/*
 * Jonli kanallar (Reverb). Avtorizatsiya: POST /broadcasting/auth (web sessiya).
 * Brauzerda: MagLive.private('orders.staff', { 'order.status': fn }).
 */

// Xodimlar (admin, moderator, operator): barcha buyurtma hodisalari.
Broadcast::channel('orders.staff', fn (User $user): bool => (bool) $user->is_active && $user->isStaff());

// Punkt bo'yicha buyurtmalar: admin hamma punkt, boshqa xodim faqat o'zi biriktirilgan punkt.
Broadcast::channel('apartment.{id}.orders', function (User $user, string $id): bool {
    if (! $user->is_active || ! $user->isStaff()) {
        return false;
    }

    return $user->isAdmin() || in_array((int) $id, app(ApartmentContext::class)->staffApartmentIds($user), true);
});

// Faol kuryerlar: ochiq (kuryersiz, tayyor) buyurtmalar ro'yxati.
Broadcast::channel('couriers.open', fn (User $user): bool => (bool) $user->is_active && $user->isCourier());

// Faqat o'sha kuryerning o'zi (courier.{couriers.id}).
Broadcast::channel('courier.{id}', function (User $user, string $id): bool {
    $courier = $user->courier;

    return (bool) $user->is_active && $courier !== null && $courier->isActive() && (int) $courier->id === (int) $id;
});

// Faqat mijozning o'zi (customer.{users.id}).
Broadcast::channel('customer.{id}', fn (User $user, string $id): bool => (bool) $user->is_active && (int) $user->id === (int) $id);

// Support: xodimlar umumiy kanali (inbox ro'yxati).
Broadcast::channel('support.staff', fn (User $user): bool => (bool) $user->is_active && $user->isStaff());

// Support: suhbat kanali. Xodimlar va suhbat egasi (mehmonlar sessiyasiz, ular poll qiladi).
Broadcast::channel('support.conversation.{id}', function (User $user, string $id): bool {
    if (! $user->is_active) {
        return false;
    }

    return $user->isStaff()
        || SupportConversation::query()->whereKey((int) $id)->where('user_id', $user->id)->exists();
});
