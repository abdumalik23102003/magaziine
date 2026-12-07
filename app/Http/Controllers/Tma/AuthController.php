<?php

namespace App\Http\Controllers\Tma;

use App\Http\Controllers\Controller;
use App\Services\Accounts\TelegramAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function store(Request $request, TelegramAuthService $telegram): JsonResponse
    {
        $data = $request->validate(['init_data' => ['required', 'string', 'max:8192']]);

        $user = $telegram->userFor($telegram->verify($data['init_data']));

        $intended = $request->session()->pull('tma.intended');

        if ($telegram->login($request, $user)) {
            $intended = null;
        }

        return response()->json(['redirect' => $intended ?? route('tma.home')]);
    }
}
