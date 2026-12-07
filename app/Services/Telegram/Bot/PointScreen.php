<?php

namespace App\Services\Telegram\Bot;

use App\Models\Apartment;
use App\Services\Apartments\ApartmentSelection;

/** Botda mijozning punkti: /punkt. Tanlov users.apartment_id da saqlanadi; "Avtomatik" = bo'sh (eng yaqin punkt). */
class PointScreen
{
    public function __construct(private ApartmentSelection $selection) {}

    public function open(BotContext $c): void
    {
        $points = $this->selection->options();

        if ($points->isEmpty()) {
            $c->show($c->t('point.none'));

            return;
        }

        $currentId = $c->user->apartment_id;
        $rows = [[$c->button(($currentId === null ? '✅ ' : '').$c->t('point.auto'), 'ap:auto')]];

        foreach ($points as $point) {
            $rows[] = [$c->button(((int) $currentId === $point->id ? '✅ ' : '').$point->name, 'ap:'.$point->id)];
        }

        $c->show($c->t('point.choose'), $rows);
    }

    public function choose(BotContext $c, string $value): void
    {
        if ($value === 'auto') {
            $c->user->forceFill(['apartment_id' => null])->save();
            $c->toast($c->t('point.saved_auto'));
            $this->open($c);

            return;
        }

        $point = ctype_digit($value) ? $this->selection->options()->firstWhere('id', (int) $value) : null;

        if (! $point instanceof Apartment) {
            $c->toast($c->t('point.none'), true);

            return;
        }

        $c->user->forceFill(['apartment_id' => $point->id])->save();
        $c->toast($c->t('point.saved', ['name' => $point->name]));
        $this->open($c);
    }
}
