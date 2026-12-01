<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Buyurtma holatining har bir o'zgarishi. Faqat yoziladi, tahrirlanmaydi. */
class OrderStatusLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'actor_id', 'actor_type', 'note'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function fromStatus(): ?OrderStatus
    {
        return $this->from_status === null ? null : OrderStatus::tryFrom($this->from_status);
    }

    public function toStatus(): ?OrderStatus
    {
        return OrderStatus::tryFrom($this->to_status);
    }
}
