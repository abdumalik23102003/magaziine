<?php

namespace App\Support\Demo;

use Database\Seeders\Demo\DemoSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/** Demo ma'lumotni noldan qayta yaratadi: jadvallarni tozalaydi (tizim jadvallaridan tashqari), `public` diskni tozalaydi va DemoSeeder ni ishga tushiradi. */
class DemoReset
{
    public const LAST_RUN_KEY = 'demo.last_reset_at';

    public function run(?int $seed = null): void
    {
        DemoGuard::assertAllowed();

        $previous = [config('mail.default'), config('broadcasting.default'), config('telegram.bot_token'), config('demo.seed')];
        config(['mail.default' => 'array', 'broadcasting.default' => 'null', 'telegram.bot_token' => '', 'demo.seed' => $seed ?? config('demo.seed')]);

        try {
            $this->wipeTables();
            $this->wipeFiles();
            Cache::forget('settings.all');

            (new DemoSeeder)->setContainer(app())->__invoke();
        } finally {
            [$mail, $broadcast, $token, $oldSeed] = $previous;
            config(['mail.default' => $mail, 'broadcasting.default' => $broadcast, 'telegram.bot_token' => $token, 'demo.seed' => $oldSeed]);
        }

        Cache::forever(self::LAST_RUN_KEY, now()->toDateTimeString());
    }

    /**
     * @return list<string>
     */
    public function tables(): array
    {
        $keep = (array) config('demo.keep_tables');

        return collect(Schema::getTables())->pluck('name')->reject(fn (string $name): bool => in_array($name, $keep, true))->values()->all();
    }

    private function wipeTables(): void
    {
        Schema::disableForeignKeyConstraints();

        if (DB::connection()->getDriverName() === 'sqlite') {
            // Tashqi tranzaksiya ichida (testlar) PRAGMA foreign_keys o'zgarmaydi: tekshiruvni tranzaksiya oxiriga qoldiramiz.
            DB::statement('PRAGMA defer_foreign_keys = ON');
        }

        try {
            foreach ($this->tables() as $table) {
                DB::table($table)->truncate();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function wipeFiles(): void
    {
        $disk = Storage::disk('public');

        foreach ($disk->directories() as $directory) {
            $disk->deleteDirectory($directory);
        }

        foreach ($disk->files() as $file) {
            if ($file !== '.gitignore') {
                $disk->delete($file);
            }
        }
    }
}
