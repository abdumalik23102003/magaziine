<?php

/* Izoh, javob va maqola matnlari: [uz, ru, en] ketma-ketligida emas, til kaliti bilan. */

return [
    'reviews' => [
        'uz' => ['Juda yangi va mazali, yana buyurtma beraman.', "Narxi o'rtacha, sifati yaxshi.", 'Kuryer tez yetkazdi, hammasi butun edi.', 'Rasmdagidek, hech qanday nuqson yo\'q.', 'Oilamga juda yoqdi.', 'Qadoqlash yaxshi, lekin biroz kichikroq kutgandim.', 'Har hafta shu yerdan olaman, ishonchli.', 'Mazasi zo\'r, tavsiya qilaman!', 'Chegirmada olgandim, juda qulay narx.', 'Yaxshi, lekin saqlash muddati qisqaroq ekan.'],
        'ru' => ['Очень свежее и вкусное, закажу ещё.', 'Цена средняя, качество хорошее.', 'Курьер привёз быстро, всё целое.', 'Как на фото, без нареканий.', 'Семье очень понравилось.', 'Упаковка хорошая, но ожидал побольше.', 'Беру здесь каждую неделю, надёжно.', 'Отличный вкус, рекомендую!', 'Брал по скидке, выгодная цена.', 'Хорошо, но срок хранения короче, чем ожидал.'],
        'en' => ['Very fresh and tasty, will order again.', 'Fair price, good quality.', 'The courier was fast and everything arrived intact.', 'Just like the photo, no complaints.', 'My family loved it.', 'Good packaging, though I expected a bit more.', 'I buy here every week, reliable.', 'Great taste, recommended!', 'Got it on discount, great price.', 'Good, but the shelf life is shorter than I hoped.'],
    ],
    'replies' => [
        'uz' => ['Rahmat, fikringiz biz uchun muhim!', 'Xaridingiz uchun rahmat, yana kutamiz.', 'Yaxshi fikr uchun rahmat, sifatni saqlashga harakat qilamiz.'],
        'ru' => ['Спасибо, ваше мнение очень важно для нас!', 'Благодарим за покупку, ждём снова.', 'Спасибо за отзыв, будем держать качество.'],
        'en' => ['Thank you, your feedback matters to us!', 'Thanks for your order, see you again.', 'Thanks for the kind words, we will keep the quality up.'],
    ],
    'posts' => [
        // [slug, tag, [sarlavha uz, ru, en], [qisqacha uz, ru, en], holat, necha kun oldin, brend, muallif]
        ['summer-fruit-bowls', 'seasonal', ['Yozgi meva idishlari uchun 10 ta g\'oya', '10 идей летних фруктовых чаш', 'Top 10 summer fruit bowls'], ['Sitrus, anor va laym: besh daqiqada vitaminli idish tayyorlang.', 'Цитрусы, гранат и лайм: витаминная чаша за пять минут.', 'Citrus, pomegranate and lime: a vitamin-packed bowl in five minutes.'], 'published', 9, null, 'admin'],
        ['why-broccoli', 'nutrition', ['Brokkoli nega haftada bir marta kerak', 'Почему брокколи нужна раз в неделю', 'Why broccoli deserves a weekly slot'], ['Tola, K vitamini va tez qovurish usuli.', 'Клетчатка, витамин K и быстрый способ запекания.', 'Fibre, vitamin K and a surprisingly fast roast.'], 'published', 4, 'FoodMart Farm', 'partner'],
        ['spring-harvest', 'seasonal', ['Bahor hosili taqvimi', 'Календарь весеннего урожая', 'Spring harvest calendar'], ['Keyingi sakkiz haftada qaysi mahsulotlar mavsumga kiradi.', 'Что поспеет в ближайшие восемь недель.', 'What is coming into season over the next eight weeks.'], 'pending', null, 'FoodMart Farm', 'partner'],
        ['honey-tasting', 'pantry', ['Asal degustatsiyasi', 'Дегустация мёда', 'Honey tasting notes'], ['Akatsiya, gul va yalpiz asali yonma-yon.', 'Акациевый, цветочный и тимьяновый мёд рядом.', 'Acacia, wildflower and thyme honey side by side.'], 'rejected', null, 'Golden Hive', 'admin'],
    ],
];
