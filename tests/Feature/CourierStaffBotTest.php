<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\OrderStatus;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\Order;
use App\Models\User;
use App\Services\Couriers\CourierInviteService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CourierStaffBotTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN_TG = 900;

    private const OPERATOR_TG = 901;

    private const PERSON_TG = 555;

    private int $update = 0;

    private User $admin;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->admin = $this->staff('admin', self::ADMIN_TG);
        $this->operator = $this->staff('operator', self::OPERATOR_TG);

        // Oddiy mijoz (kelajakdagi kuryer).
        $person = User::factory()->create(['name' => 'Future Courier']);
        $person->forceFill(['telegram_id' => self::PERSON_TG, 'locale' => 'en'])->save();
    }

    private function staff(string $role, int $telegramId): User
    {
        $user = User::factory()->create();
        $user->forceFill([
            'role' => $role,
            'staff_telegram_id' => $telegramId,
            'locale' => 'en',
        ])->save();

        return $user;
    }

    private function say(string $text, int $from = self::ADMIN_TG): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Tg', 'language_code' => 'en'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function press(string $data, int $from = self::ADMIN_TG): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'callback_query' => [
                'id' => 'cb'.$this->update,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Tg', 'language_code' => 'en'],
                'data' => $data,
                'message' => ['message_id' => 1, 'chat' => ['id' => $from, 'type' => 'private'], 'text' => 'screen'],
            ],
        ]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    private function assertNotReplied(string $needle): void
    {
        Http::assertNotSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    /** Yuborilgan tugmalardan birida shu callback_data bormi. */
    private function assertButton(string $callback): void
    {
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), '"callback_data":"'.$callback.'"'));
    }

    private function assertNoButton(string $callback): void
    {
        Http::assertNotSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), '"callback_data":"'.$callback.'"'));
    }

    private function courier(string $name = 'Jasur Kuryer', string $phone = '+998901112233'): Courier
    {
        return Courier::factory()->for(User::factory()->create(['name' => $name]))->create(['phone' => $phone]);
    }

    // ---- Menyu ko'rinishi ----

    public function test_a_linked_admin_opens_the_staff_menu_with_courier_buttons(): void
    {
        $this->say('/staff');

        $this->assertReplied('Staff menu');
        $this->assertButton('stn');
        $this->assertButton('stl:1');
        $this->assertButton('stu');
    }

    public function test_an_operator_sees_the_menu_but_no_courier_management(): void
    {
        $this->say('/staff', self::OPERATOR_TG);

        $this->assertReplied('Staff menu');
        $this->assertNoButton('stn');
        $this->assertNoButton('stl:1');
        $this->assertButton('stu');
    }

    public function test_an_ordinary_customer_gets_no_staff_menu(): void
    {
        $this->say('/staff', self::PERSON_TG);

        $this->assertNotReplied('Staff menu');
        $this->assertReplied('Pick a section');
    }

    public function test_the_start_screen_shows_the_staff_button_only_to_staff(): void
    {
        $this->say('/start', self::PERSON_TG);
        $this->assertNoButton('st');

        $this->say('/start', self::ADMIN_TG);
        $this->assertButton('st');
    }

    // ---- Kuryer qo'shish ----

    public function test_the_admin_creates_an_invite_and_the_courier_joins_with_it(): void
    {
        $this->press('stn');

        $this->assertSame(1, CourierInvite::query()->count());
        $this->assertSame($this->admin->id, CourierInvite::query()->sole()->created_by);

        $text = (string) Http::recorded()
            ->map(fn (array $pair): string => (string) ($pair[0]->data()['text'] ?? ''))
            ->filter(fn (string $text): bool => str_contains($text, 'start=courier_'))
            ->last();
        $this->assertSame(1, preg_match('#start=courier_([A-Za-z0-9]+)#', $text, $m), $text);
        // Havola "Yuborish" tugmasi bilan birga keladi.
        Http::assertSent(fn (Request $r) => str_contains(json_encode($r->data()['reply_markup'] ?? []), 't.me\/share\/url'));

        $this->say('/start courier_'.$m[1], self::PERSON_TG);
        $this->say('+998 90 123 45 67', self::PERSON_TG);

        $courier = Courier::query()->sole();
        $this->assertSame('+998 90 123 45 67', $courier->phone);
        $this->assertSame($this->admin->id, $courier->added_by);

        // Taklifni yaratgan xodim Telegramiga xabar oladi.
        Http::assertSent(fn (Request $r) => (int) ($r->data()['chat_id'] ?? 0) === self::ADMIN_TG
            && str_contains((string) ($r->data()['text'] ?? ''), 'became a courier'));
    }

    public function test_an_operator_cannot_create_invites_even_with_a_stale_button(): void
    {
        $this->press('stn', self::OPERATOR_TG);

        $this->assertReplied('This section is for staff only.');
        $this->assertSame(0, CourierInvite::query()->count());
    }

    public function test_a_customer_cannot_use_staff_buttons(): void
    {
        $courier = $this->courier();

        $this->press('stn', self::PERSON_TG);
        $this->press('stby:'.$courier->id, self::PERSON_TG);
        $this->press('stry:'.$courier->id, self::PERSON_TG);

        $this->assertSame(0, CourierInvite::query()->count());
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertNotNull(Courier::query()->find($courier->id));
    }

    // ---- Ro'yxat, karta, bloklash ----

    public function test_the_list_shows_couriers_and_paginates(): void
    {
        $couriers = collect(range(1, 9))->map(fn (int $i): Courier => $this->courier('Courier '.$i, '+99890000000'.$i));

        $this->press('stl:1');
        $this->assertButton('stl:2');
        // Eng yangisi birinchi sahifada, eng eskisi ikkinchida.
        $this->assertButton('stv:'.$couriers->last()->id);
        $this->assertNoButton('stv:'.$couriers->first()->id);

        $this->press('stl:2');
        $this->assertButton('stv:'.$couriers->first()->id);
    }

    public function test_an_empty_list_has_a_hint(): void
    {
        $this->press('stl:1');

        $this->assertReplied('No couriers yet');
    }

    public function test_the_card_shows_the_courier_details(): void
    {
        $courier = $this->courier();

        $this->press('stv:'.$courier->id);

        $this->assertReplied('Jasur Kuryer');
        $this->assertReplied('+998901112233');
        $this->assertReplied('active');
        $this->assertButton('stb:'.$courier->id);
        $this->assertButton('str:'.$courier->id);
    }

    public function test_blocking_and_unblocking_need_a_confirmation(): void
    {
        $courier = $this->courier();

        $this->press('stb:'.$courier->id);
        $this->assertReplied('Block ');
        // Tasdiqsiz hech narsa o'zgarmaydi.
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);

        $this->press('stby:'.$courier->id);
        $this->assertSame(CourierStatus::Blocked, $courier->fresh()->status);
        $this->assertReplied('blocked');

        $this->press('stb:'.$courier->id);
        $this->assertReplied('Unblock ');
        $this->press('stby:'.$courier->id);
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
    }

    public function test_an_operator_cannot_block_a_courier(): void
    {
        $courier = $this->courier();

        $this->press('stby:'.$courier->id, self::OPERATOR_TG);
        $this->press('stry:'.$courier->id, self::OPERATOR_TG);

        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertNotNull(Courier::query()->find($courier->id));
        $this->assertReplied('This section is for staff only.');
    }

    public function test_a_courier_is_removed_but_not_while_delivering(): void
    {
        $busy = $this->courier('Busy One', '+998901000001');
        Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::OnTheWay,
            'total_price' => '10.00',
            'courier_id' => $busy->id,
        ]);

        $this->press('str:'.$busy->id);
        $this->assertReplied('Remove ');
        $this->press('stry:'.$busy->id);
        $this->assertReplied('has active orders');
        $this->assertNotNull(Courier::query()->find($busy->id));

        $free = $this->courier('Free One', '+998901000002');
        $this->press('stry:'.$free->id);

        $this->assertNull(Courier::query()->find($free->id));
        // Mijoz hisobi saqlanadi.
        $this->assertNotNull(User::query()->find($free->user_id));
    }

    public function test_an_unknown_courier_is_reported(): void
    {
        $this->press('stv:99999');

        $this->assertReplied('Courier not found.');
    }

    // ---- Uzish va rol o'zgarishi ----

    public function test_unlinking_asks_first_and_then_removes_the_staff_menu(): void
    {
        $this->press('stu');
        $this->assertReplied('Disconnect this Telegram');
        $this->assertSame(self::ADMIN_TG, (int) $this->admin->fresh()->staff_telegram_id);

        $this->press('stuy');
        $this->assertNull($this->admin->fresh()->staff_telegram_id);

        $this->say('/staff');
        $this->assertReplied('Pick a section');
    }

    public function test_losing_the_role_removes_access_immediately(): void
    {
        $this->admin->forceFill(['role' => 'customer'])->save();

        $this->press('stn');

        $this->assertReplied('This section is for staff only.');
        $this->assertSame(0, CourierInvite::query()->count());
    }

    public function test_the_invite_service_still_works_without_the_bot_username(): void
    {
        config(['telegram.bot_username' => '']);
        // Token faqat bot username bo'lmaganda ham beriladi.
        $issued = app(CourierInviteService::class)->issue($this->admin);

        $this->assertNull($issued['url']);
        $this->assertSame(40, strlen($issued['token']));
    }
}
