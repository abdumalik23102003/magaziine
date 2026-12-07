<?php

namespace App\Http\Controllers;

use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Har kim o'z interfeys tilini tanlaydi: kirgan foydalanuvchida profilga (users.locale), mehmonda sessiyaga saqlanadi. */
class LocaleController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', 'string', Rule::in((array) config('app.locales'))],
        ]);

        $locale = (string) Settings::supported($validated['locale']);
        $request->session()->put('locale', $locale);
        $request->user()?->forceFill(['locale' => $locale])->save();

        return redirect()->back();
    }
}
