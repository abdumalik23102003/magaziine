<?php

return [
    'label' => 'Point',
    'auto' => 'Automatic',
    'current' => 'Now: :name',
    'checkout' => [
        'title' => 'Nearest point',
        'hint_pin' => 'Drop a pin on the map and we will show the nearest point.',
        'choose' => 'Point',
        'nearest' => 'Nearest point: :name, ~:km km, ~:min min',
        'chosen' => 'Selected point: :name',
    ],
    'error' => [
        'no_location' => 'We could not find your location: drop a pin or choose a point yourself.',
        'no_apartment' => 'No points are set up yet.',
        'out_of_radius' => 'This address is outside every point delivery area.',
        'no_apartment_has_all' => 'No single point has all the items. Missing: :items',
    ],
];
