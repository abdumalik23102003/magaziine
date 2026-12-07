<?php

return [
    // label: lang kaliti (lang/*/site.php). auth: true = faqat kirganlarga, false = faqat mehmonlarga, kalit yo'q = hammaga. event = route o'rniga JS hodisasi.
    'pages' => [
        ['label' => 'site.menu.home', 'route' => 'home', 'icon' => 'bi-house'],
        ['label' => 'site.menu.catalog', 'route' => 'catalog.index', 'icon' => 'bi-grid'],
        ['label' => 'site.menu.brands', 'route' => 'brands.index', 'icon' => 'bi-award'],
        ['label' => 'site.menu.blog', 'route' => 'blog.index', 'icon' => 'bi-journal-text'],
        ['label' => 'site.menu.wishlist', 'route' => 'wishlist.show', 'icon' => 'bi-heart'],
        ['label' => 'site.menu.cart', 'route' => 'cart.show', 'icon' => 'bi-bag'],
        ['label' => 'site.menu.orders', 'route' => 'profile', 'fragment' => 'orders', 'auth' => true, 'icon' => 'bi-box-seam'],
        ['label' => 'site.menu.profile', 'route' => 'profile', 'auth' => true, 'icon' => 'bi-person'],
        ['label' => 'site.menu.login', 'route' => 'login', 'auth' => false, 'icon' => 'bi-box-arrow-in-right'],
        ['label' => 'site.menu.register', 'route' => 'register', 'auth' => false, 'icon' => 'bi-person-plus'],
        ['label' => 'site.menu.support', 'event' => 'support-chat:toggle', 'icon' => 'bi-chat-dots'],
    ],

    'featured_brands_limit' => 8,
    'latest_posts' => 3,
    'hide_empty_categories' => true,
    'cache_ttl' => 3600,
];
