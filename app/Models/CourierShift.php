<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuryer smenasi: boshlanishi, tugashi va kassa hisobi (4 va 7-fazalarda to'ldiriladi). */
class CourierShift extends Model
{
    protected $attributes = [
        'orders_count' => 0,
    ];

    protected $fillable = [
        'courier_id',
        'started_at',
        'ended_at',
        'orders_count',
        'cash_collected',
        'cash_handed',
        'difference',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'orders_count' => 'integer',
            'cash_collected' => 'decimal:2',
            'cash_handed' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }
}
