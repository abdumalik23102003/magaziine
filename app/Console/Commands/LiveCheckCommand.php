<?php

namespace App\Console\Commands;

use App\Support\LiveCheck;
use Illuminate\Console\Command;

class LiveCheckCommand extends Command
{
    protected $signature = 'live:check {--connect : Reverb serveriga TCP ulanishni ham tekshiradi}';

    protected $description = 'Jonli rejim (Reverb) sozlamalarini tekshiradi';

    public function handle(): int
    {
        $problems = LiveCheck::run(app()->isProduction(), (bool) $this->option('connect'));
        $errors = 0;

        foreach ($problems as $problem) {
            if ($problem['level'] === 'error') {
                $errors++;
                $this->error($problem['message']);
            } else {
                $this->warn($problem['message']);
            }
        }

        if ($errors === 0) {
            $this->info($problems === [] ? 'Jonli rejim sozlamalari joyida.' : "Xatolar yo'q, lekin yuqoridagi ogohlantirishlarni ko'rib chiqing.");
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
