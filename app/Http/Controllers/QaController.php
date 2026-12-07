<?php

namespace App\Http\Controllers;

use App\Services\Accounts\QaImpersonation;
use App\Support\Qa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** QA kirish/chiqish. QA o'chiq yoki productionda bo'lsa hamma narsa 404. */
class QaController extends Controller
{
    public function enter(string $token, QaImpersonation $qa): RedirectResponse
    {
        abort_unless(Qa::enabled(), 404);

        try {
            $url = $qa->consume($token);
        } catch (\DomainException) {
            abort(404);
        }

        return redirect($url);
    }

    public function stop(Request $request, QaImpersonation $qa): RedirectResponse
    {
        abort_unless(Qa::enabled(), 404);

        $admin = $qa->stop();

        return $admin !== null ? redirect('/admin') : redirect('/');
    }
}
