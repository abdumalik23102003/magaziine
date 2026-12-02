<?php

namespace Tests\Feature;

use App\Filament\Pages\QaCenter;
use App\Models\QaMessage;
use App\Models\User;
use App\Services\Telegram\BotApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class QaOutboxTest extends TestCase
{
    use RefreshDatabase;

    public function test_fake_mode_writes_to_outbox_and_sends_nothing(): void
    {
        config(['qa.enabled' => true, 'qa.fake_telegram' => true, 'telegram.bot_token' => '']);
        Http::fake();

        $result = app(BotApi::class)->sendMessage(9000000001, '<b>Salom</b> dunyo', [
            'inline_keyboard' => [[['text' => 'Ochish', 'callback_data' => 'x']]],
        ]);

        Http::assertNothingSent();
        $this->assertTrue($result['ok']);
        $this->assertGreaterThan(0, $result['result']['message_id']);

        $message = QaMessage::query()->firstOrFail();
        $this->assertSame('9000000001', $message->chat_id);
        $this->assertSame('sendMessage', $message->method);
        $this->assertSame('Salom dunyo', $message->plainText());
        $this->assertSame(['Ochish'], $message->buttonLabels());
    }

    public function test_real_request_is_sent_when_qa_is_disabled(): void
    {
        config(['qa.enabled' => false, 'qa.fake_telegram' => true, 'telegram.bot_token' => 'test-token']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 5]])]);

        $result = app(BotApi::class)->sendMessage(1, 'Salom');

        Http::assertSentCount(1);
        $this->assertSame(5, $result['result']['message_id']);
        $this->assertSame(0, QaMessage::query()->count());
    }

    public function test_real_request_is_sent_when_fake_flag_is_off(): void
    {
        config(['qa.enabled' => true, 'qa.fake_telegram' => false, 'telegram.bot_token' => 'test-token']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 7]])]);

        app(BotApi::class)->sendMessage(1, 'Salom');

        Http::assertSentCount(1);
        $this->assertSame(0, QaMessage::query()->count());
    }

    public function test_non_message_calls_are_not_logged_in_fake_mode(): void
    {
        config(['qa.enabled' => true, 'qa.fake_telegram' => true, 'telegram.bot_token' => '']);
        Http::fake();

        $result = app(BotApi::class)->call('getMe');

        Http::assertNothingSent();
        $this->assertTrue($result['ok']);
        $this->assertSame(0, QaMessage::query()->count());
    }

    public function test_qa_center_shows_who_got_what_and_can_clear(): void
    {
        config(['qa.enabled' => true, 'qa.fake_telegram' => true, 'telegram.bot_token' => '']);

        User::factory()->create(['name' => 'Test Mijoz Outbox', 'telegram_id' => 9000000002]);
        app(BotApi::class)->sendMessage(9000000002, 'Buyurtmangiz yo\'lda');

        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-center')
            ->assertOk()
            ->assertSee('Test Mijoz Outbox')
            ->assertSee('Buyurtmangiz');

        Livewire::test(QaCenter::class)->call('clearOutbox');

        $this->assertSame(0, QaMessage::query()->count());
    }
}
