<?php

namespace App\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Checkout maydonlari qoidalari: sayt, Mini App va API bir xil tekshiradi. */
final class CheckoutRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(Request $request): array
    {
        $pinRule = config('geocoding.require_pin') ? 'required' : 'nullable';

        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'min:7', 'max:32', 'regex:/^[0-9+()\-\s]+$/'],
            'city' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:150'],
            'apartment' => ['nullable', 'string', 'max:50'],
            'delivery_method' => ['required', Rule::in(array_keys(config('shop.delivery_methods')))],
            'payment_method' => ['required', Rule::in(array_keys(config('shop.payment_methods')))],
            'note' => ['nullable', 'string', 'max:1000'],
            'apartment_id' => ['nullable', 'integer', 'exists:apartments,id'],
            'country' => ['nullable', 'string', 'max:80'],
            'country_code' => ['nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'region' => ['nullable', 'string', 'max:80'],
            'district' => ['nullable', 'string', 'max:80'],
            'house_number' => ['nullable', 'string', 'max:20'],
            'postcode' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\s]+$/'],
            'entrance' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:10'],
            'delivery_lat' => [$pinRule, 'numeric', 'between:-90,90', 'required_with:delivery_lng'],
            'delivery_lng' => [$pinRule, 'numeric', 'between:-180,180', 'required_with:delivery_lat', function (string $attribute, mixed $value, Closure $fail) use ($request): void {
                // (0, 0) odatda "joy tanlanmagan" belgisi, haqiqiy yetkazish manzili emas.
                if ((float) $value === 0.0 && (float) $request->input('delivery_lat') === 0.0) {
                    $fail(__('Please choose a real delivery location on the map.'));
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'delivery_lat.required' => __('Please drop a pin on the map to show where we should deliver.'),
            'delivery_lng.required' => __('Please drop a pin on the map to show where we should deliver.'),
        ];
    }
}
