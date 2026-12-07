<?php

namespace App\Services\Couriers;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\User;
use App\Services\Routing\RoutingService;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramNotifier;
use App\Services\Telegram\TelegramUrls;
use App\Support\AfterResponse;
use App\Support\CourierState;
use App\Support\LocalDay;
use App\Support\MapLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;

/**
 * Kuryer lokatsiyasi: Telegramdan ulashilgan (jonli) yoki kuryer ilovasidan yuborilgan. Faqat oxirgi nuqta saqlanadi.
 * Mijoz uni buyurtmasi yo'lda (on_the_way, arrived) bo'lganda va nuqta yangi bo'lsagina kuzatuv sahifasida ko'radi.
 */
class CourierLocationService
{
    private const VISIBLE = [OrderStatus::OnTheWay, OrderStatus::Arrived];

    /** Mijozga kuzatuv havolasi yuborilganini belgilaydigan kesh kaliti (buyurtma id si qo'shiladi). */
    public const TOLD_KEY = 'courier-location-told:';

    /** Kuzatuv havolasi shuncha vaqt amal qiladi. */
    private const TRACK_LINK_HOURS = 24;

    public function __construct(private TelegramNotifier $notifier, private BotApi $api, private TelegramUrls $urls, private RoutingService $routing) {}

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

        if (! $this->store($courier, $location['latitude'] ?? null, $location['longitude'] ?? null)) {
            return false;
        }

        if ($live) {
            $this->tellCustomers($courier);
        }

        return true;
    }

    /** Kuryer ilovasidan kelgan nuqta (telefon GPS). Mijozga bir marta "kuryer yo'lda, kuzating" xabari boradi. */
    public function record(Courier $courier, mixed $lat, mixed $lng): bool
    {
        if (! $this->store($courier, $lat, $lng)) {
            return false;
        }

        $this->tellCustomers($courier);

        return true;
    }

    /** Mijozga ko'rsatiladigan kuzatuv havolasi; ko'rsatib bo'lmasa null. */
    public function urlFor(Order $order): ?string
    {
        $courier = $this->visibleCourier($order);

        if ($courier === null) {
            return null;
        }

        $path = URL::temporarySignedRoute('track.show', now()->addHours(self::TRACK_LINK_HOURS), ['order' => $order->id], absolute: false);
        $url = $this->urls->site().$path;

        // Telegram tugmasi faqat HTTPS qabul qiladi: lokal muhitda oddiy xarita nuqtasi.
        return $this->urls->isPublic($url) ? $url : MapLink::point($courier->last_lat, $courier->last_lng, 16);
    }

    /**
     * Kuzatuv sahifasi uchun: kuryer nuqtasi, mijoz nuqtasi va ETA. Ko'rsatib bo'lmasa courier null.
     *
     * route: kuryer -> mijoz yo'l masofasi va vaqti (30 soniya keshlanadi), nuqtalar bo'lmasa null.
     *
     * @return array{status: string, courier: ?array{lat: float, lng: float, at: string}, destination: ?array{lat: float, lng: float}, eta: ?string, route: ?array{distance_km: float, minutes: int, source: string}}
     */
    public function position(Order $order): array
    {
        $courier = $this->visibleCourier($order);

        return [
            'status' => $order->status->value,
            'courier' => $courier === null ? null : [
                'lat' => (float) $courier->last_lat,
                'lng' => (float) $courier->last_lng,
                'at' => $courier->location_at->toIso8601String(),
            ],
            'destination' => $order->hasLocation() ? ['lat' => (float) $order->delivery_lat, 'lng' => (float) $order->delivery_lng] : null,
            'eta' => $order->eta_at?->copy()->timezone(LocalDay::timezoneFor($order->apartment_id))->format('H:i'),
            'route' => $courier !== null && $order->hasLocation() ? $this->routeToCustomer($order, $courier) : null,
        ];
    }

    /**
     * @return array{distance_km: float, minutes: int, source: string}
     */
    private function routeToCustomer(Order $order, Courier $courier): array
    {
        $key = sprintf('courier-route:%d:%s:%s', $order->id, round((float) $courier->last_lat, 4), round((float) $courier->last_lng, 4));

        return Cache::remember($key, 30, function () use ($order, $courier): array {
            $route = $this->routing->route((float) $courier->last_lat, (float) $courier->last_lng, (float) $order->delivery_lat, (float) $order->delivery_lng, $courier->vehicle->value ?? null);

            return ['distance_km' => $route->km(), 'minutes' => $route->minutes(), 'source' => $route->source];
        });
    }

    /**
     * Maxfiylik (TL.5): yetkazib bo'lingan, smenasi tugagan yoki eskirgan nuqtalar o'chiriladi.
     *
     * @return int tozalangan kuryerlar soni
     */
    public function purgeStale(): int
    {
        $retention = now()->subDays(max(1, (int) config('courier.location_retention_days', 7)));

        return Courier::query()
            ->whereNotNull('location_at')
            ->where(fn ($query) => $query->where('on_shift', false)->orWhere('location_at', '<', $retention))
            ->update(['last_lat' => null, 'last_lng' => null, 'location_at' => null]);
    }

    /** Yo'lga chiqqan kuryerga kuniga bir marta: ilova yopiq bo'lsa ham kuzatish uchun jonli joylashuvni ulashing. */
    public function askForLiveLocation(Courier $courier): void
    {
        $user = $courier->user()->first();

        if ($user?->telegram_id === null || ! Cache::add('courier-live-ask:'.$courier->id.':'.now()->toDateString(), true, now()->endOfDay())) {
            return;
        }

        $this->api->sendMessage((int) $user->telegram_id, (string) __('courier_location.ask_live', [], $this->notifier->locale($user)));
    }

    private function store(Courier $courier, mixed $lat, mixed $lng): bool
    {
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return false;
        }

        $courier->forceFill([
            'last_lat' => round((float) $lat, 7),
            'last_lng' => round((float) $lng, 7),
            'location_at' => now(),
        ])->save();

        return true;
    }

    /** Buyurtma yo'lda, kuryer smenada va nuqtasi yangi bo'lsa kuryer; aks holda null. */
    private function visibleCourier(Order $order): ?Courier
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

        return $courier;
    }

    private function courierFor(int $telegramId): ?Courier
    {
        $user = User::query()->where('telegram_id', $telegramId)->where('is_active', true)->first();
        $courier = $user?->courier()->first();

        return $courier !== null && CourierState::isActive($courier) && $courier->on_shift ? $courier : null;
    }

    /** Har buyurtma uchun mijozga bir marta: "kuryer joylashuvini ulashmoqda" + kuzatuv tugmasi. */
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
                || ! Cache::add(self::TOLD_KEY.$order->id, true, now()->addDay())) {
                continue;
            }

            $locale = $this->notifier->locale($user);
            $text = (string) __('notify.courier_location', ['number' => $order->number], $locale);
            $markup = ['inline_keyboard' => [[['text' => (string) __('timeline.where', [], $locale), 'url' => $url]]]];

            AfterResponse::run(fn () => $this->notifier->send($user, $text, $markup), 'Courier location notice');
        }
    }
}
