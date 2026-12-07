<?php

namespace App\Services\Accounts;

use App\Models\TelegramToken;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Services\Telegram\TelegramUrls;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Xodim Telegramini ulash. Xodim paneldan bir martalik kod oladi va botga yuboradi: shu Telegram
 * `staff_telegram_id` ga yoziladi. Mijoz `telegram_id` ga tegilmaydi, shuning uchun xodim hisobi mijoz botiga kirmaydi.
 */
class StaffTelegramService
{
    /** `t.me/<bot>?start=staff_<kod>` dagi prefiks. */
    public const PREFIX = 'staff_';

    public function __construct(
        private TelegramLinkService $tokens,
        private TelegramUrls $urls,
        private AuditLogger $audit,
    ) {}

    /**
     * Yangi kod beradi (xodimning eski kodi bekor bo'ladi). Kod faqat shu yerda ochiq ko'rinadi.
     *
     * @return array{token: string, url: ?string}
     */
    public function issue(User $staff): array
    {
        if (! $staff->is_active || ! $staff->isStaff()) {
            $this->fail(__('Only active staff can link Telegram.'));
        }

        $plain = $this->tokens->issue($staff, TelegramLinkService::STAFF);
        $bot = $this->urls->botUsername();

        return ['token' => $plain, 'url' => $bot ? 'https://t.me/'.$bot.'?start='.self::PREFIX.$plain : null];
    }

    /** Kodni ishlatib, $telegramId ni xodimga ulaydi. Bitta Telegram faqat bitta xodimga ulanadi. */
    public function link(string $plain, int $telegramId, ?string $username = null): User
    {
        if ($telegramId <= 0) {
            $this->fail(__('Telegram data could not be verified.'));
        }

        return DB::transaction(function () use ($plain, $telegramId, $username): User {
            $staff = $this->tokens->peek($plain, TelegramLinkService::STAFF);

            if (! $staff || ! $staff->isStaff()) {
                $this->fail(__('This code has expired. Create a new one in the admin panel.'));
            }

            $holder = User::query()->where('staff_telegram_id', $telegramId)->lockForUpdate()->first();

            if ($holder && ! $holder->is($staff)) {
                $this->fail(__('This Telegram is already linked to another staff account.'));
            }

            // Bir martalik: parallel ikki so'rovdan faqat bittasi o'tadi.
            if (! $this->tokens->consume($plain, TelegramLinkService::STAFF)) {
                $this->fail(__('This code has expired. Create a new one in the admin panel.'));
            }

            try {
                $staff->forceFill([
                    'staff_telegram_id' => $telegramId,
                    'staff_telegram_username' => $username === null ? null : Str::limit($username, 64, ''),
                ])->save();
            } catch (UniqueConstraintViolationException) {
                $this->fail(__('This Telegram is already linked to another staff account.'));
            }

            $this->audit->record('staff.telegram_linked', $staff, null, ['linked' => true], $staff);

            return $staff;
        });
    }

    public function unlink(User $staff): void
    {
        DB::transaction(function () use ($staff): void {
            $staff->refresh();

            TelegramToken::query()->where('user_id', $staff->id)->where('purpose', TelegramLinkService::STAFF)->delete();

            if ($staff->staff_telegram_id === null) {
                return;
            }

            $staff->forceFill(['staff_telegram_id' => null, 'staff_telegram_username' => null])->save();
            $this->audit->record('staff.telegram_unlinked', $staff, ['linked' => true], null, $staff);
        });
    }

    /** Shu Telegram faol xodimga ulanganmi (rol har safar qayta tekshiriladi: rol olingan bo'lsa, menyu ham yo'q). */
    public function staffFor(int $telegramId): ?User
    {
        $user = User::query()->where('staff_telegram_id', $telegramId)->where('is_active', true)->first();

        return $user && $user->isStaff() ? $user : null;
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['staff' => $message]);
    }
}
