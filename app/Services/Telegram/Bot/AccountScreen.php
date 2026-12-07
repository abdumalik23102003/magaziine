<?php

namespace App\Services\Telegram\Bot;

use App\Services\Accounts\AccountMerger;
use App\Services\Accounts\AvatarService;
use App\Services\Accounts\TelegramLinkService;
use App\Services\Telegram\TelegramNotifier;
use App\Support\BotMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Profil, sozlamalar, sayt hisobiga ulash va saytga kirish havolasi. */
class AccountScreen
{
    private const FIELDS = ['name' => 120, 'phone' => 32, 'address' => 255];

    public function __construct(
        private TelegramLinkService $links,
        private TelegramNotifier $notifier,
        private AvatarService $avatars,
    ) {}

    public function profile(BotContext $c): void
    {
        $user = $c->user;

        $text = $c->t('profile.card', [
            'name' => e($user->name),
            'phone' => e($user->phone ?: '—'),
            'address' => e($user->address ?: '—'),
            'email' => e($user->email ?? '—'),
            'photo' => $c->t($user->avatar_path ? 'yes' : 'no'),
        ]);

        $rows = [
            [$c->button($c->t('profile.edit.name'), 'pe:name'), $c->button($c->t('profile.edit.phone'), 'pe:phone')],
            [$c->button($c->t('profile.edit.address'), 'pe:address'), $c->button($c->t('profile.photo'), 'pp')],
        ];

        $erase = [];
        foreach (['phone', 'address'] as $field) {
            if (filled($user->{$field})) {
                $erase[] = $c->button($c->t('profile.erase.'.$field), 'pd:'.$field);
            }
        }
        if ($user->avatar_path) {
            $erase[] = $c->button($c->t('profile.erase.photo'), 'ppd');
        }
        if ($erase !== []) {
            $rows[] = $erase;
        }

        $rows[] = [$c->button($c->t('review.my_button'), 'rvl'), $c->button($c->t('menu.settings'), 'set')];
        if ($app = $c->appRow('profile')) {
            $rows[] = $app;
        }

        $c->show($text, $rows);
    }

    public function edit(BotContext $c, string $field): void
    {
        if (! array_key_exists($field, self::FIELDS)) {
            return;
        }

        $c->setState(['flow' => 'profile', 'field' => $field]);

        $rows = $field === 'phone' ? [[['text' => $c->t('share_phone'), 'request_contact' => true]]] : [];
        $c->send($c->t('profile.ask.'.$field), $c->replyKeyboard($rows));
    }

    /** @param  array<string, mixed>  $state */
    public function input(BotContext $c, array $state, string $text): void
    {
        $field = (string) ($state['field'] ?? '');
        if (! array_key_exists($field, self::FIELDS)) {
            $c->clearState();

            return;
        }

        $value = Str::squish($text);
        $bad = $value === '' || mb_strlen($value) > self::FIELDS[$field]
            || ($field === 'phone' && (mb_strlen($value) < 7 || ! preg_match('/^[0-9+()\-\s]+$/', $value)));

        if ($bad) {
            $c->send($c->t('profile.ask.'.$field));

            return;
        }

        $c->user->update([$field => $value]);
        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
        $this->profile($c);
    }

    public function erase(BotContext $c, string $field): void
    {
        if (in_array($field, ['phone', 'address'], true)) {
            $c->user->update([$field => null]);
            $c->toast($c->t('deleted'));
        }

        $this->profile($c);
    }

    public function askPhoto(BotContext $c): void
    {
        $c->setState(['flow' => 'photo']);
        $c->send($c->t('profile.ask.photo'), $c->replyKeyboard([]));
    }

    /** @param  array<int, array<string, mixed>>  $sizes */
    public function photo(BotContext $c, array $sizes): void
    {
        // Telegram o'lchamlarni kichikdan kattaga yuboradi.
        $largest = end($sizes);
        $contents = $largest ? $c->api->downloadFile((string) $largest['file_id'], AvatarService::MAX_KB * 1024) : null;
        $info = $contents !== null ? @getimagesizefromstring($contents) : false;

        if ($contents === null || $info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
            $c->send($c->t('profile.bad_photo'));

            return;
        }

        $this->avatars->storeContents($c->user, $contents);
        $c->clearState();
        $c->send($c->t('saved'), $c->mainKeyboard());
    }

    public function removePhoto(BotContext $c): void
    {
        $this->avatars->remove($c->user);
        $c->toast($c->t('deleted'));
        $this->profile($c);
    }

