<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Modul chegaralari (docs/ARCHITECTURE.md). Kod `use` qatorlari bo'yicha tekshiriladi (ilova yuklanmaydi).
 * Qatlam qoidalari qat'iy. Modullararo va bot->Eloquent bog'lanishlari "ratchet": hozirgi ro'yxatdan
 * ko'payishi mumkin emas, kamaysa ro'yxatni ham qisqartiring.
 */
class ArchitectureTest extends TestCase
{
    /** Domen modullari (app/Services/{Modul}). */
    private const MODULES = ['Orders', 'Couriers', 'Catalog', 'Apartments', 'Accounts', 'Helpdesk', 'Reporting'];

    /**
     * Ruxsat etilgan modullararo bog'lanishlar: "Kimdan -> Kimga". Reporting (AuditLogger) umumiy yadro.
     * Orders <-> Couriers aylanasi ma'lum qarz (OrderStateMachine va CourierLedger): docs/ARCHITECTURE.md.
     */
    private const ALLOWED_MODULE_EDGES = [
        'Accounts -> Catalog', 'Accounts -> Helpdesk', 'Accounts -> Orders', 'Accounts -> Reporting', 'Accounts -> Telegram',
        'Apartments -> Routing',
        'Api -> Apartments',
        'Catalog -> Apartments',
        'Couriers -> Orders', 'Couriers -> Reporting', 'Couriers -> Routing', 'Couriers -> Telegram',
        'Orders -> Apartments', 'Orders -> Couriers', 'Orders -> Geocoding', 'Orders -> Reporting', 'Orders -> Routing', 'Orders -> Telegram',
        'Telegram -> Accounts', 'Telegram -> Apartments', 'Telegram -> Catalog', 'Telegram -> Couriers', 'Telegram -> Helpdesk', 'Telegram -> Orders',
    ];

    /** Bot qatlami hozircha Eloquent'ni to'g'ridan-to'g'ri ishlatadigan fayllar (T6.5: kamayishi kerak). */
    private const TELEGRAM_ELOQUENT_BASELINE = 14;

    /**
     * @return array<string, string> fayl yo'li => fayl matni
     */
    private function files(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2).'/'.$dir, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[$file->getPathname()] = (string) file_get_contents($file->getPathname());
            }
        }

        return $files;
    }

    /**
     * @return list<string>
     */
    private function imports(string $source): array
    {
        preg_match_all('/^use (App\\\\[^;\s]+)(?:\s+as\s+\w+)?;/m', $source, $matches);

        return $matches[1];
    }

    public function test_domain_layers_never_depend_on_the_ui_layers(): void
    {
        $violations = [];

        foreach (['app/Services', 'app/Models', 'app/Events', 'app/Observers', 'app/Policies', 'app/Enums', 'app/Support'] as $dir) {
            foreach ($this->files($dir) as $path => $source) {
                foreach ($this->imports($source) as $import) {
                    if (str_starts_with($import, 'App\\Filament\\') || str_starts_with($import, 'App\\Http\\Controllers\\') || str_starts_with($import, 'App\\Http\\Middleware\\')) {
                        $violations[] = basename($path).' -> '.$import;
                    }
                }
            }
        }

        $this->assertSame([], $violations, 'Domen qatlami UI qatlamiga bog\'lanmasin.');
    }

    public function test_controllers_and_filament_do_not_reach_into_other_uis(): void
    {
        $violations = [];

        foreach ($this->files('app/Http/Controllers') as $path => $source) {
            foreach ($this->imports($source) as $import) {
                if (str_starts_with($import, 'App\\Filament\\')) {
                    $violations[] = basename($path).' -> '.$import;
                }
            }
        }

        foreach ($this->files('app/Filament') as $path => $source) {
            foreach ($this->imports($source) as $import) {
                if (str_starts_with($import, 'App\\Http\\Controllers\\')) {
                    $violations[] = basename($path).' -> '.$import;
                }
            }
        }

        $this->assertSame([], $violations);
    }

    public function test_services_are_grouped_into_modules_without_loose_files(): void
    {
        $loose = array_map('basename', glob(dirname(__DIR__, 2).'/app/Services/*.php') ?: []);

        $this->assertSame([], $loose, 'Servis modul papkasiga qo\'yilsin: '.implode(', ', $loose));
    }

    public function test_module_dependencies_stay_within_the_documented_edges(): void
    {
        $found = [];

        foreach ($this->files('app/Services') as $path => $source) {
            $from = $this->moduleOf($path);

            if ($from === null || ! in_array($from, [...self::MODULES, 'Api'], true)) {
                continue;
            }

            foreach ($this->imports($source) as $import) {
                if (! str_starts_with($import, 'App\\Services\\')) {
                    continue;
                }

                $to = explode('\\', $import)[2] ?? '';

                if ($to !== $from && $to !== '') {
                    $found[$from.' -> '.$to] = true;
                }
            }
        }

        $new = array_values(array_diff(array_keys($found), self::ALLOWED_MODULE_EDGES));

        $this->assertSame([], $new, "Yangi modullararo bog'lanish: ".implode('; ', $new).'. Contract/Event orqali qiling yoki docs/ARCHITECTURE.md va ro\'yxatni yangilang.');
    }

    public function test_telegram_layer_does_not_grow_its_direct_eloquent_usage(): void
    {
        $count = 0;

        foreach ($this->files('app/Services/Telegram') as $source) {
            foreach ($this->imports($source) as $import) {
                if (str_starts_with($import, 'App\\Models\\')) {
                    $count++;

                    break;
                }
            }
        }

        $this->assertLessThanOrEqual(self::TELEGRAM_ELOQUENT_BASELINE, $count, 'Bot qatlami servislar orqali ishlashi kerak (T6.5): yangi to\'g\'ridan-to\'g\'ri Eloquent qo\'shmang.');
    }

    public function test_every_module_folder_is_registered(): void
    {
        $folders = array_map('basename', glob(dirname(__DIR__, 2).'/app/Services/*', GLOB_ONLYDIR) ?: []);
        $known = [...self::MODULES, 'Api', 'Telegram', 'Routing', 'Geocoding'];

        $this->assertSame([], array_values(array_diff($folders, $known)), 'Yangi modul papkasi ro\'yxatga va hujjatga qo\'shilsin.');
    }

    private function moduleOf(string $path): ?string
    {
        return preg_match('#/app/Services/([^/]+)/#', $path, $m) ? $m[1] : null;
    }
}
