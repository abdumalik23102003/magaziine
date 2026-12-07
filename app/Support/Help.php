<?php

namespace App\Support;

use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Support\Icons\Heroicon;

/** Admin panel yordam matnlari (lang/{uz,ru,en}/help.php, joriy tilda): maydonga "?" belgisi, tugmaga tooltip. */
final class Help
{
    public static function tip(string $key): string
    {
        return trans('help.'.$key);
    }

    public static function field(Field $field, string $key): Field
    {
        return $field->hintIcon(Heroicon::QuestionMarkCircle, tooltip: self::tip($key));
    }

    public static function action(Action $action, string $key): Action
    {
        return $action->tooltip(self::tip($key));
    }
}