    public function settings(BotContext $c): void
    {
        $user = $c->user;
        $locale = $this->notifier->locale($user);

        $languages = [];
        foreach (['uz' => "🇺🇿 O'zbekcha", 'ru' => '🇷🇺 Русский', 'en' => '🇬🇧 English'] as $code => $label) {
            $languages[] = $c->button(($code === $locale ? '✅ ' : '').$label, 'lang:'.$code);
        }

        $account = $user->isTelegramPlaceholder()
            ? $c->t('link_hint')
            : $c->t('settings.linked', ['account' => e($this->mask($user->email) ?? $user->name)]);

        $rows = [
            $languages,
            [$c->button($c->t($user->telegram_notifications ? 'settings.notifications_on' : 'settings.notifications_off'), 'notif')],
            [$c->button($c->t('website'), 'web')],
        ];
        if (! $user->isTelegramPlaceholder()) {
            $rows[] = [$c->button($c->t('settings.disconnect'), 'dc')];
        }
        if ($user->isCourier()) {
            $courierMode = $c->mode() === BotMode::COURIER;
            $rows[] = [$c->button($c->t($courierMode ? 'menu.to_customer' : 'menu.to_courier'), 'cm:'.($courierMode ? 'customer' : 'courier'))];
        }
        $rows[] = [$c->button($c->t('menu.profile'), 'prof')];
        if ($app = $c->appRow('profile', $c->t('settings.app'))) {
            $rows[] = $app;
        }

        $c->show($c->t('settings.title')."\n\n".$account, $rows);
    }

    public function language(BotContext $c, string $locale): void
    {
        if (! in_array($locale, (array) config('telegram.locales'), true)) {
            return;
        }

        $c->user->forceFill(['locale' => $locale])->save();
        app()->setLocale($locale);

        // Pastdagi menyu yangi tilda qayta chiziladi.
        $c->send($c->t('settings.language_saved'), $c->mainKeyboard());
        $this->settings($c);
    }

    public function toggleNotifications(BotContext $c): void
    {
        $c->user->forceFill(['telegram_notifications' => ! $c->user->telegram_notifications])->save();
        $this->settings($c);
    }

    /** Parolsiz, bir martalik kirish havolasi. */
    public function website(BotContext $c): void
    {
        $token = $this->links->issue($c->user, TelegramLinkService::LOGIN);
        $url = $c->urls->site().'/telegram/login/'.$token;

        if ($c->urls->isPublic($url)) {
            $c->send($c->t('login_link'), ['inline_keyboard' => [[['text' => $c->t('website'), 'url' => $url]]]]);

            return;
        }

        // Lokal manzilga Telegram tugma qo'ymaydi: matn ko'rinishida yuboriladi.
        $c->send($c->t('login_link')."\n\n<code>".e($url).'</code>');
    }

    public function askLink(BotContext $c, string $token): void
    {
        $account = $this->links->peek($token, TelegramLinkService::LINK);

        if (! $account) {
            $c->send($c->t('link.expired'), $c->mainKeyboard());

            return;
        }

        if ($account->is($c->user)) {
            $c->send($c->t('link.already'), $c->mainKeyboard());

            return;
        }

        // Bu Telegram allaqachon boshqa HAQIQIY hisobga ulangan bo'lsa, ikkala hisob birlashtiriladi: alohida, aniq tasdiq.
        $merge = ! $c->user->isTelegramPlaceholder();

        $c->setState(['flow' => 'link', 'token' => $token, 'merge' => $merge]);

        $params = [
            'name' => e($account->name),
            'email' => e($this->mask($account->email) ?? '—'),
        ];

        if ($merge) {
            $stats = app(AccountMerger::class)->summary($c->user);
            $params += ['current' => e($c->user->name), 'orders' => $stats['orders'], 'favorites' => $stats['favorites']];
        }

        // Tasdiq so'raladi: birov yuborgan havola Telegramni begona hisobga ulab qo'ymasin.
        $c->send($c->t($merge ? 'link.merge_confirm' : 'link.confirm', $params), ['inline_keyboard' => [[$c->button($c->t('yes'), 'link:y'), $c->button($c->t('no'), 'link:n')]]]);
    }

    public function confirmLink(BotContext $c, bool $yes): void
    {
        $state = $c->state();
        if (($state['flow'] ?? null) !== 'link') {
            $c->toast($c->t('outdated'), true);

            return;
        }

        $c->clearState();

        if (! $yes) {
            $c->show($c->t('cancelled'));

            return;
        }

        $account = $this->links->consume((string) $state['token'], TelegramLinkService::LINK);
        if (! $account) {
            $c->show($c->t('link.expired'));

            return;
        }

        try {
            $account = $this->links->link($account, (int) $c->user->telegram_id, $c->user->telegram_username, (bool) ($state['merge'] ?? false));
        } catch (ValidationException) {
            $c->show($c->t('link.refused'));

            return;
        }

        $c->user = $account;
        Auth::setUser($account);

        if ($account->locale === null) {
            $account->forceFill(['locale' => app()->getLocale()])->save();
        }

        $c->show($c->t('link.done', ['name' => e($account->name)]));
        $c->send($c->t('welcome_choose'), $c->mainKeyboard());
    }

    public function disconnect(BotContext $c, bool $confirmed): void
    {
        if (! $confirmed) {
            $c->show($c->t('settings.confirm_disconnect'), [[$c->button($c->t('yes'), 'dc:y'), $c->button($c->t('no'), 'set')]]);

            return;
        }

        try {
            $c->clearState();
            $this->links->disconnect($c->user);
        } catch (ValidationException) {
            $c->show($c->t('link.refused'));

            return;
        }

        $c->show($c->t('settings.disconnected'));
    }

    /** "zafar@mail.uz" → "z***@mail.uz" */
    private function mask(?string $email): ?string
    {
        if ($email === null || ! str_contains($email, '@')) {
            return $email;
        }

        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).'***@'.$domain;
    }
}
