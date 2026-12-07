<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Accounts\EmailSignInService;
use App\Services\Accounts\LoginCodeService;
use App\Services\Accounts\WebSignIn;
use App\Support\OneTimeCode;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Email kod bilan kirish: 1) email kiritiladi, 2) emailga kelgan kod kiritiladi. Yangi email bo'lsa hisob yaratiladi. */
class EmailCodeController extends Controller
{
    private const SESSION_KEY = 'login_code.email';

    public function create(): View
    {
        return view('pages.auth.code-request');
    }

    public function store(Request $request, LoginCodeService $codes): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:255']]);
        $email = LoginCodeService::normalize($data['email']);

        $codes->issue($email, $request->ip());

        $request->session()->put(self::SESSION_KEY, $email);

        return redirect()->route('login.code.verify')->with('status', __('flash.auth.code_sent', ['email' => $email]));
    }

    public function verifyForm(Request $request): View|RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (! is_string($email) || $email === '') {
            return redirect()->route('login.code');
        }

        return view('pages.auth.code-verify', ['email' => $email]);
    }

    public function verify(Request $request, LoginCodeService $codes, EmailSignInService $accounts, WebSignIn $signIn): RedirectResponse
    {
        $email = $request->session()->get(self::SESSION_KEY);

        if (! is_string($email) || $email === '') {
            return redirect()->route('login.code');
        }

        $digits = preg_replace('/\D+/', '', (string) $request->input('code')) ?? '';

        if (strlen($digits) !== OneTimeCode::LENGTH) {
            throw ValidationException::withMessages(['code' => __('flash.auth.code_required')]);
        }

        if (! $codes->verify($email, $digits)) {
            throw ValidationException::withMessages(['code' => __('flash.auth.code_invalid')]);
        }

        $user = $accounts->userFor($email);

        $request->session()->forget(self::SESSION_KEY);
        $signIn->login($request, $user);

        return redirect()->intended(route('home'));
    }
}
