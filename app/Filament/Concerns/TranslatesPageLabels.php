<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Support\Htmlable;

/** Sahifa sarlavhasi va menyu nomi o'zbekcha manba matn sifatida yoziladi va joriy tilga tarjima qilinadi. */
trait TranslatesPageLabels
{
    public static function getNavigationLabel(): string|Htmlable
    {
        $label = parent::getNavigationLabel();

        return is_string($label) ? __($label) : $label;
    }

    public function getTitle(): string|Htmlable
    {
        $title = parent::getTitle();

        return is_string($title) ? __($title) : $title;
    }
}
