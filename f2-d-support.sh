#!/usr/bin/env bash
# FAZA 2 / D: support chat jonli. Loyiha ildizida ishga tushiring. Qayta ishga tushirsa ham xavfsiz.
set -euo pipefail
test -f artisan || { echo "artisan topilmadi: loyiha ildizida ishga tushiring"; exit 1; }

# 1) config: SUPPORT_BROADCAST bo'sh bo'lsa jonli rejimga ergashadi
CFG=config/support.php
if ! grep -q "env('SUPPORT_BROADCAST')," "$CFG"; then
  cp "$CFG" "$CFG.bak-f2d"
  perl -0pi -e 's/\x27broadcast\x27 => env\(\x27SUPPORT_BROADCAST\x27, false\),/\x27broadcast\x27 => env(\x27SUPPORT_BROADCAST\x27), \/\/ null: jonli rejimga ergashadi; false: majburan o\x27chirish/' "$CFG"
fi
grep -q "env('SUPPORT_BROADCAST')," "$CFG" || { echo "XATO: $CFG o'zgarmadi (zaxira: $CFG.bak-f2d)"; exit 1; }

# 2) MessageSent: suhbat + xodimlar kanali
cat > app/Events/MessageSent.php <<'PHP'
<?php

namespace App\Events;

use App\Models\SupportMessage;
use App\Support\Live;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public SupportMessage $message) {}

    /** Suhbat kanali (mijoz va xodimlar) va umumiy xodimlar kanali (inbox ro'yxati yangilanishi uchun). */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('support.conversation.'.$this->message->conversation_id),
            new PrivateChannel('support.staff'),
        ];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->message->toPayload() + ['conversation_id' => (int) $this->message->conversation_id];
    }

    /** SUPPORT_BROADCAST bo'sh: jonli rejimga ergashadi; false: majburan o'chiq. */
    public function broadcastWhen(): bool
    {
        $flag = config('support.broadcast');

        return ($flag === null || (bool) $flag) && Live::enabled();
    }
}
PHP

# 3) kanal avtorizatsiyasi
if ! grep -q "support.staff" routes/channels.php; then
  cat >> routes/channels.php <<'PHP'

// Support: xodimlar umumiy kanali (inbox ro'yxati).
Broadcast::channel('support.staff', fn (User $user): bool => (bool) $user->is_active && $user->isStaff());

// Support: suhbat kanali. Xodimlar va suhbat egasi (mehmonlar sessiyasiz, ular poll qiladi).
Broadcast::channel('support.conversation.{id}', function (User $user, string $id): bool {
    if (! $user->is_active) {
        return false;
    }

    return $user->isStaff()
        || \App\Models\SupportConversation::query()->whereKey((int) $id)->where('user_id', $user->id)->exists();
});
PHP
fi

# 4) javobga suhbat id si (vidjet kanalga ulanishi uchun)
CTL=app/Http/Controllers/SupportChatController.php
if ! grep -q "'id' => (int) \$conversation->id" "$CTL"; then
  cp "$CTL" "$CTL.bak-f2d"
  perl -0pi -e 's/^(\s*)\x27status\x27 => \$conversation->status->value,\n/$1\x27id\x27 => (int) \$conversation->id,\n$&/m' "$CTL"
fi
grep -q "'id' => (int) \$conversation->id" "$CTL" || { echo "XATO: $CTL o'zgarmadi (zaxira: $CTL.bak-f2d)"; exit 1; }

