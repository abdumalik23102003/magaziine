<?php

namespace App\Http\Resources\Api;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $token = $request->attributes->get('api_token');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'role' => $this->role->value,
            'locale' => $this->locale,
            'is_active' => (bool) $this->is_active,
            'is_courier' => $this->isCourier(),
            'apartment_id' => $this->apartment_id,
            'abilities' => $this->when($token !== null, fn () => $token->abilities),
        ];
    }
}
