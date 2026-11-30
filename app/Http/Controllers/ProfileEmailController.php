<?php

namespace App\Http\Controllers;

use App\Mail\EmailChangedMail;
use App\Models\User;
use App\Services\LoginCodeService;
use App\Support\OneTimeCode;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        if (User::query()->where('email', $email)->whereKeyNot($user->id)->exists()) {
            return $this->taken();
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
