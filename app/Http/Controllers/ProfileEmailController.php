<?php

namespace App\Http\Controllers;

use App\Mail\EmailChangedMail;
use App\Models\User;
use App\Services\Accounts\AccountMerger;
use App\Services\Accounts\LoginCodeService;
use App\Services\Accounts\WebSignIn;
use App\Support\OneTimeCode;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Profilda email qo'shish / almashtirish / tasdiqlash.
 * Yangi emailga kod yuboriladi; kod to'g'ri kiritilmaguncha users.email O'ZGARMAYDI.
 */
class ProfileEmailController extends Controller
{
    private const SESSION_KEY = 'profile.email_change';

    private const MERGE_KEY = 'profile.email_merge';

    /** Birlashtirish tasdig'i necha soniya amal qiladi. */
    private const MERGE_TTL = 900;

    /** Mini App bu uchta metodni qayta yozadi (Tma\EmailController): qoida bitta, sahifalar boshqa. */
    protected function profileRoute(): string
    {
        return 'profile';
    }

    protected function verifyRoute(): string
    {
        return 'profile.email.verify';
    }

    protected function verifyView(): string
    {
        return 'pages.profile-email-verify';
    }

    protected function mergeRoute(): string
    {
        return 'profile.email.merge';
    }

    protected function mergeConfirmRoute(): string
    {
        return 'profile.email.merge.confirm';
    }

    protected function mergeView(): string
    {
        return 'pages.account-merge';
    }

    /** Kutilayotgan emailni shu foydalanuvchi sessiyasiga bog'lab eslab qoladi. */
    public static function rememberPending(Request $request, User $user, string $email): void
    {
        $request->session()->put(self::SESSION_KEY, ['user_id' => $user->id, 'email' => $email]);
    }

    public function store(Request $request, LoginCodeService $codes): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $email = LoginCodeService::normalize($data['email']);

        if ($user->email !== null && $user->email_verified_at !== null && LoginCodeService::normalize($user->email) === $email) {
            throw ValidationException::withMessages(['email' => 'This is already your verified email.']);
        }

        // Email boshqa hisobda band bo'lsa ham kod yuboriladi: hisob bor-yo'qligi kod isbotlanmaguncha oshkor bo'lmaydi.
        $codes->issue($email, $request->ip());

        self::rememberPending($request, $user, $email);

