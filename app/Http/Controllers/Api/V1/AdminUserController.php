<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserRole;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Admin: foydalanuvchilar ro'yxati, rol va faollikni o'zgartirish. */
class AdminUserController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', Rule::enum(UserRole::class)]]);

        $query = User::query()->latest('id');
        $query->when($request->query('role'), fn ($q, string $role) => $q->where('role', $role));
        $query->when(trim((string) $request->query('q')) !== '', function ($q) use ($request): void {
            $like = '%'.addcslashes(trim((string) $request->query('q')), '%_\\').'%';
            $q->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
        });

        return UserResource::collection($query->paginate($this->perPage($request)));
    }

    public function show(Request $request, int $user): JsonResponse
    {
        return $this->respond((new UserResource(User::query()->findOrFail($user)))->resolve($request));
    }

    public function update(Request $request, int $user): JsonResponse
    {
        $found = User::query()->findOrFail($user);
        $data = $request->validate([
            'role' => ['sometimes', Rule::enum(UserRole::class)],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if ($found->is($request->user()) && ((isset($data['role']) && $data['role'] !== UserRole::Admin->value) || (isset($data['is_active']) && ! $data['is_active']))) {
            throw ValidationException::withMessages(['user' => __('You cannot demote or deactivate your own account.')]);
        }

        $found->forceFill($data)->save();

        return $this->respond((new UserResource($found->refresh()))->resolve($request));
    }
}
