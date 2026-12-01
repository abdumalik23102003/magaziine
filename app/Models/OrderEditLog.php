<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Buyurtma tarkibi yoki ma'lumoti o'zgarishi: kim, nima, eski/yangi qiymat. Faqat yoziladi. */
class OrderEditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['order_id', 'actor_id', 'actor_type', 'action', 'changes', 'reason'];

    protected function casts(): array
    {
        return ['changes' => 'array'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
