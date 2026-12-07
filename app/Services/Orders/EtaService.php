<?php

namespace App\Services\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Services\Routing\RoutingService;
use App\Services\Telegram\TelegramNotifier;
use App\Support\CourierState;
use App\Support\LocalDay;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Taxminiy yetib borish vaqti (orders.eta_at). Me'yorlar config/courier.php da. */
class EtaService
{
    public function __construct(private AuditLogger $audit) {}

    /** Hozirgi holat uchun hisob; kuryer qo'lida bo'lmagan buyurtmada null. */
    public function estimate(Order $order): ?CarbonInterface
    {
        $rules = (array) config('courier.eta');
        $rule = $rules[(string) $order->delivery_method] ?? $rules['default'] ?? [];

        return match ($order->status) {
            OrderStatus::Assigned => $this->notBeforeSlot($this->assignedEta($order, $rule), $order, $rule),
            OrderStatus::OnTheWay => $this->notBeforeSlot($this->onTheWayEta($order, $rule), $order, $rule),
            OrderStatus::Arrived => now(),
            default => null,
        };
    }

    /** Saqlashdan oldin chaqiriladi (OrderEtaObserver): holat, kuryer yoki usul o'zgarsa ETA yangilanadi. */
    public function refresh(Order $order): void
    {
        if ($order->isDirty('status')) {
            if (in_array($order->status, CourierState::activeOrderStatuses(), true)) {
                if ($order->status === OrderStatus::Assigned && $order->assigned_at === null) {
                    $order->assigned_at = now();
                }

                $order->eta_at = $this->estimate($order);
            } elseif (! in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                $order->eta_at = null;
            }

            return;
        }

        if ($order->isDirty(['assigned_at', 'courier_id', 'delivery_method'])
            && in_array($order->status, [OrderStatus::Assigned, OrderStatus::OnTheWay], true)) {
            $order->eta_at = $this->estimate($order);
        }
    }

    /** Xodim ETA ni qo'lda belgilaydi: hozirdan $minutes daqiqa keyin. Mijozga xabar boradi. */
    public function set(Order $order, int $minutes, User $actor, ?string $reason): Order
    {
        if (! $actor->can('assignCourier', Order::class)) {
            throw new AuthorizationException(__('Only staff can change the arrival time.'));
        }

        $reason = Str::limit(Str::squish((string) $reason), 200, '');

        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => __('Sababni yozing.')]);
        }

        if ($minutes < 1 || $minutes > 1440) {
            throw ValidationException::withMessages(['minutes' => __("Daqiqa 1 dan 1440 gacha bo'lishi kerak.")]);
        }

        DB::transaction(function () use ($order, $minutes, $actor, $reason): void {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status->isFinal() || $locked->status === OrderStatus::Delivered) {
                throw ValidationException::withMessages(['order' => __('Yetkazilgan yoki yopilgan buyurtmada vaqt o\'zgarmaydi.')]);
            }

            $old = $locked->eta_at?->toDateTimeString();
            $locked->update(['eta_at' => now()->addMinutes($minutes)]);

            $this->audit->record('order.eta_changed', $locked, ['eta_at' => $old], [
                'eta_at' => $locked->eta_at->toDateTimeString(),
                'reason' => $reason,
            ], $actor);
        });

        $order->refresh();

        try {
            app(TelegramNotifier::class)->etaChanged($order->load('user'));
        } catch (Throwable $e) {
            Log::warning('ETA notice failed: '.$e::class);
        }

        return $order;
    }

    /**
     * Kuryer biriktirilganda: yo'l ma'lumoti bo'lsa tayyorlash + punkt -> mijoz yo'li, bo'lmasa eski me'yor.
     *
     * @param  array<string, mixed>  $rule
     */
    private function assignedEta(Order $order, array $rule): CarbonInterface
    {
        $base = ($order->assigned_at ?? now())->copy();
        $route = (int) $order->route_duration_s;

        if ($route > 0) {
            return $base->addMinutes((int) config('courier.route_eta.prep_minutes', 10) + (int) ceil($route / 60));
        }

        return $base->addMinutes((int) ($rule['minutes'] ?? 60));
    }

    /**
     * Yo'lga chiqqanda: kuryerning yangi joyi bo'lsa kuryer -> mijoz yo'li, bo'lmasa buyurtmadagi yo'l vaqti, bo'lmasa eski me'yor.
     * Yo'l ma'lumoti bo'lmagan (geo orqali kelmagan) buyurtmalarda eski me'yor saqlanadi.
     *
     * @param  array<string, mixed>  $rule
     */
    private function onTheWayEta(Order $order, array $rule): CarbonInterface
    {
        $route = (int) $order->route_duration_s;

        if ($route <= 0) {
            return now()->addMinutes((int) ($rule['on_the_way'] ?? 40));
        }

        $courier = $order->courier;
        $fresh = (int) config('courier.route_eta.location_fresh_minutes', 10);

        if ($courier !== null && $order->hasLocation()
            && $courier->last_lat !== null && $courier->last_lng !== null
            && $courier->location_at !== null && $courier->location_at->gte(now()->subMinutes($fresh))) {
            try {
                $result = app(RoutingService::class)->route(
                    (float) $courier->last_lat,
                    (float) $courier->last_lng,
                    (float) $order->delivery_lat,
                    (float) $order->delivery_lng,
                );

                return now()->addMinutes($result->minutes());
            } catch (Throwable) {
                // zaxira: buyurtmadagi yo'l vaqti
            }
        }

        return now()->addMinutes((int) ceil($route / 60));
    }

    /**
     * Vaqt oralig'i tanlangan yetkazishda (kechki, ertalabki) oraliqdan oldingi vaqt va'da qilinmaydi.
     *
     * @param  array<string, mixed>  $rule
     */
    private function notBeforeSlot(CarbonInterface $eta, Order $order, array $rule): CarbonInterface
    {
        if (empty($rule['slot'])) {
            return $eta;
        }

        $slot = ($order->created_at ?? now())->copy()
            ->setTimezone(LocalDay::timezoneFor($order->apartment_id))
            ->addDays((int) ($rule['day'] ?? 0))
            ->setTimeFromTimeString((string) $rule['slot'])
            ->setTimezone((string) config('app.timezone'));

        return $slot->greaterThan($eta) ? $slot : $eta;
    }
}
