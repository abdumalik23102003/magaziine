<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoGuard;
use App\Support\Demo\DemoReset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** `php artisan demo:fresh`: demo ma'lumotni noldan yaratadi. Faqat himoyadan o'tgan muhitda (DemoGuard). */
class DemoFresh extends Command
{
    protected $signature = 'demo:fresh {--seed= : Tasodifiy qism uchun seed (standart DEMO_SEED)} {--if-empty : Faqat mahsulotlar bo\'sh bo\'lsa ishlaydi} {--force : Tasdiq so\'ramaydi}';

    protected $description = 'Demo (test) ma\'lumotni noldan qayta yaratadi';

    public function handle(DemoReset $reset): int
    {
        try {
            DemoGuard::assertAllowed();
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($this->option('if-empty') && DB::table('products')->exists()) {
            $this->line('Baza bo\'sh emas: o\'tkazib yuborildi.');

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Barcha ma\'lumot (tizim jadvallaridan tashqari) va yuklangan fayllar o\'chadi. Davom etasizmi?')) {
            return self::FAILURE;
        }

        $reset->run($this->option('seed') !== null ? (int) $this->option('seed') : null);
        $this->info('Demo ma\'lumot tayyor. Hisoblar: admin@demo.test (parol: password).');

        return self::SUCCESS;
    }
}
