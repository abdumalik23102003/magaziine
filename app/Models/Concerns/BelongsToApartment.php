<?php

namespace App\Models\Concerns;

use App\Models\Apartment;
use App\Models\Scopes\ApartmentScope;
use App\Services\Apartments\ApartmentContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** apartment_id + ApartmentScope; yangi yozuv nuqtasi berilmasa joriy nuqta (yoki Asosiy) olinadi. */
trait BelongsToApartment
{
    public static function bootBelongsToApartment(): void
    {
        static::addGlobalScope(new ApartmentScope);

        static::creating(function ($model): void {
            if (empty($model->apartment_id)) {
                $model->apartment_id = app(ApartmentContext::class)->current()?->id;
            }
        });
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }
}
