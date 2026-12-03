<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * pending -> confirmed -> preparing -> ready -> assigned -> on_the_way -> arrived -> delivered -> completed
 * Yo'ldan oldin istalgan bosqichdan cancelled, yo'lda failed (yetkazilmadi).
 * delivered = kuryer topshirdi, completed = pul kassada tasdiqlandi.
 */
enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Assigned = 'assigned';
    case OnTheWay = 'on_the_way';
    case Arrived = 'arrived';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    /** Eski nomlar: mavjud kod va testlar buzilmasin. */
    public const Processing = self::Preparing;

    public const Shipped = self::OnTheWay;

    public function label(): string
    {
        return (string) __('status.'.$this->value);
    }

    /** Bot uchun belgi (rang o'rnida): Telegramda CSS yo'q. */
    public function icon(): string
    {
        return match ($this) {
            self::Pending => '🕒',
            self::Confirmed => '✅',
            self::Preparing => '👨‍🍳',
            self::Ready => '📦',
            self::Assigned => '🛵',
            self::OnTheWay => '🚚',
            self::Arrived => '📍',
            self::Delivered, self::Completed => '✅',
            self::Cancelled => '❌',
            self::Failed => '⚠️',
        };
    }

    /** Eski ingliz nomlari: faqat ma'lumot uchun, yagona manba status.php (lang papkasida). */
    private function legacyLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Assigned => 'Courier assigned',
            self::OnTheWay => 'On the way',
            self::Arrived => 'Arrived',
            self::Delivered => 'Delivered',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::Failed => 'Not delivered',
        };
    }

    public function getLabel(): string
    {
        return $this->label();
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending, self::Arrived => 'warning',
            self::Confirmed, self::Preparing, self::Ready => 'info',
            self::Ready, self::Assigned, self::OnTheWay => 'primary',
            self::Delivered, self::Completed => 'success',
            self::Cancelled, self::Failed => 'danger',
        };
    }

    /** Storefront (Tailwind) uchun nishon ranglari. */
    public function badgeClass(): string
    {
        return match ($this) {
            self::Pending => 'bg-amber-400/10 text-amber-300 border-amber-300/30',
            self::Confirmed => 'bg-sky-400/10 text-sky-300 border-sky-300/30',
            self::Preparing => 'bg-cyan-400/10 text-cyan-300 border-cyan-300/30',
            self::Ready => 'bg-teal-400/10 text-teal-300 border-teal-300/30',
            self::Assigned => 'bg-indigo-400/10 text-indigo-300 border-indigo-300/30',
            self::OnTheWay => 'bg-violet-400/10 text-violet-300 border-violet-300/30',
            self::Arrived => 'bg-orange-400/10 text-orange-300 border-orange-300/30',
            self::Delivered, self::Completed => 'bg-primary/10 text-primary border-primary/30',
            self::Cancelled => 'bg-red-500/10 text-red-300 border-red-400/30',
            self::Failed => 'bg-rose-500/10 text-rose-300 border-rose-400/30',
        };
    }

    /** Yakuniy holat: undan keyin hech narsa o'zgarmaydi. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled], true);
    }

    /** Mijoz buyurtmani kuryer olguncha o'zgartira va bekor qila oladi. */
    public function isCustomerEditable(): bool
    {
        return in_array($this, [self::Pending, self::Confirmed, self::Preparing, self::Ready, self::Assigned], true);
    }

    /** Mijozga ko'rinadigan 4 bosqich: 0 qabul, 1 tayyorlanmoqda, 2 yo'lda, 3 yetkazildi. Bekor/failed uchun null. */
    public function step(): ?int
    {
        return match ($this) {
            self::Pending, self::Confirmed => 0,
            self::Preparing, self::Ready, self::Assigned => 1,
            self::OnTheWay, self::Arrived => 2,
            self::Delivered, self::Completed => 3,
            self::Cancelled, self::Failed => null,
        };
    }
}
