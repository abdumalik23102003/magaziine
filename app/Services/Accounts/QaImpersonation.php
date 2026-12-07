<?php

namespace App\Services\Accounts;

use App\Services\Reporting\AuditLogger;
use App\Models\User;
use App\Support\Qa;
use App\Support\Staff;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Kim sifatida" almashtirish (faqat QA yoqilganda, faqat admin).
 * Faqat mijoz roli (kuryer ham shu) nomidan kirish mumkin: xodim/hamkor hisoblariga kirib bo'lmaydi.
 */
class QaImpersonation
{
    public const ROLES = ['customer', 'courier'];

    public function __construct(private AuditLogger $audit) {}

    /** @throws \DomainException */
    public function ensure(?User $admin, User $target, string $role): void
    {
        if (! Qa::enabled()) {
            throw new \DomainException((string) __('qa.error.disabled'));
        }

        if (! Staff::isAdmin($admin)) {
            throw new \DomainException((string) __('qa.error.admin_only'));
        }

        if (! in_array($role, self::ROLES, true)) {
            throw new \DomainException((string) __('qa.error.bad_role'));
        }

        if (Staff::role($target) !== 'customer') {
            throw new \DomainException((string) __('qa.error.target_not_allowed'));
        }

        if ($role === 'courier' && ! $target->courier()->exists()) {
            throw new \DomainException((string) __('qa.error.not_courier'));
        }
    }

    /**
     * Joriy brauzer sessiyasida $target sifatida kiradi. Qaytadi: ochiladigan sahifa manzili.
     * $restoreAdmin: adminning o'z brauzerida "Chiqish" parolsiz adminni qaytaradi; bir martalik havola orqali kirganda false.
     */
    public function start(User $admin, User $target, string $role, bool $restoreAdmin = true): string
    {
        $this->ensure($admin, $target, $role);

        $session = session();
        $session->put([
            'qa.as_user_id' => $target->getKey(),
            'qa.as_role' => $role,
            'qa.admin_id' => $admin->getKey(),
        ]);

        if ($restoreAdmin) {
            $session->put('qa.impersonator_id', $admin->getKey());
        } else {
            $session->forget('qa.impersonator_id');
        }

        $this->audit->record('qa.impersonation.start', $target, null, [
            'role' => $role,
            'via' => $restoreAdmin ? 'session' : 'link',
        ], $admin);

        Auth::guard('web')->login($target);

        return $role === 'courier' ? route('courier.home') : route('tma.home');
    }

    /** Chiqish: admin brauzerida adminni qaytaradi, havola orqali kirgan brauzerda shunchaki chiqadi. */
    public function stop(): ?User
    {
        $session = session();
        $targetId = $session->get('qa.as_user_id');

        if ($targetId === null) {
            return null;
        }

        $adminId = $session->get('qa.admin_id');
        $restoreId = $session->get('qa.impersonator_id');
        $target = User::query()->find($targetId);
        $issuer = $adminId === null ? null : User::query()->find($adminId);

        if ($target !== null && $issuer !== null) {
            $this->audit->record('qa.impersonation.stop', $target, null, ['role' => (string) $session->get('qa.as_role')], $issuer);
        }

        $session->forget(['qa.as_user_id', 'qa.as_role', 'qa.admin_id', 'qa.impersonator_id']);

        $admin = $restoreId === null ? null : User::query()->find($restoreId);

        if ($admin !== null && Staff::isAdmin($admin)) {
            Auth::guard('web')->login($admin);

            return $admin;
        }

        Auth::guard('web')->logout();

        return null;
    }

    /** Bir martalik havola (inkognito oyna yoki boshqa brauzer profili uchun). */
    public function issueLink(User $admin, User $target, string $role): string
    {
        $this->ensure($admin, $target, $role);

        $token = Str::random(48);

        Cache::put($this->key($token), [
            'admin_id' => $admin->getKey(),
            'target_id' => $target->getKey(),
            'role' => $role,
        ], now()->addSeconds((int) config('qa.link_ttl', 300)));

        $this->audit->record('qa.link.issued', $target, null, ['role' => $role], $admin);

        return route('qa.enter', ['token' => $token]);
    }

    /** Havolani ishlatadi (bir marta): shu brauzerda target sifatida kiradi. */
    public function consume(string $token): string
    {
        $payload = Cache::pull($this->key($token));

        if (! is_array($payload)) {
            throw new \DomainException((string) __('qa.error.link_invalid'));
        }

        $admin = User::query()->find($payload['admin_id'] ?? 0);
        $target = User::query()->find($payload['target_id'] ?? 0);

        if ($admin === null || $target === null) {
            throw new \DomainException((string) __('qa.error.link_invalid'));
        }

        return $this->start($admin, $target, (string) ($payload['role'] ?? ''), false);
    }

    private function key(string $token): string
    {
        return 'qa.link.'.hash('sha256', $token);
    }
}
