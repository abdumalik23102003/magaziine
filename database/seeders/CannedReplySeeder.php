<?php

namespace Database\Seeders;

use App\Models\CannedReply;
use Illuminate\Database\Seeder;

class CannedReplySeeder extends Seeder
{
    /**
     * Idempotent: sarlavha + til bo'yicha updateOrCreate.
     */
    public function run(): void
    {
        foreach ($this->replies() as $locale => $items) {
            foreach ($items as $title => $body) {
                CannedReply::query()->updateOrCreate(
                    ['title' => $title, 'locale' => $locale],
                    ['body' => $body],
                );
            }
        }
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function replies(): array
    {
        return [
            'uz' => [
                'Salomlashish' => 'Assalomu alaykum! Magaziine yordam xizmati. Sizga qanday yordam bera olaman?',
                'Buyurtma qabul qilindi' => 'Buyurtmangiz qabul qilindi. Tez orada tayyorlashni boshlaymiz.',
                'Tayyorlanmoqda' => 'Buyurtmangiz hozir tayyorlanmoqda. Tayyor bo\'lishi bilan kuryerga topshiramiz.',
                'Kuryer yo\'lda' => 'Kuryer buyurtmangiz bilan yo\'lga chiqdi. Taxminan 20-30 daqiqada yetib boradi.',
                'Kechikish uchun uzr' => 'Kechikish uchun uzr so\'raymiz. Buyurtmangiz holatini hozir tekshiryapmiz, qisqa vaqtda xabar beramiz.',
                'Tovar yo\'q' => 'Afsuski, buyurtmangizdagi bir tovar hozir omborda yo\'q. O\'rniga o\'xshash tovar taklif qilsak maylimi yoki shu tovarsiz davom ettiramizmi?',
                'Manzilni aniqlashtirish' => 'Kuryer manzilni topishi uchun iltimos, uy, kirish, qavat va mo\'ljalni yozib yuboring.',
                'To\'lov usullari' => 'To\'lovni naqd pul yoki karta orqali kuryerga topshirishda amalga oshirish mumkin.',
                'Yetkazish narxi va vaqti' => 'Yetkazish narxi va vaqti manzilingizga bog\'liq. Buyurtma rasmiylashtirishda aniq summa va vaqt ko\'rsatiladi.',
                'Almashtirish va qaytarish' => 'Tovar sifatiga e\'tiroz bo\'lsa, buyurtma raqami va rasmini yuboring, 24 soat ichida hal qilamiz.',
                'Ish vaqti' => 'Yordam xizmati har kuni 09:00 dan 21:00 gacha ishlaydi. Yozishmalaringizga ish vaqtida javob beramiz.',
                'Yakun' => 'Murojaatingiz uchun rahmat! Boshqa savollar bo\'lsa, yozishdan tortinmang.',
            ],
            'ru' => [
                'Приветствие' => 'Здравствуйте! Служба поддержки Magaziine. Чем могу помочь?',
                'Заказ принят' => 'Ваш заказ принят. Скоро начнём его готовить.',
                'Готовится' => 'Ваш заказ сейчас готовится. Как только будет готов, передадим курьеру.',
                'Курьер в пути' => 'Курьер выехал с вашим заказом. Он будет примерно через 20-30 минут.',
                'Извинение за задержку' => 'Приносим извинения за задержку. Мы проверяем статус вашего заказа и скоро сообщим.',
                'Товара нет' => 'К сожалению, одного товара из вашего заказа сейчас нет на складе. Предложить похожий или продолжить без него?',
                'Уточнение адреса' => 'Чтобы курьер нашёл адрес, напишите, пожалуйста, дом, подъезд, этаж и ориентир.',
                'Способы оплаты' => 'Оплатить можно наличными или картой при передаче заказа курьеру.',
                'Стоимость и время доставки' => 'Стоимость и время доставки зависят от вашего адреса. Точная сумма и время показываются при оформлении заказа.',
                'Обмен и возврат' => 'Если есть претензии к качеству товара, пришлите номер заказа и фото, решим вопрос в течение 24 часов.',
                'Время работы' => 'Служба поддержки работает ежедневно с 09:00 до 21:00. Мы отвечаем на сообщения в рабочее время.',
                'Завершение' => 'Спасибо за обращение! Если появятся вопросы, пишите.',
            ],
            'en' => [
                'Greeting' => 'Hello! Magaziine support here. How can I help you?',
                'Order accepted' => 'Your order has been accepted. We will start preparing it shortly.',
                'Being prepared' => 'Your order is being prepared. We will hand it to the courier as soon as it is ready.',
                'Courier on the way' => 'The courier is on the way with your order. They should arrive in about 20-30 minutes.',
                'Apology for the delay' => 'We apologise for the delay. We are checking your order status and will update you shortly.',
                'Item out of stock' => 'Unfortunately, one item in your order is out of stock. Shall we offer a similar item, or continue without it?',
                'Clarify the address' => 'To help the courier find you, please send the building, entrance, floor and a landmark.',
                'Payment methods' => 'You can pay in cash or by card when the courier hands over your order.',
                'Delivery price and time' => 'Delivery price and time depend on your address. The exact amount and time are shown at checkout.',
                'Exchange and return' => 'If you have a quality complaint, send the order number and a photo and we will resolve it within 24 hours.',
                'Working hours' => 'Support works every day from 09:00 to 21:00. We reply to messages during working hours.',
                'Closing' => 'Thank you for contacting us! Feel free to write if you have more questions.',
            ],
        ];
    }
}
