<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Telegram\TelegramNotifier;
use App\Support\CourierState;
use Illuminate\Support\Facades\Cache;

/**
 * Kuryerning Telegramdan ulashgan lokatsiyasi. Faqat oxirgi nuqta saqlanadi.
 * Mijoz uni buyurtmasi yo'lda (on_the_way, arrived) bo'lganda va nuqta yangi bo'lsagina ko'radi.
 */
class CourierLocationService
{
    private const VISIBLE = [OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private TelegramNotifier $notifier) {}

    /**
     * @param  array<string, mixed>  $location  Telegram "location" obyekti
     * @param  bool  $edited  jonli lokatsiya yangilanishi (edited_message)
     * @return bool xabar smenadagi faol kuryerniki bo'lsa true
     */
    public function receive(int $telegramId, array $location, bool $edited = false): bool
    {
        $courier = $this->courierFor($telegramId);

        if ($courier === null) {
            return false;
        }

        $live = (int) ($location['live_period'] ?? 0) > 0;

        // Jonli ulashish to'xtatildi: oxirgi nuqta o'chiriladi.
        if ($edited && ! $live) {
            $courier->forceFill(['last_lat' => null, 'last_lng' => null, 'location_at' => null])->save();

            return true;
        }

        $lat = $location['latitude'] ?? null;
        $lng = $location['longitude'] ?? null;

        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return false;
        }

        $courier->forceFill([
            'last_lat' => round((float) $lat, 7),
            'last_lng' => round((float) $lng, 7),
            'location_at' => now(),
        ])->save();

        if ($live) {
            $this->tellCustomers($courier);
        }

        return true;
    }

    /** Mijozga ko'rsatiladigan xarita havolasi; ko'rsatib bo'lmasa null. */
    public function urlFor(Order $order): ?string
    {
        if ($order->courier_id === null || ! in_array($order->status, self::VISIBLE, true)) {
            return null;
        }

        $courier = Courier::query()->find($order->courier_id);
        $fresh = now()->subMinutes(max(1, (int) config('courier.location_fresh_minutes', 15)));

        if ($courier === null || ! $courier->on_shift || $courier->last_lat === null || $courier->last_lng === null
            || $courier->location_at === null || $courier->location_at->lt($fresh)) {
            return null;
        }

        return sprintf('https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=16/%1$s/%2$s', $courier->last_lat, $courier->last_lng);
    }

    private function courierFor(int $telegramId): ?Courier
    {
        $user = User::query()->where('telegram_id', $telegramId)->where('is_active', true)->first();
        $courier = $user?->courier()->first();

        return $courier !== null && CourierState::isActive($courier) && $courier->on_shift ? $courier : null;
    }

    /** Har buyurtma uchun mijozga bir marta: "kuryer joylashuvini ulashmoqda". */
    private function tellCustomers(Courier $courier): void
    {
        $orders = Order::query()
            ->with('user')
            ->where('courier_id', $courier->id)
            ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, self::VISIBLE))
            ->get();

        foreach ($orders as $order) {
            $user = $order->user;
            $url = $this->urlFor($order);

            if (! $user || ! $user->telegram_notifications || $url === null
                || ! Cache::add('courier-location-told:'.$order->id, true, now()->addDay())) {
                continue;
            }

            $locale = $this->notifier->locale($user);

            $this->notifier->send($user, (string) __('notify.courier_location', ['number' => $order->number], $locale), [
                'inline_keyboard' => [[['text' => (string) __('timeline.where', [], $locale), 'url' => $url]]],
            ]);
        }
    }
}
