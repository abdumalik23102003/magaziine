<?php

namespace App\Events;

use App\Models\SupportMessage;
use App\Support\Live;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public SupportMessage $message) {}

    /** Suhbat kanali (mijoz va xodimlar) va umumiy xodimlar kanali (inbox ro'yxati yangilanishi uchun). */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('support.conversation.'.$this->message->conversation_id),
            new PrivateChannel('support.staff'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->message->toPayload() + ['conversation_id' => (int) $this->message->conversation_id];
    }

    /** SUPPORT_BROADCAST bo'sh: jonli rejimga ergashadi; false: majburan o'chiq. */
    public function broadcastWhen(): bool
    {
        $flag = config('support.broadcast');

        return ($flag === null || (bool) $flag) && Live::enabled();
    }
}
