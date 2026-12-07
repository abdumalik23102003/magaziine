<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\User;
use App\Services\Couriers\CourierInviteService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CourierInviteTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private User $moderator;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->moderator = User::factory()->create();
        $this->moderator->forceFill(['role' => 'moderator'])->save();

        $this->person = User::factory()->create(['name' => 'Future Courier']);
        $this->person->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
    }

    private function invites(): CourierInviteService
    {
        return app(CourierInviteService::class);
    }

    /** @param  array<string, mixed>  $extra */
    private function say(string $text, array $extra = [], int $from = 555): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => $extra + [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function sendContact(string $phone, int $owner = 555): void
    {
        $this->say('', ['contact' => ['user_id' => $owner, 'phone_number' => $phone]]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    // ---- Servis ----

    public function test_an_invite_stores_only_the_hash_and_lasts_24_hours(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->assertSame(40, strlen($issued['token']));
        $this->assertSame('https://t.me/shop_bot?start=courier_'.$issued['token'], $issued['url']);
        $this->assertSame(hash('sha256', $issued['token']), $issued['invite']->token_hash);
        $this->assertNotSame($issued['token'], $issued['invite']->token_hash);
        $this->assertTrue($issued['invite']->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->assertSame($this->moderator->id, $issued['invite']->created_by);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.invite_created')->count());
        // Token audit jurnaliga tushmaydi.
        $this->assertStringNotContainsString($issued['token'], json_encode(AuditLog::query()->get()->toArray()));
    }

    public function test_accepting_an_invite_makes_a_courier_once(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $courier = $this->invites()->accept($issued['token'], $this->person, '+998 90 123 45 67');

        $this->assertSame($this->person->id, $courier->user_id);
        $this->assertSame($this->moderator->id, $courier->added_by);
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertSame($this->person->id, $issued['invite']->fresh()->used_by);
        $this->assertNull($this->invites()->peek($issued['token']));

        // Ikkinchi marta ishlamaydi (boshqa odamda ham).
        $other = User::factory()->create();
        try {
            $this->invites()->accept($issued['token'], $other, '+998 90 111 22 33');
            $this->fail('Ishlatilgan taklif qabul qilinmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('invite', $e->errors());
        }
        $this->assertSame(1, Courier::query()->count());
    }

    public function test_an_expired_or_unknown_invite_is_refused(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $issued['invite']->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->assertNull($this->invites()->peek($issued['token']));
        $this->assertNull($this->invites()->peek('not-a-real-token'));

        $this->expectException(ValidationException::class);
        $this->invites()->accept($issued['token'], $this->person, '+998901234567');
    }

    public function test_an_invite_dies_when_its_creator_loses_the_right_or_is_disabled(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $this->moderator->forceFill(['role' => 'operator'])->save();

        $this->assertNull($this->invites()->peek($issued['token']));

        $this->moderator->forceFill(['role' => 'moderator', 'is_active' => false])->save();
        $this->assertNull($this->invites()->peek($issued['token']));

        $this->expectException(ValidationException::class);
        $this->invites()->accept($issued['token'], $this->person, '+998901234567');
    }

    public function test_an_existing_courier_cannot_use_another_invite(): void
    {
        Courier::factory()->for($this->person)->create();
        $issued = $this->invites()->issue($this->moderator);

        try {
            $this->invites()->accept($issued['token'], $this->person, '+998901234567');
            $this->fail('Kuryer ikkinchi marta qo\'shilmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('user', $e->errors());
        }

        // Muvaffaqiyatsiz urinish taklifni "ishlatilgan" qilmaydi.
        $this->assertNull($issued['invite']->fresh()->used_at);
    }

    // ---- Bot ----

    public function test_the_invite_link_asks_for_a_phone_and_the_contact_makes_the_courier(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('invited to become a courier');
        $this->assertSame(0, Courier::query()->count());

        $this->sendContact('998901234567');

        $courier = Courier::query()->sole();
        $this->assertSame($this->person->id, $courier->user_id);
        $this->assertSame('+998901234567', $courier->phone);
        $this->assertSame($this->moderator->id, $courier->added_by);
        $this->assertTrue($this->person->fresh()->isCourier());
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertNotNull(CourierInvite::query()->sole()->used_at);
        $this->assertReplied('Welcome to the team');
    }

    public function test_a_typed_phone_works_and_a_bad_one_keeps_asking(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->say('hello');
        $this->assertReplied('Invalid phone number');
        $this->assertSame(0, Courier::query()->count());

        $this->say('+998 90 765 43 21');
        $this->assertSame('+998 90 765 43 21', Courier::query()->sole()->phone);
    }

    public function test_someone_elses_contact_is_not_accepted(): void
    {
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->sendContact('998901234567', owner: 999);

        $this->assertReplied('Please send your own phone number.');
        $this->assertSame(0, Courier::query()->count());
    }

    public function test_an_expired_invite_link_is_explained(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $issued['invite']->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->say('/start courier_'.$issued['token']);

        $this->assertReplied('expired or was already used');
        $this->assertSame(0, Courier::query()->count());
    }

    public function test_an_existing_or_blocked_courier_gets_a_clear_message(): void
    {
        $courier = Courier::factory()->for($this->person)->create();
        $issued = $this->invites()->issue($this->moderator);

        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('already a courier');

        $courier->forceFill(['status' => 'blocked'])->save();
        $this->say('/start courier_'.$issued['token']);
        $this->assertReplied('courier profile is blocked');
    }

    public function test_a_courier_still_uses_the_shop_as_a_customer(): void
    {
        $issued = $this->invites()->issue($this->moderator);
        $this->say('/start courier_'.$issued['token']);
        $this->sendContact('998901234567');

        $this->say('/cart');

        $this->assertReplied('Your cart is empty.');
        $this->assertSame($this->person->id, User::query()->where('telegram_id', 555)->value('id'));
    }
}
