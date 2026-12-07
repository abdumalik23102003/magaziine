<?php

namespace App\Services\Accounts;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profil rasmi: yuklangan fayl markazdan kvadrat qilib kesiladi, 256px ga kichraytiriladi va qayta kodlanadi
 * (EXIF va yashirin ma'lumotlar tushib qoladi). GD bo'lmasa asl fayl o'zgarishsiz saqlanadi.
 */
class AvatarService
{
    public const DISK = 'public';

    public const SIZE = 256;

    public const MAX_KB = 4096;

    /** @return array<int, string> Sayt va Mini App uchun bitta yuklash qoidasi. */
    public static function uploadRules(): array
    {
        return ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::MAX_KB, 'dimensions:max_width=8000,max_height=8000'];
    }

    public function store(User $user, UploadedFile $file): string
    {
        $contents = (string) file_get_contents($file->getRealPath());

        return $this->storeContents($user, $contents, $this->safeExtension($file));
    }

    /** Fayl mazmunidan saqlaydi (Telegram bot yuborgan rasm uchun ham). */
    public function storeContents(User $user, string $contents, string $fallbackExtension = 'jpg'): string
    {
        [$bytes, $ext] = $this->reencode($contents) ?? [$contents, $fallbackExtension];

        $path = 'avatars/'.$user->id.'-'.Str::lower(Str::random(16)).'.'.$ext;
        Storage::disk(self::DISK)->put($path, $bytes);

        $old = $user->avatar_path;
        $user->forceFill(['avatar_path' => $path])->save();

        if ($old && $old !== $path) {
            Storage::disk(self::DISK)->delete($old);
        }

        return $path;
    }

    public function remove(User $user): void
    {
        if ($user->avatar_path) {
            Storage::disk(self::DISK)->delete($user->avatar_path);
        }

        $user->forceFill(['avatar_path' => null])->save();
    }

    /** @return array{0: string, 1: string}|null [bytes, extension] */
    private function reencode(string $contents): ?array
    {
        if (! function_exists('imagecreatefromstring') || ! function_exists('imagecreatetruecolor')) {
            return null;
        }

        $src = @imagecreatefromstring($contents);
        if ($src === false) {
            return null;
        }

        $src = $this->orient($src, $contents);

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);

        $dst = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 255, 255, 255, 127));
        imagecopyresampled($dst, $src, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), self::SIZE, self::SIZE, $side, $side);

        ob_start();
        if (function_exists('imagewebp')) {
            imagewebp($dst, null, 85);
            $ext = 'webp';
        } else {
            imagepng($dst);
            $ext = 'png';
        }
        $bytes = (string) ob_get_clean();

        return $bytes === '' ? null : [$bytes, $ext];
    }

    /** Telefon rasmlaridagi EXIF burilishi qo'llanadi, aks holda rasm yonboshlab qoladi. */
    private function orient(\GdImage $image, string $contents): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($contents, "\xFF\xD8")) {
            return $image;
        }

        $stream = fopen('php://memory', 'r+');
        fwrite($stream, $contents);
        rewind($stream);
        $exif = @exif_read_data($stream);
        fclose($stream);

        $orientation = (int) ($exif['Orientation'] ?? 1);

        // imagerotate soat miliga TESKARI buradi.
        $angle = match ($orientation) {
            3 => 180,
            5, 6 => 270,
            7, 8 => 90,
            default => 0,
        };

        if ($angle !== 0) {
            $image = imagerotate($image, $angle, 0) ?: $image;
        }

        if (in_array($orientation, [2, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        } elseif ($orientation === 4) {
            imageflip($image, IMG_FLIP_VERTICAL);
        }

        return $image;
    }

    private function safeExtension(UploadedFile $file): string
    {
        $ext = strtolower((string) $file->guessExtension());

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? $ext : 'jpg';
    }
}
