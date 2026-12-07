<?php

namespace App\Services\Accounts;

use App\Enums\UserRole;
use App\Models\TelegramToken;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Sayt hisobi bilan Telegramni ulash: bir odam uch joyda (sayt, bot, Mini App) bitta hisob. */
class TelegramLinkService
{
    public const LINK = 'link';

    public const LOGIN = 'login';

    /** Xodim Telegramini ulash kodi (admin paneldan botga). */
    public const STAFF = 'staff';

    /** Daqiqada. */
    private const TTL = [self::LINK => 10, self::LOGIN => 5, self::STAFF => 10];

    public function __construct(private AccountMerger $merger) {}

    /** Yangi token beradi (shu maqsaddagi eskisi bekor bo'ladi). */
    public function issue(User $user, string $purpose): string
    {
        $plain = Str::random(40);

        TelegramToken::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->where('purpose', $purpose))
            ->delete();
        TelegramToken::query()->where('expires_at', '<', now()->subDay())->delete();

        TelegramToken::query()->create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'token_hash' => hash('sha256', $plain),
            'expires_at' => now()->addMinutes(self::TTL[$purpose]),
        ]);

        return $plain;
    }

    /** Tokenni ishlatmasdan tekshiradi. */
    public function peek(string $plain, string $purpose): ?User
    {
        $token = $this->valid($plain, $purpose)->first();
        $user = $token?->user;

        return $user?->is_active ? $user : null;
    }

    /** Tokenni bir marta ishlatadi: parallel ikki so'rovdan faqat bittasi o'tadi. */
    public function consume(string $plain, string $purpose): ?User
    {
        $user = $this->peek($plain, $purpose);

        if (! $user || $this->valid($plain, $purpose)->update(['used_at' => now()]) !== 1) {
            return null;
        }

        return $user;
    }

    /**
     * Telegram foydalanuvchisini sayt hisobiga ulaydi. Shu Telegramda avtomatik hisob ochilgan bo'lsa,
     * uning ma'lumotlari sayt hisobiga ko'chiriladi.
     */
    public function link(User $account, int $telegramId, ?string $username = null, bool $mergeReal = false): User
    {
        if (! $account->is_active) {
            $this->fail(__('This account is disabled.'));
        }

        // Parolsiz kirish faqat mijozlarga (PasswordlessGuard bilan bir xil qoida).
        if (! $account->hasRole(UserRole::Customer)) {
            $this->fail(__('Staff and partner accounts cannot be connected to Telegram.'));
        }

        return DB::transaction(function () use ($account, $telegramId, $username, $mergeReal): User {
            $holder = User::query()->where('telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($account)) {
                $real = ! $holder->isTelegramPlaceholder();

                // Haqiqiy hisob faqat aniq tasdiqdan keyin ($mergeReal) birlashtiriladi, aks holda rad etiladi.
                if ($real && ! $mergeReal) {
                    $this->fail(__('This Telegram is already connected to another account. Disconnect it there first.'));
                }
                if (! $holder->is_active) {
                    $this->fail(__('This account is disabled.'));
                }
                if ($real && ($reason = $this->merger->refusal($holder, $account)) !== null) {
                    $this->fail($reason);
                }

                $this->merger->merge($holder, $account, $real);
                $account->refresh();
            }

            $account->forceFill([
                'telegram_id' => $telegramId,
                'telegram_username' => $username === null ? $account->telegram_username : Str::limit($username, 64, ''),
            ])->save();

            return $account;
        });
    }

    public function disconnect(User $user): void
    {
        if ($user->email === null && ! $user->socialAccounts()->exists()) {
            $this->fail(__('Add your email first, otherwise you could not sign in again.'));
        }

        TelegramToken::query()->where('user_id', $user->id)->delete();
        $user->forceFill(['telegram_id' => null, 'telegram_username' => null])->save();
    }

    private function valid(string $plain, string $purpose)
    {
        return TelegramToken::query()
            ->where('token_hash', hash('sha256', $plain))
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now());
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['telegram' => $message]);
    }
}
