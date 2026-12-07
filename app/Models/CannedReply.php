<?php

namespace App\Models;

use Database\Factories\CannedReplyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CannedReply extends Model
{
    /** @use HasFactory<CannedReplyFactory> */
    use HasFactory;

    public const LOCALES = ['uz', 'ru', 'en'];

    protected $fillable = ['title', 'body', 'locale'];

    /**
     * Mijoz tiliga mos javoblar birinchi, qolganlari keyin.
     *
     * @param  Builder<CannedReply>  $query
     */
    public function scopeOrderedForLocale(Builder $query, ?string $locale): void
    {
        $locale = in_array($locale, self::LOCALES, true) ? $locale : 'uz';

        $query->orderByRaw('case when locale = ? then 0 else 1 end', [$locale])->orderBy('title');
    }
}