# 5) mijoz vidjeti (public/js/support-chat.js)
J=public/js/support-chat.js
if ! grep -q 'function track(' "$J"; then
  cp "$J" "$J.bak-f2d"
  BLOCK1=$(cat <<'EOT'
  var live = { id: null, stop: null };

  // Jonli rejim: kirgan mijoz o'z suhbat kanalini tinglaydi, poll esa zaxira bo'lib qoladi (mehmonlar poll qiladi).
  function track(conv) {
    var id = conv && conv.id ? conv.id : null;
    if (cfg.guest || !window.MagLive || id === live.id) return;
    if (live.stop) { live.stop(); live.stop = null; }
    live.id = id;
    if (id) {
      live.stop = window.MagLive.private('support.conversation.' + id, { 'message.sent': function () { poll(); } });
    }
  }

  function liveOnline() {
    return !!live.stop && !!window.MagLive && window.MagLive.status() === 'online';
  }
EOT
)
  BLOCK2=$(cat <<'EOT'
  if (window.MagLive) {
    window.MagLive.onStatus(function () { if (state.hasConversation) schedule(); });
  }

EOT
)
  export BLOCK1 BLOCK2
  perl -0pi -e '
    s/^  var seen = \{\};\n/$&\n$ENV{BLOCK1}\n/m;
    s/^(    state\.hasConversation = !!data\.conversation;\n)/$1    track(data.conversation);\n/m;
    s/setNote\(\x27Suhbat yopildi\.\x27\);/track(null);\n        setNote(\x27Suhbat yopildi.\x27);/g;
    s/^(    var seconds = state\.open \? cfg\.pollOpen : cfg\.pollClosed;\n)/$1    if (liveOnline()) seconds = Math.max(seconds, 60);\n/m;
    s/^  load\(false\)\.then\(schedule\)\.catch\(schedule\);/$ENV{BLOCK2}$&/m;
  ' "$J"
fi
for k in 'function track(' 'track(data.conversation);' 'liveOnline()) seconds' 'MagLive.onStatus'; do
  grep -qF "$k" "$J" || { echo "XATO: $J da '$k' topilmadi (zaxira: $J.bak-f2d)"; exit 1; }
done

# 6) operator inbox (Livewire)
I=resources/views/filament/pages/support-inbox.blade.php
if ! grep -q "__inboxLive" "$I"; then
  cp "$I" "$I.bak-f2d"
  REPL=$(cat <<'EOT'
<div x-data x-init="window.__inboxLive && window.__inboxLive(); window.__inboxLive = window.MagLive ? MagLive.private('support.staff', { 'message.sent': () => { clearTimeout(window.__inboxT); window.__inboxT = setTimeout(() => $wire.$refresh(), 300); } }) : null" wire:poll.{{ \App\Support\Live::enabled() ? '60s' : '5s' }} style=
EOT
)
  export REPL
  perl -0pi -e 's/<div wire:poll\.5s style=/$ENV{REPL}/' "$I"
fi
grep -q "__inboxLive" "$I" || { echo "XATO: inbox o'zgarmadi (zaxira: $I.bak-f2d)"; exit 1; }

# 7) hujjat
if ! grep -q 'support.conversation' docs/live.md; then
cat >> docs/live.md <<'DOC'

## Support chat

| Hodisa | Kanallar |
| --- | --- |
| `message.sent` (`conversation_id`, `sender_type`, `body`) | `support.conversation.{id}` (xodimlar va suhbat egasi), `support.staff` (xodimlar) |

`SUPPORT_BROADCAST` bo'sh bo'lsa jonli rejimga ergashadi, `false` bo'lsa majburan o'chiriladi.
Mehmonlar (kirmaganlar) private kanalga kira olmaydi: ular avvalgidek poll qiladi.
DOC
fi

# 8) testlar
cat > tests/Feature/LiveSupportTest.php <<'PHP'
<?php

namespace Tests\Feature;

use App\Enums\ConversationStatus;
use App\Enums\SenderType;
use App\Events\MessageSent;
use App\Filament\Pages\SupportInbox;
use App\Models\SupportConversation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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
        if (! class_exists(\Laravel\Reverb\ReverbServiceProvider::class)) {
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
        \Illuminate\Support\Facades\Broadcast::purge('reverb');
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
PHP

echo "Tayyor. Endi: ./vendor/bin/sail artisan test --filter=Live"
