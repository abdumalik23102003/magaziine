<?php

namespace App\Enums;

/**
 * Kuryer kassa kitobi yozuvi turi.
 * Naqd pul qarzi: collect (+), handover (-), adjustment (qo'lda, ishorali).
 * Daromad hisobi: earning (+), bonus (+), penalty (-), payout (-).
 */
enum CourierTransactionType: string
{
    case Collect = 'collect';
    case Handover = 'handover';
    case Earning = 'earning';
    case Bonus = 'bonus';
    case Penalty = 'penalty';
    case Payout = 'payout';
    case Adjustment = 'adjustment';

    public function affectsCash(): bool
    {
        return in_array($this, [self::Collect, self::Handover, self::Adjustment], true);
    }

    public function affectsEarnings(): bool
    {
        return ! $this->affectsCash();
    }

    /** 1: doim musbat, -1: doim manfiy, 0: ishorani foydalanuvchi beradi. */
    public function sign(): int
    {
        return match ($this) {
            self::Collect, self::Earning, self::Bonus => 1,
            self::Handover, self::Penalty, self::Payout => -1,
            self::Adjustment => 0,
        };
    }

    /** Qo'lda kiritiladigan yozuvlarda sabab majburiy. */
    public function requiresNote(): bool
    {
        return in_array($this, [self::Bonus, self::Penalty, self::Payout, self::Adjustment], true);
    }

    /** Buyurtmaga bog'liq va bir buyurtmada faqat bir marta yoziladigan turlar. */
    public function perOrder(): bool
    {
        return in_array($this, [self::Collect, self::Earning], true);
    }

    public function label(): string
    {
        return (string) __('courier_account.type.'.$this->value);
    }

    /** @return list<string> */
    public static function cashValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->affectsCash()),
        ));
    }

    /** @return list<string> */
    public static function earningValues(): array
    {
        return array_values(array_map(
            fn (self $type): string => $type->value,
            array_filter(self::cases(), fn (self $type): bool => $type->affectsEarnings()),
        ));
    }
}
