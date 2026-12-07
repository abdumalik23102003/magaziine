<?php

return [
    'label' => 'Punkt',
    'auto' => 'Avtomatik',
    'current' => 'Hozir: :name',
    'checkout' => [
        'title' => 'Eng yaqin punkt',
        'hint_pin' => "Xaritada manzilni belgilang, eng yaqin punktni ko'rsatamiz.",
        'choose' => 'Punkt',
        'nearest' => 'Eng yaqin punkt: :name, ~:km km, ~:min daqiqa',
        'chosen' => 'Tanlangan punkt: :name',
    ],
    'error' => [
        'no_location' => "Joylashuv aniqlanmadi: xaritada belgilang yoki punktni o'zingiz tanlang.",
        'no_apartment' => 'Hozircha punktlar sozlanmagan.',
        'out_of_radius' => 'Bu manzil hech bir punktning yetkazish hududiga kirmaydi.',
        'no_apartment_has_all' => "Bitta punktda hamma tovar yo'q. Yo'q tovarlar: :items",
    ],
];
