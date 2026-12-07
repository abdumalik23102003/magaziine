<?php

namespace App\Observers;

use App\Enums\SenderType;
use App\Models\SupportMessage;
use App\Services\Telegram\TelegramNotifier;
use App\Support\AfterResponse;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class TelegramSupportObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(SupportMessage $message): void
    {
        if ($message->sender_type === SenderType::Customer) {
            return;
        }

        AfterResponse::run(fn () => $this->notifier->supportReply($message), 'Telegram support notification');
    }
}
