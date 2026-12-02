<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use App\Policies\Concerns\AdminOnlyByDefault;

/** Buyurtmalar: admin, moderator, operator (ko'rish va tahrir). Pulni tasdiqlash faqat admin va moderator. */
class OrderPolicy
{
    use AdminOnlyByDefault;

    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    public function view(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    public function update(User $user, Order $order): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }

    /** Kassada summani tasdiqlash: faqat admin va moderator (operator pulni tasdiqlamaydi). */
    public function confirmPayment(User $user, ?Order $order = null): bool
    {
        return $user->hasRole(UserRole::Moderator);
    }

    /** Kuryer biriktirish va almashtirish: admin, moderator, operator. */
    public function assignCourier(User $user): bool
    {
        return $user->hasRole(UserRole::Moderator, UserRole::Operator);
    }
}
