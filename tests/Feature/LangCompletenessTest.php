<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LangCompletenessTest extends TestCase
{
    use RefreshDatabase;

    /** Kodda __('...') bilan yozilgan matn kalitlari qidiriladigan papkalar. */
    private const SCANNED = ['app', 'resources/views', 'routes'];

    public function test_every_lang_file_has_the_same_keys_in_all_languages(): void
    {
        $missing = [];

        foreach ($this->langFiles() as $file) {
            $keysByLocale = [];

            foreach (config('app.locales') as $locale) {
                $path = lang_path("{$locale}/{$file}");
                $keysByLocale[$locale] = is_file($path) ? array_keys(Arr::dot(require $path)) : [];
            }

            $allKeys = array_unique(array_merge(...array_values($keysByLocale)));

            foreach ($keysByLocale as $locale => $keys) {
                foreach (array_diff($allKeys, $keys) as $key) {
                    $missing[] = "{$locale}/{$file}: {$key}";
                }
            }
        }

        $this->assertSame([], $missing, 'Tarjimasi yo\'q kalitlar');
    }

    public function test_translations_use_the_same_placeholders_in_all_languages(): void
    {
        $mismatched = [];

        foreach ($this->langFiles() as $file) {
            $base = Arr::dot(require lang_path("en/{$file}"));

            foreach (config('app.locales') as $locale) {
                $lines = Arr::dot(require lang_path("{$locale}/{$file}"));

                foreach ($base as $key => $text) {
                    if (is_string($text) && is_string($lines[$key] ?? null) && $this->placeholders($text) !== $this->placeholders($lines[$key])) {
                        $mismatched[] = "{$locale}/{$file}: {$key}";
                    }
                }
            }
        }

        $this->assertSame([], $mismatched, 'O\'rinbosarlari (:name) mos kelmaydigan tarjimalar');
    }

    public function test_the_storefront_is_shown_in_the_chosen_language(): void
    {
        $expected = [
            'uz' => ['Bosh sahifa', 'Barcha bo\'limlar', 'Savatingiz bo\'sh'],
            'ru' => ['Главная', 'Все отделы', 'Ваша корзина пуста'],
            'en' => ['Home', 'All Departments', 'Your cart is empty'],
        ];

        foreach ($expected as $locale => $texts) {
            Settings::set(Settings::LOCALE, $locale);

            $this->get('/')->assertOk()->assertSee('lang="'.$locale.'"', false)->assertSee($texts[0])->assertSee($texts[1]);
            $this->get('/cart')->assertOk()->assertSee($texts[2]);
        }
    }

    public function test_the_json_translations_have_the_same_keys_and_placeholders(): void
    {
        $base = $this->jsonLines('en');
        $problems = [];

        foreach (config('app.locales') as $locale) {
            $lines = $this->jsonLines($locale);

            foreach (array_diff_key($base, $lines) as $key => $text) {
                $problems[] = "{$locale}.json yo'q: {$key}";
            }

            foreach (array_diff_key($lines, $base) as $key => $text) {
                $problems[] = "{$locale}.json ortiqcha: {$key}";
            }

            foreach (array_intersect_key($lines, $base) as $key => $text) {
                if ($this->placeholders($key) !== $this->placeholders($text)) {
                    $problems[] = "{$locale}.json o'rinbosar: {$key}";
                }
            }
        }

        $this->assertSame([], $problems);
    }

    public function test_every_text_written_in_the_code_has_a_translation(): void
    {
        $missing = [];

        foreach ($this->usedKeys() as $key => $file) {
            foreach (config('app.locales') as $locale) {
                if (! $this->isTranslated($key, $locale)) {
                    $missing[] = "{$locale}: {$key} ({$file})";
                }
            }
        }

        $this->assertSame([], array_values(array_unique($missing)), 'Tarjimasi yo\'q matnlar');
    }

    public function test_the_admin_panel_follows_the_users_language(): void
    {
        $expected = [
            'uz' => ['Buyurtmalar', 'Kuryerlar'],
            'ru' => ['Заказы', 'Курьеры'],
            'en' => ['Orders', 'Couriers'],
        ];

        foreach ($expected as $locale => [$orders, $couriers]) {
            $this->actingAs(User::factory()->admin()->create(['locale' => $locale]))
                ->get('/admin')
                ->assertOk()
                ->assertSee($orders)
                ->assertSee($couriers);
        }
    }

    public function test_the_partner_panel_follows_the_users_language(): void
    {
        $this->actingAs(User::factory()->partner()->create(['locale' => 'ru']))
            ->get('/partner')
            ->assertOk()
            ->assertSee('Товары')
            ->assertDontSee('Mahsulotlar');
    }

    /**
     * Koddagi __('matn'), trans('matn'), @lang('matn') kalitlari (o'zgaruvchili kalitlar hisobga olinmaydi).
     *
     * @return array<string, string>
     */
    private function usedKeys(): array
    {
        $literal = '(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\$]|\\\\.)*")';
        $keys = [];

        foreach (self::SCANNED as $folder) {
            foreach (File::allFiles(base_path($folder)) as $file) {
                if (! str_ends_with($file->getFilename(), '.php') || str_contains($file->getPathname(), DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR)) {
                    continue;
                }

                preg_match_all('/(?<![\w>:$])(?:__|trans|trans_choice|@lang)\(\s*'.$literal.'/', $file->getContents(), $matches);

                foreach ($matches[1] as $quoted) {
                    $key = $quoted[0] === '"' ? stripcslashes(substr($quoted, 1, -1)) : str_replace(["\\'", '\\\\'], ["'", '\\'], substr($quoted, 1, -1));

                    if ($key !== '' && ! preg_match('/^[a-z_]+(\.[a-z_]+)*\.$/', $key)) {
                        $keys[$key] ??= $file->getRelativePathname();
                    }
                }
            }
        }

        return $keys;
    }

    private function isTranslated(string $key, string $locale): bool
    {
        if (array_key_exists($key, $this->jsonLines($locale))) {
            return true;
        }

        $group = strtok($key, '.');

        if ($group === $key) {
            return is_file(lang_path("{$locale}/{$key}.php"));
        }

        if (preg_match('/^[a-z_]+(\.[\w-]+)+$/', $key) && is_file(lang_path("{$locale}/{$group}.php"))) {
            return Arr::has(require lang_path("{$locale}/{$group}.php"), substr($key, strlen($group) + 1));
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private function jsonLines(string $locale): array
    {
        static $cache = [];

        return $cache[$locale] ??= json_decode((string) file_get_contents(lang_path("{$locale}.json")), true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private function langFiles(): array
    {
        $files = [];

        foreach (config('app.locales') as $locale) {
            foreach (File::files(lang_path($locale)) as $file) {
                $files[] = $file->getFilename();
            }
        }

        return array_values(array_filter(array_unique($files), fn (string $file): bool => str_ends_with($file, '.php')));
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/:([a-z_]+)/', $text, $matches);
        $names = array_values(array_unique($matches[1]));
        sort($names);

        return $names;
    }
}
