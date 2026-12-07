<?php

namespace App\Services\Telegram\Bot;

use App\Models\User;
use App\Services\Accounts\StaffTelegramService;
use App\Services\Accounts\TelegramAuthService;
use App\Services\Couriers\CourierInviteService;
use App\Services\Couriers\CourierLocationService;
use App\Services\Telegram\BotApi;
use App\Services\Telegram\TelegramNotifier;
use App\Services\Telegram\TelegramUrls;
use App\Support\BotMode;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Telegramdan kelgan har bir update shu yerdan tegishli ekranga yo'naltiriladi (webhook ham, polling ham). */
class BotKernel
{
    private const MENU = ['catalog', 'search', 'cart', 'favorites', 'orders', 'support', 'profile', 'settings'];

    public function __construct(
        private BotApi $api,
        private TelegramUrls $urls,
        private TelegramAuthService $telegram,
        private TelegramNotifier $notifier,
        private MenuScreen $menu,
        private CourierScreen $courierScreen,
        private CatalogScreen $catalog,
        private CartScreen $cart,
        private CheckoutFlow $checkout,
        private OrderScreen $orders,
        private AccountScreen $account,
        private SupportScreen $support,
        private CourierJoinScreen $courierJoin,
        private StaffScreen $staffScreen,
        private PointScreen $points,
        private StaffTelegramService $staffLinks,
        private CourierLocationService $locations,
    ) {}

    /** @param  array<string, mixed>  $update */
    public function handle(array $update): void
    {
        if (isset($update['edited_message'])) {
            $this->liveLocation($update['edited_message']);

            return;
        }

        $callback = $update['callback_query'] ?? null;
        $message = $callback['message'] ?? $update['message'] ?? null;
        $from = $callback['from'] ?? $message['from'] ?? null;

        // Faqat shaxsiy chat: guruhda savat va buyurtmalar ko'rinib qolmasin.
        if (! is_array($message) || ! is_array($from) || ($message['chat']['type'] ?? '') !== 'private'
            || ! is_int($from['id'] ?? null) || ($from['is_bot'] ?? false)) {
            return;
        }

        // Telegram webhookni qayta yuborsa, ikkinchi marta bajarilmaydi.
        if (isset($update['update_id']) && ! Cache::add('tg:update:'.$update['update_id'], true, now()->addDay())) {
            return;
        }

        $chatId = (int) $message['chat']['id'];

        $language = substr((string) ($from['language_code'] ?? ''), 0, 2);

        try {
            $user = $this->telegram->userFor($from);
        } catch (ValidationException) {
            $this->refuse($chatId, (int) $from['id'], $language);

            return;
        }

        if ($user->locale === null && in_array($language, (array) config('telegram.locales'), true)) {
            $user->forceFill(['locale' => $language])->save();
        }

        $previous = app()->getLocale();
        app()->setLocale($this->notifier->locale($user));
        // Savat va sevimlilar servislari joriy foydalanuvchi bilan ishlaydi.
        Auth::setUser($user);

        $context = new BotContext(
            $this->api,
            $this->urls,
            $user,
            $chatId,
            $message['message_id'] ?? null,
            $callback['id'] ?? null,
            $callback !== null && isset($message['text']),
            staff: $this->staffLinks->staffFor((int) $from['id']),
        );

        try {
            $callback !== null
                ? $this->callback($context, (string) ($callback['data'] ?? ''))
                : $this->message($context, $message);
        } catch (ValidationException $e) {
            $context->toast($this->errorText($context, $e), true);
        } catch (Throwable $e) {
            report($e);
            $context->send($context->t('error'));
        } finally {
            $context->finish();
            app()->setLocale($previous);
            Auth::forgetUser();
        }
    }

