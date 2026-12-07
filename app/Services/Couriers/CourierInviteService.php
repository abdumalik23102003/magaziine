<?php

namespace App\Services\Couriers;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\User;
use App\Services\Reporting\AuditLogger;
use App\Services\Telegram\TelegramUrls;
use App\Support\Staff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Kuryer taklif havolasi: bir martalik, 24 soat. Bazada faqat token xeshi saqlanadi. */
class CourierInviteService
{
    public const TTL_HOURS = 24;

    /** `t.me/<bot>?start=courier_<token>` dagi prefiks. */
    public const PREFIX = 'courier_';

    public function __construct(
        private CourierService $couriers,
        private AuditLogger $audit,
        private TelegramUrls $urls,
    ) {}

    /**
     * Yangi taklif yaratadi. Token faqat shu yerda ochiq ko'rinadi, keyin uni tiklab bo'lmaydi.
     *
     * @return array{invite: CourierInvite, token: string, url: ?string}
     */
    public function issue(User $by): array
    {
        $plain = Str::random(40);

        // Eskirgan takliflar tozalanadi.
        CourierInvite::query()->where('expires_at', '<', now()->subDay())->delete();

        $invite = CourierInvite::query()->create([
            'token_hash' => hash('sha256', $plain),
            'created_by' => $by->id,
            'expires_at' => now()->addHours(self::TTL_HOURS),
        ]);

        $this->audit->record('courier.invite_created', $invite, null, [
            'expires_at' => $invite->expires_at->toIso8601String(),
        ], $by);

        return ['invite' => $invite, 'token' => $plain, 'url' => $this->url($plain)];
    }

    /** Bot username ma'lum bo'lmasa null (u holda `/start courier_<token>` matni ko'rsatiladi). */
    public function url(string $plain): ?string
    {
        $bot = $this->urls->botUsername();

        return $bot ? 'https://t.me/'.$bot.'?start='.self::PREFIX.$plain : null;
    }

    /** Tokenni ishlatmasdan tekshiradi: amal qiladimi va yaratgan xodim hali ham vakolatlimi. */
    public function peek(string $plain): ?CourierInvite
    {
        $invite = CourierInvite::query()
            ->usable()
            ->where('token_hash', hash('sha256', $plain))
            ->with('creator')
            ->first();

        return $invite && $this->creatorStillAllowed($invite) ? $invite : null;
    }

    /**
     * Taklifni ishlatib, $user ni kuryer qiladi. Parallel ikki so'rovdan faqat bittasi o'tadi.
     *
     * @throws ValidationException invite: taklif yaroqsiz | user, phone: kuryer bo'lib bo'lmaydi
     */
    public function accept(string $plain, User $user, string $phone): Courier
    {
        return DB::transaction(function () use ($plain, $user, $phone): Courier {
            $invite = CourierInvite::query()
                ->where('token_hash', hash('sha256', $plain))
                ->lockForUpdate()
                ->with('creator')
                ->first();

            if (! $invite || ! $invite->isUsable() || ! $this->creatorStillAllowed($invite)) {
                throw ValidationException::withMessages(['invite' => __('This invite has expired or was already used.')]);
            }

            $courier = $this->couriers->add($user, $phone, $invite->creator, CourierVehicle::None, 0);

            $invite->forceFill(['used_by' => $user->id, 'used_at' => now()])->save();
            $this->audit->record('courier.invite_used', $invite, null, ['user_id' => $user->id], $user);

            return $courier;
        });
    }

    /** Taklifni yaratgan xodim o'chirilgan yoki vakolatidan ayrilgan bo'lsa, havola ham o'chadi. */
    private function creatorStillAllowed(CourierInvite $invite): bool
    {
        $creator = $invite->creator;

        return $creator !== null && $creator->is_active && Staff::isModerator($creator);
    }
}
