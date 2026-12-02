#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Models/QaMessage.php" ] || [ ! -f "$ROOT/app/Filament/Pages/QaOrderConsole.php" ]; then
  echo "Avval f1-a ... f1-d skriptlarini yurgizing"; exit 1
fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

# ------------------------------------------------------------ QaScenarioSeeder
cat > "$ROOT/database/seeders/QaScenarioSeeder.php" <<'EOF'
<?php

namespace Database\Seeders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Courier;
use App\Models\Order;
use App\Models\QaMessage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * QA demo: CourierSeeder ustiga har holatdagi buyurtmalar va soxta telegram_id (bot xabarlari qa_outbox ga tushishi uchun).
 * Qayta yurgizilsa demo boshlang'ich holatga qaytadi. Faqat local va testing:
 *   php artisan db:seed --class=QaScenarioSeeder
 */
class QaScenarioSeeder extends Seeder
{
    /** Demo buyurtmalar izohdagi shu belgi bo'yicha topiladi. */
    private const NOTE = 'qa-seed:';

    private const FIRST_TELEGRAM_ID = 9000000001;

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('QaScenarioSeeder faqat local va testing muhitida ishlaydi.');
        }

        $this->call(CourierSeeder::class);

        DB::transaction(function (): void {
            $this->fakeTelegramIds();
            $this->orders();

            if (Schema::hasTable('qa_outbox')) {
                QaMessage::query()->delete();
            }
        });

        $this->command?->info('QA demo tayyor: har holatda buyurtma, soxta telegram_id (9000000001...). Parol: password.');
    }

    /** Hamma demo hisobga soxta telegram_id: shunda xabar yuboruvchilar ularni o'tkazib yubormaydi. */
    private function fakeTelegramIds(): void
    {
        $emails = [
            'courier1@magaziine.test', 'courier2@magaziine.test', 'courier3@magaziine.test',
            'courier4@magaziine.test', 'candidate@magaziine.test', 'client@magaziine.test',
        ];

        foreach ($emails as $index => $email) {
            $user = User::query()->where('email', $email)->first();
            if ($user === null) {
                continue;
            }

            $telegramId = self::FIRST_TELEGRAM_ID + $index;
            $taken = User::query()->where('telegram_id', $telegramId)->where('id', '!=', $user->id)->exists();
            if ($taken) {
                continue;
            }

            $user->forceFill(['telegram_id' => $telegramId, 'telegram_notifications' => true, 'locale' => 'uz'])->save();
        }
    }

    private function orders(): void
    {
        $client = User::query()->where('email', 'client@magaziine.test')->firstOrFail();
        $ali = $this->courier('courier1@magaziine.test');
        $bekzod = $this->courier('courier2@magaziine.test');

        // [kalit, holat, kuryer, to'lov holati, buyurtmachi]
        $rows = [
            ['pending', OrderStatus::Pending, null, PaymentStatus::Unpaid, $client],
            ['confirmed', OrderStatus::Confirmed, null, PaymentStatus::Unpaid, $client],
            ['preparing', OrderStatus::Preparing, null, PaymentStatus::Unpaid, $client],
            ['ready', OrderStatus::Ready, null, PaymentStatus::Unpaid, $client],
            // Faol buyurtmalar Bekzodda: Alining 3 ta limiti bo'sh qoladi (QA da "Ali olsin" sinovi uchun).
            ['assigned', OrderStatus::Assigned, $bekzod, PaymentStatus::Unpaid, $client],
            ['on-the-way', OrderStatus::OnTheWay, $bekzod, PaymentStatus::Unpaid, $client],
            ['arrived', OrderStatus::Arrived, $bekzod, PaymentStatus::Unpaid, $client],
            ['delivered', OrderStatus::Delivered, $ali, PaymentStatus::Collected, $client],
            ['completed', OrderStatus::Completed, $ali, PaymentStatus::Confirmed, $client],
            ['failed', OrderStatus::Failed, $ali, PaymentStatus::Unpaid, $client],
            ['cancelled', OrderStatus::Cancelled, null, PaymentStatus::Unpaid, $client],
            // Kuryerning o'z buyurtmasi: o'zi ola olmasligini ko'rsatish uchun (own_order qoidasi).
            ['own-ready', OrderStatus::Ready, null, PaymentStatus::Unpaid, $ali->user],
        ];

        foreach ($rows as [$key, $status, $courier, $payment, $owner]) {
            $this->order($owner, $key, $status, $courier, $payment);
        }
    }

    private function courier(string $email): Courier
    {
        return Courier::withTrashed()
            ->whereHas('user', fn ($query) => $query->where('email', $email))
            ->with('user')
            ->firstOrFail();
    }

    /** Hodisalarsiz yoziladi (xabar va jurnal chiqmasin); mahsulot varianti bog'lanmaydi. */
    private function order(User $owner, string $key, OrderStatus $status, ?Courier $courier, PaymentStatus $payment): void
    {
        Order::withoutEvents(function () use ($owner, $key, $status, $courier, $payment): void {
            $order = Order::query()->firstOrNew(['user_id' => $owner->id, 'note' => self::NOTE.$key]);

            $paid = $payment !== PaymentStatus::Unpaid;

            $order->fill([
                'customer_name' => $owner->name,
                'phone' => $owner->phone,
                'address' => 'Amir Temur ko\'chasi 1, Toshkent',
                'status' => $status,
                'subtotal' => '150000',
                'tax' => '0',
                'delivery_fee' => '20000',
                'total_price' => '170000',
                'delivery_method' => 'evening',
                'payment_method' => 'cod',
                'cash_due' => '170000',
                'payment_status' => $payment,
                'courier_id' => $courier?->id,
                'assigned_at' => $courier ? now() : null,
                'eta_at' => null,
                'collected_amount' => $paid ? '170000' : null,
                'collected_at' => $paid ? now() : null,
                'confirmed_at' => $payment === PaymentStatus::Confirmed ? now() : null,
                'delivery_code' => null,
                'failed_reason' => $status === OrderStatus::Failed ? 'no_answer' : null,
            ])->save();

            if ($order->items()->doesntExist()) {
                $order->items()->create([
                    'product_name' => 'Test mahsulot',
                    'variant_name' => '1 dona',
                    'price' => '150000',
                    'quantity' => 1,
                ]);
            }
        });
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

  # ---- Kuryer o'z buyurtmasini ola olmaydi (kuryer ilovasi)
  ['app/Services/CourierOrderService.php',
   q~            if ($order->courier_id !== null) {
                $this->throwError('already_taken');
            }
            if ($order->status !== OrderStatus::Ready) {
                $this->throwError('not_available');
            }~,
   q~            if ($order->courier_id !== null) {
                $this->throwError('already_taken');
            }
            if ($order->status !== OrderStatus::Ready) {
                $this->throwError('not_available');
            }
            if ((int) $order->user_id === (int) $locked->user_id) {
                $this->throwError('own_order');
            }~],

  # ---- Xuddi shu qoida xodim biriktirganda
  ['app/Services/OrderAssignmentService.php',
   q~            $this->checkCourier($target, $locked);~,
   q~            if ((int) $locked->user_id === (int) $target->user_id) {
                $this->fail('courier', "Kuryer o'z buyurtmasiga biriktirilmaydi.");
            }

            $this->checkCourier($target, $locked);~],

  # ---- Tarjimalar
  ['lang/uz/courier.php',
   q~        'code_mismatch' => "Topshirish kodi noto'g'ri.",
        'bad_reason' => "Sabab noto'g'ri.",
~,
   q~        'code_mismatch' => "Topshirish kodi noto'g'ri.",
        'bad_reason' => "Sabab noto'g'ri.",
        'own_order' => "O'zingizning buyurtmangizni ola olmaysiz.",
~],
  ['lang/ru/courier.php',
   q~        'code_mismatch' => "Неверный код доставки.",
        'bad_reason' => "Неверная причина.",
~,
   q~        'code_mismatch' => "Неверный код доставки.",
        'bad_reason' => "Неверная причина.",
        'own_order' => "Нельзя взять собственный заказ.",
~],
  ['lang/en/courier.php',
   q~        'code_mismatch' => "Delivery code is incorrect.",
        'bad_reason' => "Invalid reason.",
~,
   q~        'code_mismatch' => "Delivery code is incorrect.",
        'bad_reason' => "Invalid reason.",
        'own_order' => "You cannot take your own order.",
~],

  # ---- QA buyurtma konsoli: "Demo qayta o'rnatish"
  ['app/Filament/Pages/QaOrderConsole.php',
   q~use Filament\Notifications\Notification;~,
   q~use Filament\Actions\Action;
use Filament\Notifications\Notification;~],

  ['app/Filament/Pages/QaOrderConsole.php',
   q~    private function guard(): void~,
   q~    /** Demo ma'lumotni boshlang'ich holatga qaytarish: faqat local va testing. @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetDemo')
                ->label("Demo qayta o'rnatish")
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => app()->environment(['local', 'testing']))
                ->requiresConfirmation()
                ->modalHeading("Demo qayta o'rnatilsinmi?")
                ->modalDescription("Demo kuryerlar va har holatdagi buyurtmalar boshlang'ich holatga qaytadi, bot xabarlari jurnali tozalanadi.")
                ->action(function (): void {
                    $this->guard();
                    abort_unless(app()->environment(['local', 'testing']), 403);

                    app(\Database\Seeders\QaScenarioSeeder::class)->run();

                    $this->orderId = null;
                    unset($this->orders, $this->order, $this->couriers, $this->staffTargets, $this->forceTargets);

                    Notification::make()->success()->title("Demo qayta o'rnatildi")->send();
                }),
        ];
    }

    private function guard(): void~],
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
print "own_order qoidasi, tarjimalar va \"Demo qayta o'rnatish\" tugmasi qo'shildi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

# --------------------------------------------------------------------- test
if [ -f "$ROOT/tests/Feature/QaScenarioTest.php" ]; then
  mkdir -p "$BK/tests/Feature"
  cp "$ROOT/tests/Feature/QaScenarioTest.php" "$BK/tests/Feature/QaScenarioTest.php"
fi

cat > "$ROOT/tests/Feature/QaScenarioTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Filament\Pages\QaOrderConsole;
use App\Models\Courier;
use App\Models\Order;
use App\Models\QaMessage;
use App\Models\User;
use App\Services\CourierOrderService;
use App\Services\OrderAssignmentService;
use Database\Seeders\QaScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaScenarioTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    private function ownReadyOrder(User $courierUser): Order
    {
        return Order::create([
            'user_id' => $courierUser->id,
            'customer_name' => 'Kuryer o\'zi',
            'status' => OrderStatus::Ready,
            'total_price' => '12.00',
            'cash_due' => '12.00',
        ]);
    }

    public function test_courier_cannot_take_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        try {
            app(CourierOrderService::class)->take($courier, $order->id);
            $this->fail('ValidationException kutilgan edi.');
        } catch (ValidationException $e) {
            $this->assertSame((string) __('courier.error.own_order'), $e->errors()['order'][0]);
        }

        $order->refresh();
        $this->assertNull($order->courier_id);
        $this->assertSame(OrderStatus::Ready, $order->status);
    }

    public function test_staff_cannot_assign_a_courier_to_their_own_order(): void
    {
        $user = $this->makeCourier(onShift: true);
        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $order = $this->ownReadyOrder($user);

        $this->expectException(ValidationException::class);

        try {
            app(OrderAssignmentService::class)->assign($order, $courier, User::factory()->admin()->create());
        } finally {
            $this->assertNull($order->refresh()->courier_id);
        }
    }

    public function test_own_order_message_exists_in_all_languages(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            app()->setLocale($locale);
            $this->assertNotSame('courier.error.own_order', __('courier.error.own_order'), $locale);
        }
    }

    public function test_seeder_creates_every_status_and_fake_telegram_ids(): void
    {
        QaMessage::query()->create(['chat_id' => '1', 'method' => 'sendMessage', 'text' => 'eski']);

        $this->seed(QaScenarioSeeder::class);

        $statuses = Order::query()->where('note', 'like', 'qa-seed:%')->get()->pluck('status')->map->value->unique();
        $this->assertCount(count(OrderStatus::cases()), $statuses);

        $client = User::query()->where('email', 'client@magaziine.test')->firstOrFail();
        $this->assertSame(9000000006, (int) $client->telegram_id);
        $this->assertSame(0, QaMessage::query()->count());
    }

    public function test_seeder_is_repeatable_and_resets_changed_orders(): void
    {
        $this->seed(QaScenarioSeeder::class);
        $count = Order::query()->where('note', 'like', 'qa-seed:%')->count();

        Order::query()->where('note', 'qa-seed:pending')->update(['status' => 'cancelled']);

        $this->seed(QaScenarioSeeder::class);

        $this->assertSame($count, Order::query()->where('note', 'like', 'qa-seed:%')->count());
        $this->assertSame(OrderStatus::Pending, Order::query()->where('note', 'qa-seed:pending')->firstOrFail()->status);
    }

    public function test_seeder_refuses_to_run_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->expectException(RuntimeException::class);

        (new QaScenarioSeeder)->run();
    }

    public function test_console_reset_button_seeds_the_demo(): void
    {
        config(['qa.enabled' => true]);

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaOrderConsole::class)->callAction('resetDemo');

        $this->assertGreaterThan(0, Order::query()->where('note', 'like', 'qa-seed:%')->count());
    }
}
EOF

echo
echo "FAZA 1, sessiya E tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=QaScenarioTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierOrderStepTest"
echo "  ./vendor/bin/sail artisan test --filter=CourierAssignmentTest"
echo "Qo'lda: sail artisan db:seed --class=QaScenarioSeeder  (yoki QA buyurtma konsolida \"Demo qayta o'rnatish\")."