    /** Jonli lokatsiya yangilanishi (edited_message): faqat kuryer uchun, javobsiz. */
    private function liveLocation(mixed $message): void
    {
        if (! is_array($message) || ($message['chat']['type'] ?? '') !== 'private'
            || ! is_array($message['location'] ?? null) || ! is_int($message['from']['id'] ?? null)) {
            return;
        }

        try {
            $this->locations->receive($message['from']['id'], $message['location'], true);
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** O'chirilgan yoki xodim hisobi: bot orqali kirilmaydi. */
    private function refuse(int $chatId, int $telegramId, string $language): void
    {
        $locale = in_array($language, (array) config('telegram.locales'), true)
            ? $language
            : (string) config('telegram.default_locale');
        $active = User::query()->where('telegram_id', $telegramId)->where('is_active', true)->exists();

        $this->api->sendMessage($chatId, (string) __($active ? 'bot.staff' : 'bot.disabled', [], $locale));
    }

    /** @param  array<string, mixed>  $message */
    private function message(BotContext $c, array $message): void
    {
        $state = $c->state();
        $flow = $state['flow'] ?? null;

        if (isset($message['contact'])) {
            // Birovning kontaktini emas, faqat o'z raqamini qabul qilamiz.
            if ((int) ($message['contact']['user_id'] ?? 0) !== (int) $c->user->telegram_id) {
                $c->send($c->t('own_contact'));

                return;
            }
            $phone = '+'.ltrim((string) ($message['contact']['phone_number'] ?? ''), '+');
            match ($flow) {
                'checkout' => $this->checkout->input($c, $state, $phone),
                'profile' => $this->account->input($c, $state, $phone),
                'order' => $this->orders->input($c, $state, $phone),
                'courier_join' => $this->courierJoin->input($c, $state, $phone),
                default => $this->menu->help($c),
            };

            return;
        }

        if (isset($message['location'])) {
            // Smenadagi kuryer: jonli lokatsiya har doim, oddiy lokatsiya esa buyurtma rasmiylashtirmayotganda.
            if (($flow !== 'checkout' || isset($message['location']['live_period']))
                && $this->locations->receive((int) $c->user->telegram_id, $message['location'])) {
                $c->send($c->t('courier_location'));

                return;
            }

            $flow === 'checkout'
                ? $this->checkout->location($c, $state, (float) $message['location']['latitude'], (float) $message['location']['longitude'])
                : $this->menu->help($c);

            return;
        }

        if (isset($message['photo'])) {
            $flow === 'photo'
                ? $this->account->photo($c, $message['photo'])
                : $c->send($c->t($flow === 'support' ? 'support.text_only' : 'help'));

            return;
        }

        $text = trim((string) ($message['text'] ?? ''));
        if ($text === '') {
            $this->menu->help($c);

            return;
        }

        if (str_starts_with($text, '/')) {
            $this->command($c, $text);

            return;
        }

        if ($this->isTranslation($text, 'cancel')) {
            $this->menu->cancel($c);

            return;
        }

        if ($flow === 'support' && $this->isTranslation($text, 'support.end')) {
            $this->support->close($c);

            return;
        }

        if ($this->isTranslation($text, 'menu.to_courier')) {
            $c->clearState();
            $this->switchCourierMode($c, BotMode::COURIER);

            return;
        }

        if ($this->isTranslation($text, 'menu.to_customer')) {
            $c->clearState();
            $this->switchCourierMode($c, BotMode::CUSTOMER);

            return;
        }

        if ($this->isTranslation($text, 'menu.courier_shift')) {
            $c->clearState();
            $this->courierScreen->shift($c);

            return;
        }

        foreach (self::MENU as $key) {
            if ($this->isTranslation($text, 'menu.'.$key)) {
                $c->clearState();
                $this->open($c, $key);

                return;
            }
        }

        match ($flow) {
            'checkout' => $this->checkout->input($c, $state, $text),
            'profile' => $this->account->input($c, $state, $text),
            'order' => $this->orders->input($c, $state, $text),
            'courier_join' => $this->courierJoin->input($c, $state, $text),
            'review' => $this->catalog->reviewText($c, $state, $text),
            'support' => $this->support->message($c, $text),
            default => $this->menu->freeText($c, $text),
        };
    }

    private function command(BotContext $c, string $text): void
    {
        [$command, $argument] = array_pad(explode(' ', $text, 2), 2, '');
        $command = strtolower(explode('@', ltrim($command, '/'))[0]);
        $argument = trim($argument);

        if ($command === 'cancel') {
            $this->menu->cancel($c);

            return;
        }

        $c->clearState();

        match (true) {
            $command === 'start' && str_starts_with($argument, CourierInviteService::PREFIX) => $this->courierJoin->ask($c, substr($argument, strlen(CourierInviteService::PREFIX))),
            $command === 'start' && str_starts_with($argument, StaffTelegramService::PREFIX) => $this->staffScreen->link($c, substr($argument, strlen(StaffTelegramService::PREFIX))),
            $command === 'staff' && $argument !== '' => $this->staffScreen->link($c, $argument),
            $command === 'staff' => $this->staffScreen->open($c),
            $command === 'start' && str_starts_with($argument, 'link_') => $this->account->askLink($c, substr($argument, 5)),
            $command === 'start' => $this->menu->start($c),
            $command === 'menu' => $this->menu->start($c),
            $command === 'courier' => $this->switchCourierMode($c, BotMode::COURIER),
            $command === 'customer' => $this->switchCourierMode($c, BotMode::CUSTOMER),
            $command === 'mode' => $this->courierScreen->mode($c),
            $command === 'search' && $argument !== '' => $this->catalog->search($c, $argument),
            in_array($command, self::MENU, true) => $this->open($c, $command),
            $command === 'punkt' => $this->points->open($c),
            $command === 'website' => $this->account->website($c),
            default => $this->menu->help($c),
        };
    }

    private function open(BotContext $c, string $key): void
    {
        match ($key) {
            'catalog' => $this->catalog->categories($c),
            'search' => $this->catalog->askSearch($c),
            'cart' => $this->cart->cart($c),
            'favorites' => $this->cart->favorites($c),
            'orders' => $this->orders->index($c, 1),
            'support' => $this->support->open($c),
            'profile' => $this->account->profile($c),
            'settings' => $this->account->settings($c),
        };
    }

    /** Kuryer/mijoz rejimini almashtirib, mos ekranni ko‘rsatadi. */
    private function switchCourierMode(BotContext $c, string $mode): void
    {
        $result = $this->courierScreen->switchTo($c, $mode);

        if ($result === null) {
            return;
        }

        if ($result === BotMode::COURIER) {
            $this->courierScreen->panel($c, $c->t('courier.mode_courier'));

            return;
        }

        $this->menu->start($c);
    }

    /** callback_data: "amal:arg1:arg2" (64 baytgacha). */
    private function callback(BotContext $c, string $data): void
    {
        $parts = explode(':', $data);
        $action = array_shift($parts);
        $id = (int) ($parts[0] ?? 0);
        $arg = (string) ($parts[0] ?? '');
        $second = (string) ($parts[1] ?? '');

        match ($action) {
            'menu' => $this->menu->start($c),
            'ap' => $this->points->choose($c, $arg),
            'cm' => $this->switchCourierMode($c, $arg),
            'cs' => $this->courierScreen->shiftAction($c, $arg),
            'cl' => $this->courierScreen->sendLocation($c, $id),
            'cat' => $this->catalog->categories($c),
            'c' => $this->catalog->products($c, $arg, max(1, (int) $second)),
            'p' => $this->catalog->product($c, $id),
            'add' => $this->catalog->add($c, $id),
            'fav' => $this->catalog->toggleFavorite($c, $id),
            'soldout' => $c->toast($c->t('product.sold_out')),
            'rv' => $this->catalog->review($c, $id),
            'rvs' => $this->catalog->reviewStars($c, $id, (int) $second),
            'rvskip' => $this->catalog->reviewSkip($c),
            'rvl' => $this->catalog->myReviews($c),
            'rvd' => $this->catalog->deleteReview($c, $id),
            'cart' => $this->cart->cart($c),
            'ci' => $this->cart->quantity($c, $id, (int) $second),
            'cclr' => $this->cart->clear($c, $arg === 'y'),
            'favs' => $this->cart->favorites($c),
            'fa' => $this->cart->favoriteToCart($c, $id),
            'fd' => $this->cart->removeFavorite($c, $id),
            'fall' => $this->cart->moveAll($c),
            'co' => $this->checkout->button($c, $arg, $second),
            'orders' => $this->orders->index($c, max(1, $id)),
            'o' => $this->orders->show($c, $id),
            'oc' => $this->orders->askCancel($c, $id),
            'ocy' => $this->orders->cancel($c, $id),
            'or' => $this->orders->reorder($c, $id),
            'oe' => $this->orders->edit($c, $id, $second),
            'oi' => $this->orders->items($c, $id),
            'oq' => $this->orders->setQuantity($c, $id, (int) $second),
            'od' => $this->orders->removeItem($c, $id),
            'prof' => $this->account->profile($c),
            'pe' => $this->account->edit($c, $arg),
            'pd' => $this->account->erase($c, $arg),
            'pp' => $this->account->askPhoto($c),
            'ppd' => $this->account->removePhoto($c),
            'set' => $this->account->settings($c),
            'lang' => $this->account->language($c, $arg),
            'notif' => $this->account->toggleNotifications($c),
            'web' => $this->account->website($c),
            'link' => $this->account->confirmLink($c, $arg === 'y'),
            'dc' => $this->account->disconnect($c, $arg === 'y'),
            'support' => $this->support->open($c),
            'sx' => $this->support->close($c),
            'st' => $this->staffScreen->open($c),
            'stn' => $this->staffScreen->invite($c),
            'stl' => $this->staffScreen->listCouriers($c, max(1, $id)),
            'stv' => $this->staffScreen->view($c, $id),
            'stb' => $this->staffScreen->askToggle($c, $id),
            'stby' => $this->staffScreen->toggle($c, $id),
            'str' => $this->staffScreen->askRemove($c, $id),
            'stry' => $this->staffScreen->remove($c, $id),
            'stu' => $this->staffScreen->askUnlink($c),
            'stuy' => $this->staffScreen->unlink($c),
            default => null,
        };
    }

    /** Servislarning inglizcha xatolari botda foydalanuvchi tilida chiqadi. */
    private function errorText(BotContext $c, ValidationException $e): string
    {
        return $c->t(match ((string) array_key_first($e->errors())) {
            'variant_id', 'quantity' => 'product.no_stock',
            'cart' => 'cart.problem',
            'phone' => 'checkout.bad_phone',
            'city', 'address' => config('geocoding.require_pin') ? 'orders.address_pinned' : 'checkout.bad_address',
            'note' => 'checkout.long_note',
            'order' => 'orders.locked',
            'telegram' => 'link.refused',
            default => 'error',
        });
    }

    /** Matn shu kalitning istalgan tildagi tarjimasimi (eski klaviatura boshqa tilda qolishi mumkin). */
    private function isTranslation(string $text, string $key): bool
    {
        foreach ((array) config('telegram.locales') as $locale) {
            if ($text === __('bot.'.$key, [], $locale)) {
                return true;
            }
        }

        return false;
    }
}
