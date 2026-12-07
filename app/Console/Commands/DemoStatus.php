<?php

namespace App\Console\Commands;

use App\Support\Demo\DemoReset;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** `php artisan demo:status`: jadvallardagi yozuvlar, fayllar hajmi va oxirgi qayta yaratish vaqti. */
class DemoStatus extends Command
{
    protected $signature = 'demo:status';

    protected $description = 'Demo ma\'lumot holati: yozuvlar soni, rasm hajmi, oxirgi qayta yaratish';

    public function handle(DemoReset $reset): int
    {
        $rows = [];

        foreach ($reset->tables() as $table) {
            $count = DB::table($table)->count();

            if ($count > 0) {
                $rows[] = [$table, $count];
            }
        }

        $this->table(['Jadval', 'Yozuv'], $rows);

        $disk = Storage::disk('public');
        $files = $disk->allFiles();
        $bytes = array_sum(array_map(fn (string $f): int => $disk->size($f), $files));

        $this->line(sprintf('Fayllar: %d ta, %.2f MB', count($files), $bytes / 1048576));
        $this->line('Oxirgi qayta yaratish: '.(Cache::get(DemoReset::LAST_RUN_KEY) ?? 'yo\'q'));

        return self::SUCCESS;
    }
}
