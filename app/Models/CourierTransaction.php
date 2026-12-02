<?php

namespace App\Models;

use App\Enums\CourierTransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuryer kassa kitobi: o'zgarmas yozuvlar. Balans va qarz shu jadvaldan yig'indi sifatida hisoblanadi. */
class CourierTransaction extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'courier_id',
        'shift_id',
        'order_id',
        'type',
        'amount',
        'note',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'type' => CourierTransactionType::class,
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class)->withTrashed();
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(CourierShift::class, 'shift_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