        return redirect()->route($this->verifyRoute())->with('status', "We sent a 6-digit code to {$email}.");
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route($this->profileRoute());
        }

        return view($this->verifyView(), ['email' => $email]);
    }

    public function verify(Request $request, LoginCodeService $codes): RedirectResponse
    {
        $user = $request->user();
        $email = $this->pendingEmail($request);

        if ($email === null) {
            return redirect()->route($this->profileRoute());
        }

        $digits = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';

        if (strlen($digits) !== OneTimeCode::LENGTH) {
            throw ValidationException::withMessages(['code' => 'Enter the 6-digit code from the email.']);
        }

        if (! $codes->verify($email, $digits)) {
            throw ValidationException::withMessages(['code' => 'That code is invalid or has expired. You can request a new one.']);
        }

        $request->session()->forget(self::SESSION_KEY);

        // Kod isbotladi: endi (va faqat endi) email hisobga yoziladi.
        $owner = User::query()->where('email', $email)->whereKeyNot($user->id)->first();

        if ($owner !== null) {
            // Pochtaga egalik isbotlandi: email boshqa hisobda bo'lsa, hisoblarni birlashtirish taklif qilinadi.
            return $this->offerMerge($request, $user, $owner, $email);
        }

        $old = $user->email;

        try {
            $user->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
        } catch (UniqueConstraintViolationException) {
            // Parallel so'rov xuddi shu emailni band qilib ulgurgan.
            return $this->taken();
        }

        $this->notifyOldAddress($old, $email);

        return redirect()->route($this->profileRoute())->with('status', 'Your email is verified.');
    }

    /** Tasdiqlash sahifasi: nimalar birlashishi va qaysi hisob qolishi ko'rsatiladi. */
    public function mergeForm(Request $request, AccountMerger $merger): View|RedirectResponse
    {
        $pending = $this->pendingMerge($request);

        if ($pending === null) {
            return redirect()->route($this->profileRoute());
        }

        [$user, $owner, $email] = $pending;

        return view($this->mergeView(), [
            'email' => $email,
            'action' => route($this->mergeConfirmRoute()),
            'cancel' => route($this->profileRoute()),
            'current' => $user,
            'other' => $owner,
            'currentSummary' => $merger->summary($user),
            'otherSummary' => $merger->summary($owner),
            'keep' => $this->survivor($user, $owner)->is($user) ? 'current' : 'other',
        ]);
    }

    /** Foydalanuvchi tasdiqladi: ma'lumotlar bitta hisobga ko'chadi, ikkinchisi o'chadi. */
    public function merge(Request $request, AccountMerger $merger): RedirectResponse
    {
        $pending = $this->pendingMerge($request);

        if ($pending === null) {
            return redirect()->route($this->profileRoute());
        }

        [$user, $owner, $email] = $pending;

        // Tasdiq bir martalik.
        $request->session()->forget(self::MERGE_KEY);

        if ($merger->refusal($owner, $user) !== null) {
            return $this->taken();
        }

        $survivor = $this->survivor($user, $owner);
        $absorbed = $survivor->is($user) ? $owner : $user;
        $oldEmail = $survivor->email;

        try {
            DB::transaction(function () use ($merger, $absorbed, $survivor, $email): void {
                $merger->merge($absorbed, $survivor, true);
                $survivor->refresh();

                // Kod bilan isbotlangan email qoladigan hisobda tasdiqlangan bo'lib yoziladi.
                if (LoginCodeService::normalize((string) $survivor->email) !== $email || $survivor->email_verified_at === null) {
                    $survivor->forceFill(['email' => $email, 'email_verified_at' => now()])->save();
                }
            });
        } catch (UniqueConstraintViolationException) {
            return $this->taken();
        }

        $this->notifyOldAddress($oldEmail, $email);

        // Joriy hisob o'chgan bo'lsa (Telegram hisobi emailli hisobga qo'shildi), sessiya qolgan hisobga o'tkaziladi.
        if (! $survivor->is($user)) {
            app(WebSignIn::class)->login($request, $survivor);
        }

        return redirect()->route($this->profileRoute())
            ->with('status', 'Accounts merged. Your orders, cart and favorites are now in one account.');
    }

    private function offerMerge(Request $request, User $user, User $owner, string $email): RedirectResponse
    {
        $reason = app(AccountMerger::class)->refusal($owner, $user);

        // Ikkala hisob turli Telegramga ulangan: birlashtirsak bittasining Telegrami yo'qolardi.
        if ($reason === null && $owner->telegram_id !== null && $user->telegram_id !== null
            && (int) $owner->telegram_id !== (int) $user->telegram_id) {
            return redirect()->route($this->profileRoute())->withErrors([
                'email' => 'Both accounts are connected to different Telegram accounts. Disconnect Telegram on one of them first.',
            ]);
        }

        if ($reason !== null) {
            return $this->taken();
        }

        $request->session()->put(self::MERGE_KEY, [
            'user_id' => $user->id,
            'owner_id' => $owner->id,
            'email' => $email,
            'at' => now()->getTimestamp(),
        ]);

        return redirect()->route($this->mergeRoute());
    }

    /**
     * Qaysi hisob qoladi: Telegramda avtomatik ochilgan (emailsiz) hisob emailli hisobga qo'shiladi,
     * ikkalasi ham haqiqiy bo'lsa foydalanuvchi hozir kirgan hisob qoladi.
     */
    private function survivor(User $user, User $owner): User
    {
        return $user->isTelegramPlaceholder() ? $owner : $user;
    }

    /** @return array{0: User, 1: User, 2: string}|null */
    private function pendingMerge(Request $request): ?array
    {
        $pending = $request->session()->get(self::MERGE_KEY);
        $user = $request->user();

        if (! is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== (int) $user->id
            || ! is_string($pending['email'] ?? null)
            || now()->getTimestamp() - (int) ($pending['at'] ?? 0) > self::MERGE_TTL) {
            return null;
        }

        $owner = User::query()->find((int) ($pending['owner_id'] ?? 0));

        if ($owner === null || $owner->is($user) || LoginCodeService::normalize((string) $owner->email) !== $pending['email']) {
            return null;
        }

        return [$user, $owner, $pending['email']];
    }

    private function pendingEmail(Request $request): ?string
    {
        $pending = $request->session()->get(self::SESSION_KEY);

        if (! is_array($pending)
            || (int) ($pending['user_id'] ?? 0) !== (int) $request->user()->id
            || ! is_string($pending['email'] ?? null)
            || $pending['email'] === '') {
            return null;
        }

        return $pending['email'];
    }

    private function taken(): RedirectResponse
    {
        return redirect()->route($this->profileRoute())->withErrors([
            'email' => 'This email already belongs to another account, so it cannot be added here.',
        ]);
    }

    private function notifyOldAddress(?string $old, string $new): void
    {
        if ($old === null || LoginCodeService::normalize($old) === $new) {
            return;
        }

        try {
            Mail::to($old)->send(new EmailChangedMail($new));
        } catch (Throwable $e) {
            // Ogohlantirish yetib bormasa ham email almashtirish bekor qilinmaydi.
            report($e);
        }
    }
}
