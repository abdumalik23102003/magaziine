<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToApartment;
use App\Support\MapLink;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Order extends Model
{
    use BelongsToApartment;

    /** Tuzilmali yetkazish maydonlari (OrderService::place faqat shularni qabul qiladi). */
    public const DELIVERY_FIELDS = [
        'delivery_lat', 'delivery_lng', 'delivery_country', 'delivery_country_code', 'delivery_region',
        'delivery_city', 'delivery_district', 'delivery_street', 'delivery_house_number', 'delivery_postcode',
        'delivery_apartment', 'delivery_entrance', 'delivery_floor',
    ];

    protected $fillable = [
        'user_id',
        'customer_name',
        'status',
        'subtotal',
        'tax',
        'delivery_fee',
        'total_price',
        'delivery_method',
        'payment_method',
        'phone',
        'address',
        'note',
        'courier_id',
        'assigned_at',
        'eta_at',
        'cash_due',
        'payment_status',
        'collected_amount',
        'collected_at',
        'confirmed_by',
        'confirmed_at',
        'delivery_code',
        'failed_reason',
        'courier_note',
        'apartment_id',
        'route_distance_m',
        'route_duration_s',
        'route_source',
        ...self::DELIVERY_FIELDS,
    ];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'subtotal' => 'decimal:2',
            'tax' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_price' => 'decimal:2',
            'delivery_lat' => 'decimal:7',
            'delivery_lng' => 'decimal:7',
            'cash_due' => 'decimal:2',
            'collected_amount' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'assigned_at' => 'datetime',
            'eta_at' => 'datetime',
            'collected_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Buyurtmani yetkazadigan kuryer (biriktirilmaguncha null). */
    public function courierTransactions(): HasMany
    {
        return $this->hasMany(CourierTransaction::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    /** Kassada summani tasdiqlagan xodim. */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** Holatlar tarixi, eskisidan yangisiga. */
    public function statusLogs(): HasMany
    {
        return $this->hasMany(OrderStatusLog::class)->orderBy('created_at')->orderBy('id');
    }

    /** Tarkib va ma'lumot o'zgarishlari tarixi, eskisidan yangisiga. */
    public function editLogs(): HasMany
    {
        return $this->hasMany(OrderEditLog::class)->orderBy('created_at')->orderBy('id');
    }

    /** "FM-00042" */
    protected function number(): Attribute
    {
        return Attribute::get(fn () => 'FM-'.str_pad((string) $this->getKey(), 5, '0', STR_PAD_LEFT));
    }

    public function hasLocation(): bool
    {
        return $this->delivery_lat !== null && $this->delivery_lng !== null;
    }

    /** Kuryer/operator/mijoz uchun Yandex Xarita havolasi (pin). */
    protected function mapUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => MapLink::point($this->delivery_lat, $this->delivery_lng));
    }

    public function isCancellableByCustomer(): bool
    {
        return $this->status->isCustomerEditable();
    }

    /** Buyurtmani bekor qiladi va ombordagi qoldiqni qaytaradi (ikki marta ishlamaydi). */
    public function cancel(): void
    {
        DB::transaction(function (): void {
            $order = static::query()->whereKey($this->getKey())->lockForUpdate()->first();

            if (! $order || in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Completed, OrderStatus::Delivered], true)) {
                return;
            }

            foreach ($order->items()->get() as $item) {
                if ($item->product_variant_id) {
                    ProductVariant::query()
                        ->whereKey($item->product_variant_id)
                        ->increment('stock', (float) $item->quantity);
                }
            }

            $order->update(['status' => OrderStatus::Cancelled]);
        });

        $this->refresh();
    }
}
