<?php

namespace Tests\Feature;

use App\Filament\Pages\StaffTelegram;
use App\Models\AuditLog;
use App\Models\TelegramToken;
use App\Models\User;
use App\Services\Accounts\StaffTelegramService;
use App\Services\Telegram\Bot\BotKernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierStaffLinkTest extends TestCase
{
    use RefreshDatabase;

    private int $update = 0;

    private User $admin;

    private User $person;

    protected function setUp(): void
    {
        parent::setUp();

        config(['telegram.bot_token' => '123456:TEST', 'telegram.bot_username' => 'shop_bot']);

        Http::preventStrayRequests();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->admin = $this->staff('admin');

        $this->person = User::factory()->create(['name' => 'Staff Person']);
        $this->person->forceFill(['telegram_id' => 555, 'locale' => 'en'])->save();
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function service(): StaffTelegramService
    {
        return app(StaffTelegramService::class);
    }

    private function say(string $text, int $from = 555): void
    {
        app(BotKernel::class)->handle([
            'update_id' => ++$this->update,
            'message' => [
                'message_id' => 1,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Bot', 'language_code' => 'en'],
                'chat' => ['id' => $from, 'type' => 'private'],
                'text' => $text,
            ],
        ]);
    }

    private function assertReplied(string $needle): void
    {
        Http::assertSent(fn (Request $r) => str_contains((string) ($r->data()['text'] ?? ''), $needle));
    }

    // ---- Servis ----

    public function test_staff_gets_a_one_time_code_stored_as_a_hash(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->assertSame('https://t.me/shop_bot?start=staff_'.$issued['token'], $issued['url']);
        $token = TelegramToken::query()->where('user_id', $this->admin->id)->where('purpose', 'staff')->sole();
        $this->assertSame(hash('sha256', $issued['token']), $token->token_hash);
        $this->assertTrue($token->expires_at->between(now()->addMinutes(9), now()->addMinutes(11)));
    }

    public function test_only_active_staff_can_get_a_code(): void
    {
        foreach ([User::factory()->create(), $this->staff('partner')] as $user) {
            try {
                $this->service()->issue($user);
                $this->fail('Kod berilmasligi kerak edi.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('staff', $e->errors());
            }
        }

        $disabled = $this->staff('operator');
        $disabled->forceFill(['is_active' => false])->save();
        $this->expectException(ValidationException::class);
        $this->service()->issue($disabled);
    }

    public function test_linking_sets_the_staff_telegram_and_leaves_the_customer_telegram_alone(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->service()->link($issued['token'], 900, 'boss');

        $admin = $this->admin->fresh();
        $this->assertSame(900, (int) $admin->staff_telegram_id);
        $this->assertSame('boss', $admin->staff_telegram_username);
        // Xodim hisobining mijoz telegram_id si bo'sh qoladi.
        $this->assertNull($admin->telegram_id);
        $this->assertSame(1, AuditLog::query()->where('action', 'staff.telegram_linked')->count());
        $this->assertTrue($this->service()->staffFor(900)->is($admin));
    }

    public function test_a_code_works_once_and_expires(): void
    {
        $issued = $this->service()->issue($this->admin);
        $this->service()->link($issued['token'], 900);

        try {
            $this->service()->link($issued['token'], 901);
            $this->fail('Ishlatilgan kod qabul qilinmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('staff', $e->errors());
        }

        $second = $this->service()->issue($this->staff('operator'));
        TelegramToken::query()->where('token_hash', hash('sha256', $second['token']))->update(['expires_at' => now()->subMinute()]);

        $this->expectException(ValidationException::class);
        $this->service()->link($second['token'], 902);
    }

    public function test_one_telegram_cannot_serve_two_staff_accounts(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900);
        $other = $this->staff('moderator');
        $issued = $this->service()->issue($other);

        try {
            $this->service()->link($issued['token'], 900);
            $this->fail('Bitta Telegram ikkita xodimga ulanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('staff', $e->errors());
        }

        $this->assertNull($other->fresh()->staff_telegram_id);
        // Muvaffaqiyatsiz urinish kodni yoqib yubormaydi.
        $this->assertNull(TelegramToken::query()->where('token_hash', hash('sha256', $issued['token']))->value('used_at'));
    }

    public function test_a_role_change_or_deactivation_removes_the_staff_menu(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900);
        $this->assertNotNull($this->service()->staffFor(900));

        $this->admin->forceFill(['role' => 'customer'])->save();
        $this->assertNull($this->service()->staffFor(900));

        $this->admin->forceFill(['role' => 'operator', 'is_active' => false])->save();
        $this->assertNull($this->service()->staffFor(900));
        $this->assertNull($this->service()->staffFor(12345));
    }

    public function test_unlinking_clears_the_telegram_and_pending_codes(): void
    {
        $this->service()->link($this->service()->issue($this->admin)['token'], 900, 'boss');
        $this->service()->issue($this->admin);

        $this->service()->unlink($this->admin->fresh());

        $admin = $this->admin->fresh();
        $this->assertNull($admin->staff_telegram_id);
        $this->assertNull($admin->staff_telegram_username);
        $this->assertSame(0, TelegramToken::query()->where('user_id', $admin->id)->where('purpose', 'staff')->count());
        $this->assertNull($this->service()->staffFor(900));
    }

    // ---- Bot ----

    public function test_the_start_link_binds_the_staff_telegram_without_touching_the_customer_account(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->say('/start staff_'.$issued['token']);

        $admin = $this->admin->fresh();
        $this->assertSame(555, (int) $admin->staff_telegram_id);
        $this->assertNull($admin->telegram_id);
        // Odamning mijoz hisobi o'z joyida.
        $this->assertSame(555, (int) $this->person->fresh()->telegram_id);
        $this->assertSame('customer', $this->person->fresh()->role->value);
        $this->assertReplied('now your staff Telegram');
    }

    public function test_the_staff_command_with_a_code_also_links(): void
    {
        $issued = $this->service()->issue($this->admin);

        $this->say('/staff '.$issued['token']);

        $this->assertSame(555, (int) $this->admin->fresh()->staff_telegram_id);
    }

    public function test_a_bad_code_is_explained_and_links_nothing(): void
    {
        $this->say('/start staff_nonsense');

        $this->assertReplied('Not linked');
        $this->assertSame(0, User::query()->whereNotNull('staff_telegram_id')->count());
    }

    public function test_a_staff_account_with_its_own_telegram_id_is_still_refused_by_the_bot(): void
    {
        $operator = $this->staff('operator');
        $operator->forceFill(['telegram_id' => 888])->save();

        $this->say('/start', from: 888);

        $this->assertReplied('Staff and partner accounts do not use the bot');
    }

    // ---- Panel ----

    public function test_the_page_is_for_staff_only(): void
    {
        foreach (['admin', 'moderator', 'operator'] as $role) {
            $this->actingAs($this->staff($role))->get('/admin/staff-telegram')->assertOk();
        }

        $this->actingAs(User::factory()->create())->get('/admin/staff-telegram')->assertForbidden();
        $this->actingAs($this->staff('partner'))->get('/admin/staff-telegram')->assertForbidden();
    }

    public function test_the_page_creates_a_link_and_disconnects(): void
    {
        $this->actingAs($this->admin);

        $page = Livewire::test(StaffTelegram::class)->callAction('connect');

        $this->assertStringStartsWith('https://t.me/shop_bot?start=staff_', (string) $page->get('link'));
        $this->assertSame(1, TelegramToken::query()->where('user_id', $this->admin->id)->where('purpose', 'staff')->count());

        $this->service()->link($this->service()->issue($this->admin)['token'], 900);

        Livewire::test(StaffTelegram::class)->callAction('disconnect');

        $this->assertNull($this->admin->fresh()->staff_telegram_id);
    }
}
