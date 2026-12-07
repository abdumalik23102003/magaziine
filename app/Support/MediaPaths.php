<?php

namespace App\Support;

/** `public` diskidagi yuklash papkalari: FileUpload, seederlar va tozalash shu konstantalardan oladi. */
final class MediaPaths
{
    public const PRODUCTS = 'products';

    public const BRAND_LOGOS = 'brands/logos';

    public const BRAND_COVERS = 'brands/covers';

    public const BRAND_VIDEOS = 'brands/videos';

    public const POST_COVERS = 'posts/covers';

    public const AVATARS = 'avatars';

    /**
     * Model accessorlari `/storage/...` ko'rinishidagi nisbiy URL qaytaradi; Filament ImageColumn faqat to'liq URL'ni
     * to'g'ridan-to'g'ri ishlatadi (aks holda faylni default diskdan qidiradi va rasm chiqmaydi).
     */
    public static function absoluteUrl(?string $url): ?string
    {
        return filled($url) ? url($url) : null;
    }
}
