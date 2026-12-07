<?php

namespace Tests\Feature;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Filament\Pages\SupportInbox;
use App\Models\SupportConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Testing\TestResponse;
use Laravel\Reverb\ReverbServiceProvider;
use Livewire\Livewire;
use Tests\TestCase;

class LiveSupportTest extends TestCase
{
    use RefreshDatabase;

    private function enableLive(): void
    {
        config(['broadcasting.default' => 'reverb', 'live.enabled' => null, 'live.key' => 'test-key']);
    }

    private function conversation(?User $owner = null): SupportConversation
    {
        return SupportConversation::create([
            'user_id' => ($owner ?? User::factory()->create())->id,
            'status' => ConversationStatus::Open,
            'last_message_at' => now(),
        ]);
    }

    public function test_message_event_goes_to_the_conversation_and_to_staff(): void
    {
        $conversation = $this->conversation();
        $message = $conversation->messages()->create(['sender_type' => SenderType::Customer, 'body' => 'Salom']);
        $event = new MessageSent($message);

        $names = array_map(fn ($channel) => $channel->name, $event->broadcastOn());
        sort($names);

        $this->assertSame(['private-support.conversation.'.$conversation->id, 'private-support.staff'], $names);
        $this->assertSame('message.sent', $event->broadcastAs());
        $this->assertSame($conversation->id, $event->broadcastWith()['conversation_id']);
    }

    public function test_message_event_follows_live_mode_unless_forced_off(): void
    {
        $message = $this->conversation()->messages()->create(['sender_type' => SenderType::Customer, 'body' => 'Salom']);

        $this->assertFalse((new MessageSent($message))->broadcastWhen());

        $this->enableLive();
        $this->assertTrue((new MessageSent($message))->broadcastWhen());

        config(['support.broadcast' => false]);
        $this->assertFalse((new MessageSent($message))->broadcastWhen());
    }

    public function test_chat_payload_exposes_the_conversation_id(): void
    {
        $owner = User::factory()->create();
        $conversation = $this->conversation($owner);

        $this->actingAs($owner)->getJson(route('support.chat.show'))
            ->assertOk()
            ->assertJsonPath('conversation.id', $conversation->id);
    }

    public function test_widget_and_inbox_use_the_live_channels(): void
    {
        $this->assertStringContainsString('support.conversation.', (string) file_get_contents(public_path('js/support-chat.js')));

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(SupportInbox::class)->assertSeeHtml('wire:poll.5s');

        $this->enableLive();

        Livewire::test(SupportInbox::class)
            ->assertSeeHtml('wire:poll.60s')
            ->assertSeeHtml("MagLive.private('support.staff'");
    }

    private function authorizeChannel(?User $user, string $channel): TestResponse
    {
        if (! class_exists(ReverbServiceProvider::class)) {
            $this->markTestSkipped('laravel/reverb o\'rnatilmagan.');
        }

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        // Kanallar ilova yuklanganda "null" drayverga yozilgan: Reverb drayverida qayta ro'yxatdan o'tkazamiz.
        Broadcast::purge('reverb');
        require base_path('routes/channels.php');

        $request = $user ? $this->actingAs($user) : $this;

        return $request->post('/broadcasting/auth', ['socket_id' => '123.456', 'channel_name' => 'private-'.$channel]);
    }

    public function test_support_staff_channel_is_for_staff_only(): void
    {
        $this->authorizeChannel(User::factory()->operator()->create(), 'support.staff')->assertOk();
        $this->authorizeChannel(User::factory()->create(), 'support.staff')->assertForbidden();
        $this->authorizeChannel(null, 'support.staff')->assertForbidden();
    }

    public function test_conversation_channel_is_for_staff_and_the_owner_only(): void
    {
        $owner = User::factory()->create();
        $conversation = $this->conversation($owner);
        $channel = 'support.conversation.'.$conversation->id;

        $this->authorizeChannel($owner, $channel)->assertOk();
        $this->authorizeChannel(User::factory()->admin()->create(), $channel)->assertOk();
        $this->authorizeChannel(User::factory()->create(), $channel)->assertForbidden();
        $this->authorizeChannel(User::factory()->inactive()->create(), $channel)->assertForbidden();
    }
}
