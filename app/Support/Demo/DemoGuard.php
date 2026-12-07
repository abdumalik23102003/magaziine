<?php

namespace App\Support\Demo;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Demo ma'lumot faqat himoyalanmagan local/test/QA muhitda va himoyalanmagan bazada yaratiladi. QA_ALLOW_PRODUCTION bu qoidani ochmaydi. */
final class DemoGuard
{
    public static function assertAllowed(): void
    {
        $reason = self::denial();

        if ($reason !== null) {
            throw new RuntimeException('Demo ma\'lumot yaratilmadi: '.$reason);
        }
    }

    public static function isAllowed(): bool
    {
        return self::denial() === null;
    }

    private static function denial(): ?string
    {
        if (app()->isProduction()) {
            return 'production muhitida taqiqlangan.';
        }

        if (! app()->environment(['local', 'testing']) && ! config('qa.enabled')) {
            return 'APP_ENV local/testing emas va QA_MODE o\'chiq.';
        }

        $database = (string) DB::connection()->getDatabaseName();

        if (in_array($database, (array) config('demo.protected_databases'), true)) {
            return "\"{$database}\" bazasi DEMO_PROTECTED_DATABASES ro'yxatida.";
        }

        return null;
    }
}
