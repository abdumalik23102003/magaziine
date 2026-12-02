#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Filament/Pages/QaCenter.php" ] || [ ! -f "$ROOT/app/Filament/Pages/QaOrderConsole.php" ]; then
  echo "Avval f1-a, f1-b va f1-c skriptlarini yurgizing"; exit 1
fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

# ---------------------------------------------------------------- migratsiya
cat > "$ROOT/database/migrations/2026_12_11_100000_create_qa_outbox_table.php" <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // QA fake rejimida botdan chiqmoqchi bo'lgan xabarlar jurnali (haqiqiy Telegramga ketmaydi).
        Schema::create('qa_outbox', function (Blueprint $table) {
            $table->id();
            $table->string('chat_id', 32)->index();
            // sendMessage | editMessageText | sendPhoto ...
            $table->string('method', 40);
            $table->text('text')->nullable();
            $table->json('markup')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_outbox');
    }
};
EOF

# --------------------------------------------------------------------- model
cat > "$ROOT/app/Models/QaMessage.php" <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** QA fake rejimida "yuborilgan" bot xabari (qa_outbox). */
class QaMessage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'qa_outbox';

    protected $fillable = ['chat_id', 'method', 'text', 'markup'];

    protected function casts(): array
    {
        return [
            'markup' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** Telegram HTML belgilarisiz o'qiladigan matn. */
    public function plainText(): string
    {
        return trim(html_entity_decode(strip_tags((string) $this->text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** Xabardagi tugmalar matni (inline va oddiy klaviatura). @return list<string> */
    public function buttonLabels(): array
    {
        $labels = [];

        foreach (['inline_keyboard', 'keyboard'] as $key) {
            foreach ((array) ($this->markup[$key] ?? []) as $row) {
                foreach ((array) $row as $button) {
                    $label = is_array($button) ? ($button['text'] ?? null) : (is_string($button) ? $button : null);
                    if ($label !== null && $label !== '') {
                        $labels[] = (string) $label;
                    }
                }
            }
        }

        return $labels;
    }
}
EOF

# ------------------------------------------------- anchorli tahrirlar (idempotent)
PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Path qw(make_path);
use File::Copy qw(copy);
use File::Basename qw(dirname);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (

  # ---- BotApi: fake rejim
  ['app/Services/Telegram/BotApi.php',
   q~use Illuminate\Http\Client\ConnectionException;~,
   q~use App\Models\QaMessage;
use App\Support\Qa;
use Illuminate\Http\Client\ConnectionException;~],

  ['app/Services/Telegram/BotApi.php',
   q~    public function call(string $method, array $params = [], int $timeout = 10): array
    {
        if (! $this->configured()) {~,
   q~    public function call(string $method, array $params = [], int $timeout = 10): array
    {
        if ($this->fake()) {
            return $this->fakeCall($method, $params);
        }

        if (! $this->configured()) {~],

  ['app/Services/Telegram/BotApi.php',
   q~    public function sendPhoto(int|string $chatId, string $contents, string $filename, string $caption, array $markup = []): array
    {
        if (! $this->configured()) {~,
   q~    public function sendPhoto(int|string $chatId, string $contents, string $filename, string $caption, array $markup = []): array
    {
        if ($this->fake()) {
            return $this->fakeCall('sendPhoto', [
                'chat_id' => $chatId,
                'caption' => '[rasm: '.$filename.'] '.$caption,
            ] + ($markup === [] ? [] : ['reply_markup' => $markup]));
        }

        if (! $this->configured()) {~],

  ['app/Services/Telegram/BotApi.php',
   q~    private function token(): string~,
   q~    /** Xabar yuborish mumkinmi: token bor yoki QA fake rejimi yoqilgan. */
    public function canSend(): bool
    {
        return $this->fake() || $this->configured();
    }

    /** QA yoqilgan va fake bayrog'i yoniq: haqiqiy HTTP so'rov yuborilmaydi. */
    public function fake(): bool
    {
        return Qa::enabled() && (bool) config('qa.fake_telegram');
    }

    /**
     * Fake rejim: xabar qa_outbox ga yoziladi, javob haqiqiy kabi. Xabar bo'lmagan chaqiruvlar (getFile, setMyCommands...) jimgina ok.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function fakeCall(string $method, array $params): array
    {
        $isMessage = isset($params['chat_id']) && (str_starts_with($method, 'send') || str_starts_with($method, 'edit'));
        if (! $isMessage) {
            return ['ok' => true, 'result' => true];
        }

        $text = $params['text'] ?? $params['caption'] ?? null;

        try {
            $message = QaMessage::query()->create([
                'chat_id' => (string) $params['chat_id'],
                'method' => $method,
                'text' => $text === null ? null : (string) $text,
                'markup' => is_array($params['reply_markup'] ?? null) ? $params['reply_markup'] : null,
            ]);
        } catch (\Throwable $e) {
            // Jurnal yozilmasa ham asosiy jarayon (buyurtma holati) to'xtamasin.
            Log::warning('QA outbox yozilmadi: '.$e->getMessage());

            return ['ok' => true, 'result' => ['message_id' => 0]];
        }

        return ['ok' => true, 'result' => ['message_id' => $message->id]];
    }

    private function token(): string~],

  # ---- TelegramNotifier: fake rejimda ham yuboradi (token shart emas)
  ['app/Services/Telegram/TelegramNotifier.php',
   q~if ($user->telegram_id === null || ! $this->api->configured()) {~,
   q~if ($user->telegram_id === null || ! $this->api->canSend()) {~],

  # ---- QaCenter: xabarlar jurnali
  ['app/Filament/Pages/QaCenter.php',
   q~use App\Models\User;~,
   q~use App\Models\QaMessage;
use App\Models\User;~],

  ['app/Filament/Pages/QaCenter.php',
   q~    /** Shu brauzerda ochadi: admin "Chiqish" bosganda parolsiz qaytadi. */~,
   q~    /**
     * Botdan chiqqan (fake) xabarlar: kimga va nima.
     *
     * @return Collection<int, array{id: int, at: ?string, to: string, method: string, text: string, buttons: list<string>}>
     */
    #[Computed]
    public function outbox(): Collection
    {
        $messages = QaMessage::query()->latest('id')->limit(40)->get();

        $users = $messages->isEmpty() ? collect() : User::query()
            ->whereIn('telegram_id', $messages->pluck('chat_id')->all())
            ->get(['id', 'name', 'telegram_id'])
            ->keyBy(fn (User $user): string => (string) $user->telegram_id);

        return $messages->map(fn (QaMessage $message): array => [
            'id' => $message->id,
            'at' => $message->created_at?->format('H:i:s'),
            'to' => $users->get($message->chat_id)?->name ?? 'chat '.$message->chat_id,
            'method' => $message->method,
            'text' => $message->plainText(),
            'buttons' => $message->buttonLabels(),
        ]);
    }

    public function clearOutbox(): void
    {
        abort_unless(static::canAccess(), 403);

        QaMessage::query()->delete();
        unset($this->outbox);

        Notification::make()->success()->title('Xabarlar jurnali tozalandi')->send();
    }

    /** Shu brauzerda ochadi: admin "Chiqish" bosganda parolsiz qaytadi. */~],

  ['resources/views/filament/pages/qa-center.blade.php',
   q~    </div>
</x-filament-panels::page>~,
   q~
        <section class="pos-panel" wire:poll.5s>
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">Bot xabarlari jurnali</h2>
                    <p class="pos-muted">
                        @if (config('qa.fake_telegram'))
                            Botdan chiqqan xabarlar haqiqiy Telegramga ketmaydi, shu yerda ko'rinadi (har 5 soniyada yangilanadi).
                        @else
                            QA_FAKE_TELEGRAM o'chiq: xabarlar haqiqiy Telegramga ketadi va bu yerda ko'rinmaydi.
                        @endif
                    </p>
                </div>
                <button type="button" class="pos-btn pos-btn-ghost" wire:click="clearOutbox" wire:confirm="Jurnal tozalanadi. Davom etamizmi?">Tozalash</button>
            </div>

            @forelse ($this->outbox as $message)
                <div class="pos-courier" wire:key="qa-msg-{{ $message['id'] }}">
                    <div class="pos-courier-info">
                        <b>{{ $message['to'] }}</b>
                        <span class="pos-muted">{{ $message['at'] }} · {{ $message['method'] }}</span>
                        <div style="white-space:pre-wrap">{{ $message['text'] }}</div>
                        @if ($message['buttons'] !== [])
                            <span class="pos-muted">Tugmalar: {{ implode(' | ', $message['buttons']) }}</span>
                        @endif
                    </div>
                </div>
            @empty
                <p class="pos-muted">Hozircha xabar yo'q.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>~],
);

my %done;
for my $e (@edits) {
  my ($file, $old, $new) = @$e;
  my $path = "$root/$file";
  die "Fayl yo'q: $file\n" unless -f $path;
  open(my $in, '<:raw', $path) or die "O'qib bo'lmadi: $file\n";
  my $txt = do { local $/; <$in> };
  close $in;
  next if index($txt, $new) >= 0;
  die "Anchor topilmadi: $file => $old\n" if index($txt, $old) < 0;
  unless ($done{$file}++) {
    make_path("$bk/" . dirname($file));
    copy($path, "$bk/$file");
  }
  my $pos = index($txt, $old);
  substr($txt, $pos, length($old), $new);
  open(my $out, '>:raw', $path) or die "Yozib bo'lmadi: $file\n";
  print $out $txt;
  close $out;
}
print "BotApi fake rejimi, TelegramNotifier va QA markazi jurnali yangilandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

# --------------------------------------------------------------------- test
if [ -f "$ROOT/tests/Feature/QaOutboxTest.php" ]; then
  mkdir -p "$BK/tests/Feature"
  cp "$ROOT/tests/Feature/QaOutboxTest.php" "$BK/tests/Feature/QaOutboxTest.php"
fi

cat > "$ROOT/tests/Feature/QaOutboxTest.php" <<'EOF'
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
EOF

echo
echo "FAZA 1, sessiya D tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan migrate"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=QaOutboxTest"
echo "  ./vendor/bin/sail artisan test --filter=Telegram"
echo "Qo'lda: .env da QA_MODE=true va QA_FAKE_TELEGRAM=true; QA markazi sahifasi pastida \"Bot xabarlari jurnali\"."
