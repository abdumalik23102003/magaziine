<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/** Sayt sozlamalari: bitta manba, keshlangan. Jadval hali yo'q bo'lsa (migratsiyadan oldin) standart qiymat qaytadi. */
final class Settings
{
    public const LOCALE = 'locale';

    private const CACHE_KEY = 'settings.all';

    public static function get(string $key, ?string $default = null): ?string
    {
        return self::all()[$key] ?? $default;
    }

    public static function set(string $key, ?string $value): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Interfeys tili: sozlamadagi qiymat, bo'lmasa config('app.default_locale').
     */
    public static function locale(): string
    {
        return self::supported(self::get(self::LOCALE)) ?? (string) config('app.default_locale');
    }

    /**
     * Qo'llab-quvvatlanadigan til kodi yoki null.
     */
    public static function supported(?string $locale): ?string
    {
        return $locale !== null && in_array($locale, (array) config('app.locales'), true) ? $locale : null;
    }

    /**
     * @return array<string, ?string>
     */
    private static function all(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn (): array => Schema::hasTable('settings')
                ? Setting::query()->pluck('value', 'key')->all()
                : []);
        } catch (Throwable) {
            return [];
        }
    }
}
