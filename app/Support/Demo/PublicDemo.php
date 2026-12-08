<?php

namespace App\Support\Demo;

use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Internetga ochiq demo (DEMO_PUBLIC=true): hamma bir xil demo hisoblar bilan kiradi,
 * shuning uchun ularning kirish ma'lumotlari (email, parol, rol, faollik) o'zgarmaydi va hisoblar o'chirilmaydi.
 * Productionda hech qachon yoqilmaydi.
 */
final class PublicDemo
{
    /** Demo hisobda o'zgartirib bo'lmaydigan ustunlar: o'zgarsa, keyingi mehmon kira olmay qoladi. */
    private const LOCKED_ATTRIBUTES = ['email', 'password', 'role', 'is_active'];

    public static function enabled(): bool
    {
        return (bool) config('demo.public') && ! app()->isProduction();
    }

    public static function isDemoAccount(?string $email): bool
    {
        return $email !== null && str_ends_with(mb_strtolower($email), '@'.config('demo.account_domain'));
    }

    /**
     * Login sahifasida ko'rsatiladigan hisoblar.
     *
     * @return array<int, array{role: string, email: string, path: string}>
     */
    public static function loginAccounts(): array
    {
        $domain = config('demo.account_domain');

        return [
            ['role' => 'admin', 'email' => "admin@{$domain}", 'path' => '/admin'],
            ['role' => 'operator', 'email' => "operator1@{$domain}", 'path' => '/admin/cashier'],
            ['role' => 'partner', 'email' => "partner@{$domain}", 'path' => '/partner'],
            ['role' => 'courier', 'email' => "courier1@{$domain}", 'path' => '/courier'],
            ['role' => 'customer', 'email' => "customer1@{$domain}", 'path' => '/'],
        ];
    }

    public static function password(): string
    {
        return 'password';
    }

    /** User::updating dan chaqiriladi. */
    public static function guardUpdate(User $user): void
    {
        if (! self::enabled() || ! self::isDemoAccount($user->getOriginal('email'))) {
            return;
        }

        $changed = array_values(array_intersect(self::LOCKED_ATTRIBUTES, array_keys($user->getDirty())));

        if ($changed !== []) {
            throw ValidationException::withMessages(array_fill_keys($changed, __('demo.locked')));
        }
    }

    /** User::deleting dan chaqiriladi. */
    public static function guardDelete(User $user): void
    {
        if (self::enabled() && self::isDemoAccount($user->getOriginal('email'))) {
            throw ValidationException::withMessages(['email' => __('demo.locked')]);
        }
    }
}
