<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TelegramSession extends Model
{
    protected $fillable = ['user_id', 'state'];

    protected function casts(): array
    {
        return ['state' => 'array'];
    }
}
