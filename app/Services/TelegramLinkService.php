<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TelegramLinkService
{
    public function link(User $account, int $telegramId, ?string $username = null): User
    {
        return DB::transaction(function () use ($account, $telegramId, $username) {
            $account = User::query()->lockForUpdate()->findOrFail($account->id);

            if ($account->isStaff()) {
                throw ValidationException::withMessages([
                    'telegram' => 'Staff accounts cannot be connected to Telegram.',
                ]);
            }

            if ($account->telegram_id !== null) {
                throw ValidationException::withMessages([
                    'link' => 'This account is already connected to Telegram.',
                ]);
            }

            $placeholder = User::query()
                ->where('telegram_id', $telegramId)
                ->where('id', '!=', $account->id)
                ->lockForUpdate()
                ->first();

            if ($placeholder && ! $placeholder->isTelegramPlaceholder()) {
                throw ValidationException::withMessages([
                    'link' => 'This Telegram account is already connected to another account.',
                ]);
            }

            if ($placeholder) {
                $placeholder->delete();
            }

            $account->forceFill([
                'telegram_id' => $telegramId,
                'telegram_username' => $username,
                'has_password' => true,
            ])->save();

            return $account->refresh();
        });
    }

    public function disconnect(User $user): void
    {
        $user->forceFill([
            'telegram_id' => null,
            'telegram_username' => null,
            'telegram_notifications' => false,
        ])->save();
    }
}
