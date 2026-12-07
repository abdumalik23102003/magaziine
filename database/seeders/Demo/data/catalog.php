<?php

/*
 * Demo katalog. Har matn [uz, ru, en]. Slug inglizcha nomdan olinadi (til o'zgarsa ham bir xil qoladi).
 * Mahsulot: [slug, nom, kichik kategoriya slugi, brend, birlik, [[variant, narx (so'm), chegirma %]], holat]
 * Holat: null | 'out' (qoldiq 0) | 'inactive' | 'pending' | 'rejected' | 'solo' (faqat bitta punktda)
 */

return [
    'categories' => [
        // slug => [nom, ikon, [kichik kategoriyalar: slug => nom]]
        'fruits-vegetables' => [['Meva va sabzavotlar', 'Фрукты и овощи', 'Fruits & Vegetables'], 'icon-vegetables-broccoli.png', [
            'fresh-fruits' => ['Yangi mevalar', 'Свежие фрукты', 'Fresh Fruits'],
            'vegetables' => ['Sabzavotlar', 'Овощи', 'Vegetables'],
            'greens-herbs' => ["Ko'katlar", 'Зелень', 'Greens & Herbs'],
        ]],
        'dairy-eggs' => [['Sut mahsulotlari va tuxum', 'Молочные продукты и яйца', 'Dairy & Eggs'], 'icon-soft-drinks-bottle.png', [
            'milk' => ['Sut', 'Молоко', 'Milk'],
            'yogurt-kefir' => ['Yogurt va kefir', 'Йогурт и кефир', 'Yogurt & Kefir'],
            'cheese-eggs' => ['Pishloq va tuxum', 'Сыр и яйца', 'Cheese & Eggs'],
        ]],
        'bakery' => [['Non va qandolat', 'Выпечка', 'Bakery'], 'icon-bread-baguette.png', [
            'bread' => ['Non', 'Хлеб', 'Bread'],
            'pastry' => ['Shirinliklar', 'Сладкая выпечка', 'Pastry'],
            'biscuits' => ['Pechenye', 'Печенье', 'Biscuits'],
        ]],
        'beverages' => [['Ichimliklar', 'Напитки', 'Beverages'], 'icon-wine-glass-bottle.png', [
            'juices' => ['Sharbatlar', 'Соки', 'Juices'],
            'water-soda' => ['Suv va gazli ichimliklar', 'Вода и газировка', 'Water & Soda'],
            'tea-coffee' => ['Choy va kofe', 'Чай и кофе', 'Tea & Coffee'],
        ]],
        'pantry' => [['Oziq-ovqat zaxirasi', 'Бакалея', 'Pantry'], 'icon-bread-herb-flour.png', [
            'honey-jam' => ['Asal va murabbo', 'Мёд и варенье', 'Honey & Jam'],
            'grains-pasta' => ['Yorma va makaron', 'Крупы и макароны', 'Grains & Pasta'],
            'sauces-spices' => ['Sous va ziravorlar', 'Соусы и специи', 'Sauces & Spices'],
        ]],
        'meat-fish' => [["Go'sht va baliq", 'Мясо и рыба', 'Meat & Fish'], 'icon-animal-products-drumsticks.png', [
            'meat' => ["Go'sht", 'Мясо', 'Meat'],
            'fish-seafood' => ['Baliq va dengiz mahsulotlari', 'Рыба и морепродукты', 'Fish & Seafood'],
            'sausages' => ['Kolbasa mahsulotlari', 'Колбасные изделия', 'Sausages'], // ataylab bo'sh: bo'sh holat UI'si uchun
        ]],
    ],

    'brands' => [
        // nom => [shior, featured, hamkor]
        'FoodMart Farm' => [["O'z dalamizdan to'g'ridan-to'g'ri", 'Прямо с наших полей', 'Straight from our own fields'], true, true],
        'Alpine Fresh' => [["Tog'dagi rezavorlar va yangi ko'katlar", 'Горные ягоды и свежая зелень', 'Mountain-grown berries and crisp greens'], true, false],
        'Golden Hive' => [['Xom asal va sekin pishirilgan shirinliklar', 'Сырой мёд и выпечка медленного запекания', 'Raw honey and slow-baked treats'], false, false],
        'Green Valley Dairy' => [['Tongda shishaga quyilgan ferma suti', 'Фермерское молоко, разлитое на рассвете', 'Farm milk, bottled at dawn'], false, false],
        'Sunrise Bakery' => [['Shahar uyg\'onmasdan pishirilgan', 'Выпечка до пробуждения города', 'Baked before the city wakes up'], false, false],
        'Citrus Grove' => [['Shishadagi sovuq siqilgan quyosh', 'Холодный отжим в бутылке', 'Cold-pressed sunshine in a bottle'], false, false],
        'Ocean Catch' => [['Barqaror ovlangan dengiz mahsulotlari', 'Рыба и морепродукты устойчивого лова', 'Sustainably caught seafood'], false, false],
        'Steppe Grill' => [["Yaylovda boqilgan sifatli go'sht", 'Качественное мясо пастбищного откорма', 'Quality pasture-raised meat'], false, false],
    ],

    'products' => [
        ['hass-avocados', ['Avokado Hass', 'Авокадо Хасс', 'Hass Avocados'], 'fresh-fruits', 'FoodMart Farm', 'pcs', [['4 dona', 48000, 25], ['8 dona', 87000, 30]], null],
        ['alpine-raspberries', ['Alp malinasi', 'Альпийская малина', 'Alpine Raspberries'], 'fresh-fruits', 'Alpine Fresh', 'kg', [['500 g', 36000, 15], ['1 kg', 69000, null]], null],
        ['bananas', ['Banan', 'Бананы', 'Bananas'], 'fresh-fruits', 'FoodMart Farm', 'kg', [['1 kg', 16000, null], ['3 kg', 43000, 10]], null],
        ['strawberries', ['Qulupnay', 'Клубника', 'Strawberries'], 'fresh-fruits', 'Alpine Fresh', 'kg', [['500 g', 30500, null]], 'out'],
        ['cucumbers', ['Bodring', 'Огурцы', 'Cucumbers'], 'vegetables', 'FoodMart Farm', 'kg', [['1 kg', 18500, null]], null],
        ['cherry-tomatoes', ['Cherri pomidor', 'Помидоры черри', 'Cherry Tomatoes'], 'vegetables', 'FoodMart Farm', 'kg', [['500 g', 33500, 30], ['1 kg', 60000, 30]], null],
        ['garden-tomatoes', ["Bog' pomidori", 'Грядочные помидоры', 'Garden Tomatoes'], 'vegetables', 'Alpine Fresh', 'kg', [['1 kg', 47000, null]], null],
        ['carrots', ['Sabzi', 'Морковь', 'Carrots'], 'vegetables', 'FoodMart Farm', 'kg', [['1 kg', 9000, null]], null],
        ['herb-bundle', ["Ko'kat dastasi", 'Пучок зелени', 'Fresh Herb Bundle'], 'greens-herbs', 'FoodMart Farm', 'pcs', [['1 dasta', 12000, null]], null],
        ['baby-spinach', ['Yosh shpinat', 'Молодой шпинат', 'Baby Spinach'], 'greens-herbs', 'Alpine Fresh', 'pcs', [['200 g', 15000, null]], 'pending'],

        ['whole-milk', ["To'liq yog'li sut", 'Цельное молоко', 'Whole Milk'], 'milk', 'Green Valley Dairy', 'l', [['1 l', 17000, null], ['2 dona', 33500, 17]], null],
        ['semi-skimmed-milk', ["Yog'i kamaytirilgan sut", 'Молоко пониженной жирности', 'Semi-Skimmed Milk'], 'milk', 'Green Valley Dairy', 'l', [['1 l', 15500, null]], null],
        ['oat-drink', ['Jo\'xori ichimligi', 'Овсяный напиток', 'Oat Drink'], 'milk', 'Green Valley Dairy', 'l', [['1 l', 22500, 10]], null],
        ['natural-yogurt', ['Tabiiy yogurt', 'Натуральный йогурт', 'Natural Yogurt'], 'yogurt-kefir', 'Green Valley Dairy', 'pcs', [['500 g', 14000, null]], null],
        ['kefir', ['Kefir', 'Кефир', 'Kefir'], 'yogurt-kefir', 'Green Valley Dairy', 'l', [['1 l', 13500, null]], null],
        ['peach-yogurt-drink', ['Shaftolili ichimlik yogurt', 'Персиковый питьевой йогурт', 'Peach Yogurt Drink'], 'yogurt-kefir', 'Green Valley Dairy', 'pcs', [['330 ml', 9000, 20]], null],
        ['farm-eggs', ['Ferma tuxumi', 'Фермерские яйца', 'Farm Eggs'], 'cheese-eggs', 'FoodMart Farm', 'pcs', [['10 dona', 22000, null], ['30 dona', 60000, 8]], null],
        ['cottage-cheese', ['Tvorog', 'Творог', 'Cottage Cheese'], 'cheese-eggs', 'Green Valley Dairy', 'pcs', [['400 g', 21000, null]], 'out'],
        ['hard-cheese', ['Qattiq pishloq', 'Твёрдый сыр', 'Hard Cheese'], 'cheese-eggs', 'Green Valley Dairy', 'pcs', [['300 g', 56000, 12]], null],

        ['village-bread', ['Qishloq noni', 'Деревенский хлеб', 'Village Bread'], 'bread', 'Sunrise Bakery', 'pcs', [['1 dona', 6000, null]], null],
        ['baguette', ['Bagetka', 'Багет', 'Baguette'], 'bread', 'Sunrise Bakery', 'pcs', [['1 dona', 9000, null]], null],
        ['whole-grain-loaf', ['Butun donli non', 'Цельнозерновой хлеб', 'Whole Grain Loaf'], 'bread', 'Sunrise Bakery', 'pcs', [['1 dona', 11000, 10]], null],
        ['croissant', ['Kruassan', 'Круассан', 'Croissant'], 'pastry', 'Sunrise Bakery', 'pcs', [['1 dona', 12000, null]], null],
        ['cinnamon-roll', ['Dolchinli bulochka', 'Булочка с корицей', 'Cinnamon Roll'], 'pastry', 'Sunrise Bakery', 'pcs', [['1 dona', 14000, 15]], null],
        ['almond-shortbread', ['Bodomli pechenye', 'Миндальное песочное печенье', 'Almond Shortbread'], 'pastry', 'Golden Hive', 'pcs', [['200 g', 35000, 10]], null],
        ['butter-biscuits', ["Sariyog'li pechenye", 'Сливочное печенье', 'Butter Biscuits'], 'biscuits', 'Sunrise Bakery', 'pcs', [['250 g', 26500, 15]], null],
        ['oat-honey-cookies', ["Jo'xori va asalli pechenye", 'Овсяное печенье с мёдом', 'Oat & Honey Cookies'], 'biscuits', 'Golden Hive', 'pcs', [['300 g', 31000, null]], null],
        ['seasonal-gingerbread', ['Mavsumiy zanjabilli pechenye', 'Сезонный пряник', 'Seasonal Gingerbread'], 'biscuits', 'Sunrise Bakery', 'pcs', [['250 g', 29000, null]], 'inactive'],

        ['orange-juice', ['Apelsin sharbati', 'Апельсиновый сок', 'Orange Juice'], 'juices', 'Citrus Grove', 'l', [['1 l', 34000, null], ['250 ml', 13000, null]], null],
        ['citrus-blend', ['Sitrus aralashmasi', 'Цитрусовый микс', 'Citrus Blend'], 'juices', 'Citrus Grove', 'l', [['750 ml', 27000, 20]], null],
        ['apple-juice', ['Olma sharbati', 'Яблочный сок', 'Apple Juice'], 'juices', 'Citrus Grove', 'l', [['1 l', 22000, null]], null],
        ['mineral-water', ['Mineral suv', 'Минеральная вода', 'Mineral Water'], 'water-soda', 'Alpine Fresh', 'l', [['1.5 l', 5000, null], ['6 dona', 27000, 10]], null],
        ['lemonade', ['Limonad', 'Лимонад', 'Lemonade'], 'water-soda', 'Citrus Grove', 'l', [['1 l', 11000, 15]], null],
        ['sparkling-water', ['Gazli suv', 'Газированная вода', 'Sparkling Water'], 'water-soda', 'Alpine Fresh', 'l', [['1 l', 6000, null]], null],
        ['green-tea', ['Yashil choy', 'Зелёный чай', 'Green Tea'], 'tea-coffee', 'Golden Hive', 'pcs', [['100 g', 28000, null]], null],
        ['ground-coffee', ['Maydalangan kofe', 'Молотый кофе', 'Ground Coffee'], 'tea-coffee', 'Golden Hive', 'pcs', [['250 g', 62000, 10]], null],

        ['wildflower-honey', ['Gul asali', 'Цветочный мёд', 'Wildflower Honey'], 'honey-jam', 'Golden Hive', 'pcs', [['350 g', 71000, null], ['700 g', 124000, 8]], null],
        ['acacia-honey', ['Akatsiya asali', 'Акациевый мёд', 'Acacia Honey'], 'honey-jam', 'Golden Hive', 'pcs', [['400 g', 78500, null]], null],
        ['strawberry-jam', ['Qulupnay murabbosi', 'Клубничное варенье', 'Strawberry Jam'], 'honey-jam', 'Alpine Fresh', 'pcs', [['380 g', 24000, 10]], null],
        ['buckwheat', ['Grechka', 'Гречка', 'Buckwheat'], 'grains-pasta', 'FoodMart Farm', 'kg', [['1 kg', 18000, null]], null],
        ['basmati-rice', ['Basmati guruchi', 'Рис басмати', 'Basmati Rice'], 'grains-pasta', 'FoodMart Farm', 'kg', [['1 kg', 32000, 12]], null],
        ['spaghetti', ['Spagetti', 'Спагетти', 'Spaghetti'], 'grains-pasta', 'Sunrise Bakery', 'pcs', [['500 g', 11000, null]], null],
        ['tomato-ketchup', ['Pomidor ketchupi', 'Томатный кетчуп', 'Tomato Ketchup'], 'sauces-spices', 'FoodMart Farm', 'pcs', [['500 g', 20000, 17]], null],
        ['dried-herb-blend', ["Quritilgan ko'katlar aralashmasi", 'Смесь сушёных трав', 'Dried Herb Blend'], 'sauces-spices', 'FoodMart Farm', 'pcs', [['60 g', 45000, null]], 'rejected'],
        ['black-pepper', ['Qora murch', 'Чёрный перец', 'Black Pepper'], 'sauces-spices', 'FoodMart Farm', 'pcs', [['50 g', 17000, null]], null],

        ['beef-steak', ["Mol go'shti steyki", 'Говяжий стейк', 'Beef Steak'], 'meat', 'Steppe Grill', 'kg', [['500 g', 98000, null]], null],
        ['chicken-breast', ["Tovuq ko'kragi", 'Куриная грудка', 'Chicken Breast'], 'meat', 'Steppe Grill', 'kg', [['1 kg', 48000, 10]], null],
        ['minced-lamb', ["Qo'y qiymasi", 'Бараний фарш', 'Minced Lamb'], 'meat', 'Steppe Grill', 'kg', [['500 g', 76000, null]], null],
        ['tuna-tin', ['Tuna konservasi', 'Тунец консервированный', 'Tuna Tin'], 'fish-seafood', 'Ocean Catch', 'pcs', [['160 g', 33000, 15]], null],
        ['smoked-salmon', ['Dudlangan losos', 'Копчёный лосось', 'Smoked Salmon'], 'fish-seafood', 'Ocean Catch', 'pcs', [['150 g', 85000, null]], 'solo'],
        ['rainbow-trout', ['Alabuga', 'Радужная форель', 'Rainbow Trout'], 'fish-seafood', 'Ocean Catch', 'kg', [['1 kg', 64000, null]], 'out'],
    ],
];
