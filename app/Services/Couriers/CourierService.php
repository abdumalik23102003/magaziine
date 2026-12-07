<?php

namespace App\Services\Couriers;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Support\Money;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Kuryer profillari: qo'shish, tahrirlash, bloklash, olib tashlash. Hammasi tranzaksiya, lock va audit bilan. */
class CourierService
{
    /** Shu holatlardagi buyurtmasi bor kuryerni olib tashlab bo'lmaydi. */
    private const ACTIVE_ORDERS = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private AuditLogger $audit) {}

    /** Telefon raqami bo'yicha faol mijozni topadi (probel, tire va qavslar e'tiborga olinmaydi). */
    public function findCustomerByPhone(string $phone): User
    {
        $clean = $this->cleanPhone($phone);
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        $tail = substr($digits, -9);

        $matches = User::query()
            ->where('role', UserRole::Customer->value)
            ->where('is_active', true)
            ->whereNotNull('phone')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE ?", ['%'.$tail])
            ->limit(2)
            ->get();

        if ($matches->isEmpty()) {
            $this->fail('phone', __('No customer with this phone number.'));
        }

        if ($matches->count() > 1) {
            $this->fail('phone', __('Several customers share this phone number. Use the invite link instead.'));
        }

        return $matches->first();
    }

    public function add(
        User $user,
        string $phone,
        ?User $by = null,
        CourierVehicle $vehicle = CourierVehicle::None,
        string|int|float $rate = 0,
    ): Courier {
        $phone = $this->cleanPhone($phone);
        $rate = $this->rate($rate);

        return DB::transaction(function () use ($user, $phone, $by, $vehicle, $rate): Courier {
            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $account->is_active) {
                $this->fail('user', __('This account is disabled.'));
            }

            // Xodim va hamkor hisoblari kuryer bo'lmaydi: kuryer oddiy mijoz hisobida ishlaydi.
            if (! $account->hasRole(UserRole::Customer)) {
                $this->fail('user', __('Only customer accounts can become couriers.'));
            }

            $existing = Courier::withTrashed()->where('user_id', $account->id)->lockForUpdate()->first();

            if ($existing && ! $existing->trashed()) {
                $this->fail('user', __('This user is already a courier.'));
            }

            $attributes = [
                'phone' => $phone,
                'vehicle' => $vehicle,
                'status' => CourierStatus::Active,
                'on_shift' => false,
                'on_pause' => false,
                'shift_started_at' => null,
                'delivery_rate' => $rate,
                'added_by' => $by?->getKey(),
            ];

            if ($existing) {
                // Avval olib tashlangan kuryer qayta qo'shilsa, eski profil tiklanadi (kassa tarixi saqlanadi).
                $existing->restore();
                $existing->forceFill($attributes)->save();
                $courier = $existing;
            } else {
                $courier = new Courier(['user_id' => $account->id] + $attributes);
                $courier->save();
            }

            if (blank($account->phone)) {
                $account->forceFill(['phone' => $phone])->save();
            }

            $this->audit->record('courier.created', $courier, null, [
                'user_id' => $account->id,
                'vehicle' => $vehicle->value,
                'delivery_rate' => $rate,
                'restored' => $existing !== null,
            ], $by);

            return $courier;
        });
    }

    /**
     * Telefon, transport va yetkazish haqini yangilaydi. Faqat berilgan kalitlar o'zgaradi.
     *
     * @param  array<string, mixed>  $data  phone, vehicle, delivery_rate
     */
    public function update(Courier $courier, array $data, ?User $by = null): Courier
    {
        $changes = [];

        if (array_key_exists('phone', $data)) {
            $changes['phone'] = $this->cleanPhone((string) $data['phone']);
        }

        if (array_key_exists('vehicle', $data)) {
            $changes['vehicle'] = $data['vehicle'] instanceof CourierVehicle
                ? $data['vehicle']
                : (CourierVehicle::tryFrom((string) $data['vehicle']) ?? $this->fail('vehicle', __('Unknown vehicle.')));
        }

        if (array_key_exists('delivery_rate', $data)) {
            $changes['delivery_rate'] = $this->rate($data['delivery_rate']);
        }

        return DB::transaction(function () use ($courier, $changes, $by): Courier {
            $locked = $this->lock($courier);
            $old = [];
            $new = [];

            foreach ($changes as $field => $value) {
                $before = $this->scalar($locked->{$field});
                $after = $this->scalar($value);

                if ((string) $before !== (string) $after) {
                    $old[$field] = $before;
                    $new[$field] = $after;
                }
            }

            if ($new === []) {
                return $locked;
            }

            $locked->forceFill($changes)->save();
            $this->audit->record('courier.updated', $locked, $old, $new, $by);

            return $locked;
        });
    }

    /** Kuryerni bloklaydi: ochiq smena yopiladi, u yangi buyurtma ola olmaydi. Mavjud buyurtmalari qoladi. */
    public function block(Courier $courier, ?User $by = null): Courier
    {
        return DB::transaction(function () use ($courier, $by): Courier {
            $locked = $this->lock($courier);

            if ($locked->status === CourierStatus::Blocked) {
                return $locked;
            }

            $this->closeShifts($locked, $by);
            $locked->forceFill([
                'status' => CourierStatus::Blocked,
                'on_shift' => false,
                'on_pause' => false,
                'shift_started_at' => null,
            ])->save();

            $this->audit->record('courier.blocked', $locked, ['status' => 'active'], ['status' => 'blocked'], $by);

            return $locked;
        });
    }

    public function unblock(Courier $courier, ?User $by = null): Courier
    {
        return DB::transaction(function () use ($courier, $by): Courier {
            $locked = $this->lock($courier);

            if ($locked->status === CourierStatus::Active) {
                return $locked;
            }

            $locked->forceFill(['status' => CourierStatus::Active])->save();
            $this->audit->record('courier.unblocked', $locked, ['status' => 'blocked'], ['status' => 'active'], $by);

            return $locked;
        });
    }

    /** Kuryerlikdan olib tashlaydi (profil yashirin saqlanadi, mijoz hisobi o'zgarmaydi). */
    public function remove(Courier $courier, ?User $by = null): void
    {
        DB::transaction(function () use ($courier, $by): void {
            $locked = $this->lock($courier);

            $busy = Order::query()
                ->where('courier_id', $locked->id)
                ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, self::ACTIVE_ORDERS))
                ->exists();

            if ($busy) {
                $this->fail('courier', __('This courier has active orders. Reassign them first.'));
            }

            $this->closeShifts($locked, $by);
            $locked->forceFill(['on_shift' => false, 'on_pause' => false, 'shift_started_at' => null])->save();
            $locked->delete();

            $this->audit->record('courier.removed', $locked, ['user_id' => $locked->user_id], null, $by);
        });
    }

    /** Telefonni tozalaydi va tekshiradi: faqat raqam, +, qavs, tire va probel; 7-32 belgi. */
    public function cleanPhone(string $phone): string
    {
        $value = Str::squish($phone);

        if (mb_strlen($value) < 7 || mb_strlen($value) > 32 || ! preg_match('/^[0-9+()\-\s]+$/', $value)) {
            $this->fail('phone', __('Enter a valid phone number.'));
        }

        return $value;
    }

    private function rate(string|int|float|null $rate): string
    {
        if (! is_numeric($rate) || (float) $rate < 0 || (float) $rate > 999999999) {
            $this->fail('delivery_rate', __('The delivery rate must be a number from 0.'));
        }

        return Money::format(Money::cents($rate));
    }

    private function lock(Courier $courier): Courier
    {
        return Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();
    }

    private function closeShifts(Courier $courier, ?User $by): void
    {
        CourierShift::query()
            ->where('courier_id', $courier->id)
            ->whereNull('ended_at')
            ->update(['ended_at' => now(), 'closed_by' => $by?->getKey()]);
    }

    private function scalar(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
