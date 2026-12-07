<?php

namespace Database\Seeders\Demo\Concerns;

use App\Support\Settings;

/** Demo matnlari [uz, ru, en] tartibida; tanlangan interfeys tilidagisi olinadi. */
trait PicksLocale
{
    private const LOCALE_INDEX = ['uz' => 0, 'ru' => 1, 'en' => 2];

    /**
     * @param  list<string>  $texts  [uz, ru, en]
     */
    protected function pick(array $texts): string
    {
        return $texts[self::LOCALE_INDEX[Settings::locale()] ?? 2];
    }

    /**
     * @param  list<string>  $texts
     */
    protected function english(array $texts): string
    {
        return $texts[2];
    }
}
