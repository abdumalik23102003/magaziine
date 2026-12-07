<?php

namespace App\Filament\Concerns;

use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;

use function Filament\Support\get_model_label;

/** Resurs nomlari ($modelLabel, $navigationLabel ...) o'zbekcha manba matn sifatida yoziladi va joriy tilga tarjima qilinadi. */
trait TranslatesResourceLabels
{
    public static function getModelLabel(): string
    {
        return __(parent::getModelLabel());
    }

    /** Ko'plik shakli tarjimadan oldin yasaladi: aks holda Str::plural tarjima qilingan so'zga "s" qo'shib yuboradi. */
    public static function getPluralModelLabel(): string
    {
        $plural = static::$pluralModelLabel ?? static::getPluralLabel();

        if (filled($plural)) {
            return __($plural);
        }

        if (filled(static::$modelLabel ?? static::getLabel())) {
            return static::getModelLabel();
        }

        return __(Str::plural(get_model_label(static::getModel())));
    }

    public static function getNavigationLabel(): string|Htmlable
    {
        $label = parent::getNavigationLabel();

        return is_string($label) ? __($label) : $label;
    }
}
