<?php

namespace App\Models;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Models\Concerns\BelongsToApartment;
use Database\Factories\CourierFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Kuryer profili. Hisob (users) mijoz bo'lib qoladi, shuning uchun kuryer ham buyurtma bera oladi. */
class Courier extends Model
{
    use BelongsToApartment;

    /** @use HasFactory<CourierFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'phone',
        'vehicle',
        'status',
        'on_shift',
        'on_pause',
        'shift_started_at',
        'delivery_rate',
        'added_by',
    ];

    protected $attributes = [
        'vehicle' => 'none',
        'status' => 'active',
        'on_shift' => false,
        'on_pause' => false,
        'delivery_rate' => 0,
    ];

    protected function casts(): array
    {
        return [
            'vehicle' => CourierVehicle::class,
            'status' => CourierStatus::class,
            'on_shift' => 'boolean',
            'on_pause' => 'boolean',
            'shift_started_at' => 'datetime',
            'delivery_rate' => 'decimal:2',
            'last_lat' => 'decimal:7',
            'last_lng' => 'decimal:7',
            'location_at' => 'datetime',
        ];
    }

    /** Kuryer shu punktdagi buyurtmaga xizmat qila oladimi (punkti yo'q kuryer yoki buyurtma hamma joyga mos). */
    public function servesApartment(?int $apartmentId): bool
    {
        return $this->apartment_id === null || $apartmentId === null || (int) $this->apartment_id === (int) $apartmentId;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Kuryerni qo'shgan xodim. */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CourierShift::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isActive(): bool
    {
        return $this->status === CourierStatus::Active;
    }

    /** Hozir ochiq smena (bo'lmasa null). */
    public function openShift(): ?CourierShift
    {
        return $this->shifts()->whereNull('ended_at')->latest('started_at')->first();
    }

    /** @param  Builder<Courier>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', CourierStatus::Active->value);
    }
}
