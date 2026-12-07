<?php

namespace App\Models\Scopes;

use App\Services\Apartments\ApartmentContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Admin hamma nuqtani ko'radi; moderator/operator faqat biriktirilgan nuqtalarni (nuqtasi yo'q yozuvlar ham ko'rinadi: zaxira). */
class ApartmentScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $ids = app(ApartmentContext::class)->restrictedIds();
        if ($ids === null) {
            return;
        }

        $column = $model->qualifyColumn('apartment_id');
        $builder->where(fn (Builder $q) => $q->whereIn($column, $ids)->orWhereNull($column));
    }
}
