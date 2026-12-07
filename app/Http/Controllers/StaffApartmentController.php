<?php

namespace App\Http\Controllers;

use App\Services\Apartments\ApartmentContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Xodim (admin panelda) ish nuqtasini yoki "Hamma punkt" ni tanlaydi: ro'yxatlar shu bo'yicha filtrlanadi. */
class StaffApartmentController extends Controller
{
    public function __invoke(Request $request, ApartmentContext $context): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user?->isStaff(), 403);

        $value = (string) $request->input('apartment', 'all');

        if ($value === 'all') {
            $context->clear();
        } else {
            abort_unless(ctype_digit($value) && $context->select($user, (int) $value), 403);
        }

        return redirect()->back();
    }
}
