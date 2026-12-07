<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Joriy foydalanuvchi va profil. */
class MeController extends ApiController
{
    public function show(Request $request): JsonResponse
    {
        return $this->respond((new UserResource($request->user()))->resolve($request));
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'locale' => ['sometimes', 'string', 'in:'.implode(',', (array) config('telegram.locales', ['uz', 'ru', 'en']))],
        ]);

        $request->user()->fill(collect($data)->except('locale')->all());
        if (isset($data['locale'])) {
            $request->user()->forceFill(['locale' => $data['locale']]);
        }
        $request->user()->save();

        return $this->respond((new UserResource($request->user()->refresh()))->resolve($request));
    }
}
