<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/** Manzil xizmati (Nominatim) shu serverdan ishlayotganini tekshiradi. */
class LocationCheckCommand extends Command
{
    protected $signature = 'location:check {lat=41.2995} {lng=69.2401}';

    protected $description = 'Check that the address service answers from this server';

    public function handle(): int
    {
        $agent = (string) config('location.user_agent');

        if (str_contains($agent, 'example.com')) {
            $this->warn('LOCATION_USER_AGENT hali namunaviy. .env ga o\'z emailingizni yozing, aks holda xizmat bloklashi mumkin.');
        }

        try {
            $response = Http::withHeaders(['User-Agent' => $agent])
                ->acceptJson()
                ->timeout(8)
                ->get((string) config('location.nominatim_url'), [
                    'format' => 'jsonv2',
                    'lat' => $this->argument('lat'),
                    'lon' => $this->argument('lng'),
                    'zoom' => 10,
                ]);
        } catch (ConnectionException $e) {
            $this->error('Ulanib bo\'lmadi (internet, DNS yoki Docker tarmog\'i): '.$e->getMessage());

            return self::FAILURE;
        }

        if (! $response->successful()) {
            $this->error('HTTP '.$response->status().': 403 bo\'lsa User-Agent bloklangan, 429 yoki 509 bo\'lsa so\'rov limiti.');

            return self::FAILURE;
        }

        $this->info('OK: '.($response->json('display_name') ?? 'javob keldi'));

        return self::SUCCESS;
    }
}
