<?php

namespace App\Support;

use App\Models\User;

/**
 * Holatni kim va nega o'zgartirayotganini log yozuvchi observerga yetkazadi.
 * OrderStateMachine update dan oldin kontekstni o'rnatadi; to'g'ridan-to'g'ri update bo'lsa observer taxmin qiladi.
 */
final class OrderStatusContext
{
    /** @var array{actor: ?User, type: string, note: ?string}|null */
    private static ?array $current = null;

    public static function run(?User $actor, string $type, ?string $note, callable $callback): mixed
    {
        $previous = self::$current;
        self::$current = ['actor' => $actor, 'type' => $type, 'note' => $note];

        try {
            return $callback();
        } finally {
            self::$current = $previous;
        }
    }

    /** @return array{actor: ?User, type: string, note: ?string}|null */
    public static function current(): ?array
    {
        return self::$current;
    }
}
