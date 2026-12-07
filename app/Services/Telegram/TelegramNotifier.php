<?php

namespace App\Services\Telegram;

use App\Models\Order;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\Couriers\CourierLocationService;
use App\Support\Money;
use App\Support\OrderTimeline;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Lang;

/** Foydalanuvchiga botdan xabar: buyurtma qabul qilindi, holati o'zgardi, operator javob berdi. */
class TelegramNotifier
{
    public function __construct(private BotApi $api, private TelegramUrls $urls) {}

    public function orderPlaced(Order $order): void
    {
        $user = $order->user;
        if (! $user || ! $user->telegram_notifications) {
            return;
        }

        $locale = $this->locale($user);
        $lines = $order->items
            ->map(fn ($item): string => '• '.e($item->product_name).' ('.e((string) $item->variant_name).') × '.(int) $item->quantity)
            ->implode("\n");

        $this->send($user, __('notify.order_placed', [
            'number' => $order->number,
            'items' => $lines,
            'total' => Money::display($order->total_price),
            'address' => e((string) $order->address),
        ], $locale), $this->orderButtons($order, $locale));
    }

    public function orderStatusChanged(Order $order): void
    {
        $user = $order->user;
        if (! $user || ! $user->telegram_notifications) {
            return;
        }

        $locale = $this->locale($user);

        // Matni yo'q holatlar (ready, completed) mijozga xabar yubormaydi.
        if (! Lang::has('notify.status.'.$order->status->value, $locale)) {
            return;
        }

        $timeline = OrderTimeline::for($order, $locale);
        $markup = $this->orderButtons($order, $locale);

        if ($timeline['location_url']) {
            $markup['inline_keyboard'][] = [['text' => __('timeline.where', [], $locale), 'url' => $timeline['location_url']]];
            // Kuzatuv havolasi shu xabarda bor: alohida "kuryer joylashuvini ulashmoqda" xabari kerak emas.
            Cache::add(CourierLocationService::TOLD_KEY.$order->id, true, now()->addDay());
        }

        $this->send($user, __('notify.status.'.$order->status->value, [
            'number' => $order->number,
            'total' => Money::display($order->total_price),
        ], $locale).$this->statusDetails($timeline, $locale), $markup);
    }

    /**
     * Holat xabari ostidagi tafsilot: o'zgarish vaqti, kuryer va taxminiy yetib borish vaqti.
     *
     * @param  array{eta: ?string, courier: ?array{name: string, phone: string, tel: string}}  $timeline
     */
    private function statusDetails(array $timeline, string $locale): string
    {
        $lines = ['🕒 '.OrderTimeline::time(now())];

        if ($timeline['courier']) {
            $lines[] = '🛵 '.e((string) __('timeline.courier', [], $locale)).': '
                .e($timeline['courier']['name']).', '.e($timeline['courier']['phone']);
        }

        if ($timeline['eta']) {
            $lines[] = '⏱ '.e((string) __('timeline.eta', ['time' => $timeline['eta']], $locale));
        }

        return "\n\n".implode("\n", $lines);
    }

    /** Kuryer almashtirildi (holat o'zgarmaganda observer xabar bermaydi). */
    public function courierChanged(Order $order): void
    {
        $user = $order->user;
        $courier = $order->courier()->with('user')->first();

        if (! $user || ! $user->telegram_notifications || ! $courier) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.courier_changed', [
            'number' => $order->number,
            'name' => e((string) $courier->user?->name),
            'phone' => e((string) $courier->phone),
        ], $locale), $this->orderButtons($order, $locale));
    }

    /** Xodim yetib borish vaqtini o'zgartirdi. */
    public function etaChanged(Order $order): void
    {
        $user = $order->user;

        if (! $user || ! $user->telegram_notifications || $order->eta_at === null) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.eta_changed', [
            'number' => $order->number,
            'time' => OrderTimeline::time($order->eta_at),
        ], $locale), $this->orderButtons($order, $locale));
    }

    /** Operator javobi xabarnomalar o'chiq bo'lsa ham yuboriladi: bu foydalanuvchining o'z savoliga javob. */
    public function supportReply(SupportMessage $message): void
    {
        $user = $message->conversation?->user;
        if (! $user) {
            return;
        }

        $locale = $this->locale($user);

        $this->send($user, __('notify.support', ['body' => e($message->body)], $locale), [
            'inline_keyboard' => [[['text' => __('notify.reply', [], $locale), 'callback_data' => 'support']]],
        ]);
    }

    public function accountLinked(User $user): void
    {
        $this->send($user, __('notify.linked', ['name' => e($user->name)], $this->locale($user)));
    }

    /** @param  array<string, mixed>  $markup */
    public function send(User $user, string $text, array $markup = []): void
    {
        if ($user->telegram_id === null || ! $this->api->canSend()) {
            return;
        }

        $this->api->sendMessage($user->telegram_id, $text, $markup);
    }

    public function locale(User $user): string
    {
        return in_array($user->locale, (array) config('telegram.locales'), true)
            ? $user->locale
            : (string) config('telegram.default_locale');
    }

    /** @return array<string, mixed> */
    private function orderButtons(Order $order, string $locale): array
    {
        $row = [['text' => __('notify.view_order', [], $locale), 'callback_data' => 'o:'.$order->id]];

        $url = $this->urls->app('orders/'.$order->id);
        if ($this->urls->isPublic($url)) {
            $row[] = ['text' => __('notify.open_app', [], $locale), 'web_app' => ['url' => $url]];
        }

        return ['inline_keyboard' => [$row]];
    }
}
