<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Services\Orders\WishlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(Request $request, WishlistService $wishlist): View
    {
        $user = $request->user();

        $orders = $user->orders()->withCount('items')->latest('id')->paginate(6)->withQueryString();

        $spent = $user->orders()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total_price');

        return view('pages.profile', [
            'user' => $user,
            'orders' => $orders,
            'stats' => [
                'orders' => $user->orders()->count(),
                'spent' => number_format((float) $spent, 2, '.', ''),
                'saved' => $wishlist->products()->count(),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // Email bu yerda o'zgarmaydi: u kod bilan tasdiqlanib almashadi (ProfileEmailController).
            'phone' => ['nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'address' => ['nullable', 'string', 'max:255'],
        ]);

        $user->fill($data)->save();

        return back()->with('status', __('flash.profile.updated'));
    }

    public function password(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            // Telegramda ochilgan hisobda eski parol yo'q.
            'current_password' => $user->has_password ? ['required', 'current_password'] : ['nullable'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $user->forceFill(['password' => $data['password'], 'has_password' => true])->save();

        return back()->with('status', __('flash.profile.password'));
    }
}
