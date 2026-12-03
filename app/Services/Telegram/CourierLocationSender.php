<?php

namespace App\Services\Telegram;

use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\Order;

/** Kuryerga mijoz lokatsiyasini Telegram "location" xabari sifatida yuboradi (botda bosib xaritada ochiladi). */
class CourierLocationSender
{
    public function __construct(private BotApi $api) {}

    /** Faqat kuryerning o'z faol buyurtmasi, lokatsiyasi bor va kuryer Telegramga ulangan bo'lsa true. */
    public function send(Order $order, Courier $courier): bool
    {
        if ((int) $order->courier_id !== (int) $courier->id || ! $order->hasLocation()) {
            return false;
        }

        if (! in_array($order->status, [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived], true)) {
            return false;
        }

        $chatId = $courier->user()->first()?->telegram_id;
        if ($chatId === null) {
            return false;
        }

        $result = $this->api->call('sendLocation', [
            'chat_id' => (int) $chatId,
            'latitude' => (float) $order->delivery_lat,
            'longitude' => (float) $order->delivery_lng,
        ]);

        return (bool) ($result['ok'] ?? false);
    }
}
