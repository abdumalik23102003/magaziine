<?php

namespace App\Observers;

use App\Enums\SenderType;
use App\Models\SupportMessage;
use App\Services\Telegram\TelegramNotifier;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

class TelegramSupportObserver implements ShouldHandleEventsAfterCommit
{
    public function __construct(private TelegramNotifier $notifier) {}

    public function created(SupportMessage $message): void
    {
        if ($message->sender_type === SenderType::Customer) {
            return;
        }

        try {
            $this->notifier->supportReply($message);
        } catch (Throwable $e) {
            Log::warning('Telegram support notification failed: '.$e::class);
        }
    }
}
