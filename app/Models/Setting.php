<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Sayt sozlamalari (kalit/qiymat). O'qish va yozish faqat App\Support\Settings orqali. */
class Setting extends Model
{
    protected $fillable = ['key', 'value'];
}
