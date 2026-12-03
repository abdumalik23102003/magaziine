<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Apartment = alohida ishlaydigan nuqta/filial (TZ 2.2). */
class Apartment extends Model
{
    use HasFactory;

    public const MAIN_SLUG = 'asosiy';

    protected $fillable = ['name', 'slug', 'address', 'lat', 'lng', 'radius_km', 'is_active', 'timezone', 'phone'];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'radius_km' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** "Asosiy apartment": eski ma'lumot va aniqlab bo'lmagan holatlar uchun zaxira nuqta. */
    public static function main(): ?self
    {
        return static::query()->where('slug', self::MAIN_SLUG)->first()
            ?? static::query()->orderBy('id')->first();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function couriers(): HasMany
    {
        return $this->hasMany(Courier::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Biriktirilgan xodimlar (admin, moderator, operator). */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'apartment_user')->withTimestamps();
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'apartment_product')->withPivot(['stock', 'price'])->withTimestamps();
    }
}
