<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/** Bog'liq jadval sarlavhasi o'zbekcha manba matn sifatida yoziladi va joriy tilga tarjima qilinadi. */
trait TranslatesRelationLabels
{
    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __(parent::getTitle($ownerRecord, $pageClass));
    }
}
