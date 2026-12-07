<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\Api\ApartmentResource;
use App\Models\Apartment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Admin: punktlar (apartments) CRUD. */
class AdminApartmentController extends ApiController
{
    public function index(): AnonymousResourceCollection
    {
        return ApartmentResource::collection(Apartment::query()->orderBy('name')->get());
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180', Rule::unique('apartments', 'lng')->where('lat', $request->input('lat'))],
            'radius_km' => ['nullable', 'numeric', 'min:0.5', 'max:200'],
            'timezone' => ['nullable', 'timezone:all'],
            'phone' => ['nullable', 'string', 'max:32'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $apartment = Apartment::query()->create($data + ['slug' => Str::slug($data['name']).'-'.Str::lower(Str::random(3)), 'radius_km' => 10, 'timezone' => 'Asia/Tashkent', 'is_active' => true]);

        return $this->respond((new ApartmentResource($apartment))->resolve(), 201);
    }

    public function update(Request $request, int $apartment): JsonResponse
    {
        $found = Apartment::query()->findOrFail($apartment);
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:255'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'lng' => ['sometimes', 'numeric', 'between:-180,180'],
            'radius_km' => ['sometimes', 'numeric', 'min:0.5', 'max:200'],
            'timezone' => ['sometimes', 'timezone:all'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $found->update($data);

        return $this->respond((new ApartmentResource($found->refresh()))->resolve());
    }
}
