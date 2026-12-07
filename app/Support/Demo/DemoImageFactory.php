<?php

namespace App\Support\Demo;

use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Demo rasmlari. Avval `database/seeders/Demo/images` dagi tayyor fotosurat (CC0 / public domain, manbalar CREDITS.md da)
 * olinadi; topilmasa GD bilan yengil JPEG "kartochka" chiziladi (rang nomdan olinadi, matn lotincha). Tarmoq kerak emas.
 */
final class DemoImageFactory
{
    public const PHOTOS_DIR = 'database/seeders/Demo/images';

    /** Katta rasm uchun kichik kanvasda chiziladi va kattalashtiriladi: fayl hajmi 15-25 KB atrofida bo'ladi. */
    private const SCALE = 4;

    public static function store(string $path, string $label, int $width = 600, int $height = 600, ?string $photo = null): string
    {
        $photoPath = $photo !== null ? self::photoPath($photo) : null;

        if ($photoPath !== null) {
            Storage::disk('public')->put($path, (string) file_get_contents($photoPath));

            return $path;
        }

        if (! function_exists('imagecreatetruecolor')) {
            throw new RuntimeException('GD kengaytmasi kerak.');
        }

        Storage::disk('public')->put($path, self::render($label, $width, $height));

        return $path;
    }

    /** `products/hass-avocados` kabi nom bo'yicha tayyor fotosurat yo'li (yo'q bo'lsa null). */
    public static function photoPath(string $photo): ?string
    {
        $file = base_path(self::PHOTOS_DIR.'/'.$photo.'.jpg');

        return is_file($file) ? $file : null;
    }

    public static function render(string $label, int $width = 600, int $height = 600): string
    {
        $w = intdiv($width, self::SCALE);
        $h = intdiv($height, self::SCALE);
        $small = imagecreatetruecolor($w, $h);
        $hue = crc32($label) % 360;

        for ($y = 0; $y < $h; $y++) {
            [$r, $g, $b] = self::hsl($hue, 0.48, 0.62 - 0.22 * ($y / max(1, $h - 1)));
            imageline($small, 0, $y, $w, $y, (int) imagecolorallocate($small, $r, $g, $b));
        }

        $white = (int) imagecolorallocate($small, 255, 255, 255);
        $lines = self::wrap(strtoupper(self::ascii($label)), max(6, intdiv($w, 9) - 1));
        $top = intdiv($h - count($lines) * 16, 2);

        foreach ($lines as $i => $line) {
            imagestring($small, 5, max(0, intdiv($w - strlen($line) * 9, 2)), $top + $i * 16, $line, $white);
        }

        $big = imagescale($small, $width, $height, IMG_BILINEAR_FIXED);
        ob_start();
        imagejpeg($big, null, 70);

        return (string) ob_get_clean();
    }

    private static function ascii(string $text): string
    {
        $converted = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);

        return preg_replace('/[^A-Za-z0-9 &\-]/', '', $converted !== false ? $converted : $text) ?: 'DEMO';
    }

    /**
     * @return list<string>
     */
    private static function wrap(string $text, int $max): array
    {
        return explode("\n", wordwrap($text, $max, "\n", true));
    }

    /**
     * @return array{int, int, int}
     */
    private static function hsl(float $h, float $s, float $l): array
    {
        $c = (1 - abs(2 * $l - 1)) * $s;
        $x = $c * (1 - abs(fmod($h / 60, 2) - 1));
        $m = $l - $c / 2;
        [$r, $g, $b] = match (true) {
            $h < 60 => [$c, $x, 0],
            $h < 120 => [$x, $c, 0],
            $h < 180 => [0, $c, $x],
            $h < 240 => [0, $x, $c],
            $h < 300 => [$x, 0, $c],
            default => [$c, 0, $x],
        };

        return [(int) round(($r + $m) * 255), (int) round(($g + $m) * 255), (int) round(($b + $m) * 255)];
    }
}
