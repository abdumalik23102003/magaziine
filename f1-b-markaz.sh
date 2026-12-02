#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/app/Services/QaImpersonation.php" ]; then echo "Avval f1-a-asos.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK"

cat > "$ROOT/app/Filament/Pages/QaCenter.php" <<'EOF'
<?php

namespace App\Filament\Pages;

use App\Enums\CourierVehicle;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\CourierService;
use App\Services\QaImpersonation;
use App\Support\Qa;
use App\Support\Staff;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/** QA markazi: admin istalgan mijoz/kuryer nomidan kiradi (faqat QA yoqilganda). */
class QaCenter extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-beaker';

    protected static ?string $navigationLabel = 'QA markazi';

    protected static ?string $title = 'QA markazi (test rejimi)';

    protected static ?int $navigationSort = 90;

    protected static ?string $slug = 'qa-center';

    protected string $view = 'filament.pages.qa-center';

    public string $search = '';

    /** @var array<string, string> "id:rol" => bir martalik havola */
    public array $links = [];

    public static function canAccess(): bool
    {
        return Qa::enabled() && Staff::isAdmin(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    /** @return Collection<int, User> */
    #[Computed]
    public function people(): Collection
    {
        $query = User::query()->with('courier')->where('role', UserRole::Customer->value);

        $term = trim($this->search);
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
        }

        return $query->orderBy('name')->limit(40)->get();
    }

    /** Shu brauzerda ochadi: admin "Chiqish" bosganda parolsiz qaytadi. */
    public function openAs(int $id, string $role): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $url = app(QaImpersonation::class)->start(auth()->user(), User::query()->findOrFail($id), $role);
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return;
        }

        $this->redirect($url);
    }

    /** Bir martalik havola: inkognito oyna yoki boshqa brauzer profilida ochiladi (5 daqiqa, bir marta). */
    public function link(int $id, string $role): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $this->links[$id.':'.$role] = app(QaImpersonation::class)->issueLink(auth()->user(), User::query()->findOrFail($id), $role);
        } catch (\DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
        }
    }

    /** Tez kuryer qilish (telefon bo'lmasa test raqam beriladi). */
    public function makeCourier(int $id): void
    {
        abort_unless(static::canAccess(), 403);

        $user = User::query()->findOrFail($id);
        $phone = filled($user->phone) ? (string) $user->phone : '+99890'.str_pad((string) random_int(0, 9999999), 7, '0', STR_PAD_LEFT);

        try {
            app(CourierService::class)->add($user, $phone, auth()->user(), CourierVehicle::None, 20000);
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();

            return;
        }

        unset($this->people);
        Notification::make()->success()->title($user->name.' kuryer qilindi')->send();
    }
}
EOF

cat > "$ROOT/resources/views/filament/pages/qa-center.blade.php" <<'EOF'
<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">Kim sifatida kirish</h2>
                    <p class="pos-muted">
                        "Shu brauzerda" tugmasi sizni mijoz/kuryer qiladi (qizil lentadagi "Chiqish" admin hisobingizni qaytaradi).
                        Bir vaqtda bir necha oyna kerak bo'lsa, "Havola" ni inkognito oynada oching.
                        Telegram xabarlari: {{ config('qa.fake_telegram') ? 'haqiqiy Telegramga ketmaydi (QA jurnali)' : 'HAQIQIY Telegramga ketadi!' }}
                    </p>
                </div>
                <input type="search" class="pos-search" placeholder="Ism, email yoki telefon" wire:model.live.debounce.400ms="search">
            </div>

            @forelse ($this->people as $person)
                @php($isCourier = $person->courier !== null)
                <div class="pos-courier" wire:key="qa-{{ $person->id }}">
                    <span class="pos-avatar">{{ mb_strtoupper(mb_substr($person->name ?? '?', 0, 1)) }}</span>
                    <div class="pos-courier-info">
                        <b>{{ $person->name }}</b>
                        <span class="pos-muted">
                            {{ $person->email ?? $person->phone ?? '#'.$person->id }}
                            @if ($isCourier) · <span class="pos-green">kuryer</span> @endif
                            @if ($person->telegram_id) · Telegram ulangan @endif
                        </span>
                    </div>

                    <div style="display:flex;flex-wrap:wrap;gap:.4rem">
                        <button type="button" class="pos-btn pos-btn-blue" wire:click="openAs({{ $person->id }}, 'customer')">Mijoz sifatida</button>
                        <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'customer')">Havola (mijoz)</button>

                        @if ($isCourier)
                            <button type="button" class="pos-btn pos-btn-green" wire:click="openAs({{ $person->id }}, 'courier')">Kuryer sifatida</button>
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="link({{ $person->id }}, 'courier')">Havola (kuryer)</button>
                        @else
                            <button type="button" class="pos-btn pos-btn-ghost" wire:click="makeCourier({{ $person->id }})" wire:confirm="Bu odamni kuryer qilamizmi?">Kuryer qilish</button>
                        @endif
                    </div>

                    @foreach (['customer', 'courier'] as $role)
                        @if (isset($links[$person->id.':'.$role]))
                            <div style="flex-basis:100%;display:flex;gap:.4rem" x-data="{ copied: false }">
                                <input type="text" readonly class="pos-search" style="flex:1" value="{{ $links[$person->id.':'.$role] }}" onclick="this.select()">
                                <button type="button" class="pos-btn pos-btn-ghost"
                                    x-on:click="navigator.clipboard.writeText('{{ $links[$person->id.':'.$role] }}'); copied = true"
                                    x-text="copied ? 'Nusxalandi' : 'Nusxa'"></button>
                            </div>
                        @endif
                    @endforeach
                </div>
            @empty
                <p class="pos-muted">Hech kim topilmadi.</p>
            @endforelse
        </section>
    </div>
</x-filament-panels::page>
EOF

PL="$(mktemp)"
cat > "$PL" <<'EOF'
use strict;
use warnings;
use File::Basename qw(dirname);
use File::Path qw(make_path);
use File::Copy qw(copy);

my $root = $ENV{ROOT};
my $bk = $ENV{BK};

my @edits = (
  ['app/Filament/AdminNavigation.php',
   q~use App\Filament\Pages\ModerationQueue;~,
   qq~use App\\Filament\\Pages\\ModerationQueue;\nuse App\\Filament\\Pages\\QaCenter;~],
  ['app/Filament/AdminNavigation.php',
   qq~                StaffTelegram::class,\n            ]],~,
   qq~                StaffTelegram::class,\n                QaCenter::class,\n            ]],~],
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
print "Menyuga QA markazi qo'shildi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

cat > "$ROOT/tests/Feature/QaCenterTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Filament\Pages\QaCenter;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class QaCenterTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['qa.enabled' => true]);
    }

    public function test_admin_opens_the_page_and_sees_people(): void
    {
        User::factory()->create(['name' => 'Test Mijoz Bir']);

        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-center')
            ->assertOk()
            ->assertSee('Test Mijoz Bir');
    }

    public function test_page_is_closed_for_non_admins_and_when_disabled(): void
    {
        $operator = User::factory()->create();
        $operator->forceFill(['role' => 'operator'])->save();

        $this->actingAs($operator)->get('/admin/qa-center')->assertForbidden();

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin/qa-center')->assertForbidden();
    }

    public function test_link_action_creates_a_one_time_link(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(QaCenter::class)->call('link', $customer->id, 'customer');

        $this->assertStringContainsString('/qa/enter/', $component->get('links')[$customer->id.':customer']);
    }

    public function test_link_for_a_non_courier_is_refused(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        $component = Livewire::test(QaCenter::class)->call('link', $customer->id, 'courier');

        $this->assertArrayNotHasKey($customer->id.':courier', $component->get('links'));
    }

    public function test_make_courier_creates_a_courier_profile(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaCenter::class)->call('makeCourier', $customer->id);

        $this->assertTrue(Courier::query()->where('user_id', $customer->id)->exists());
    }

    public function test_open_as_switches_the_session_to_the_customer(): void
    {
        $customer = User::factory()->create();

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(QaCenter::class)->call('openAs', $customer->id, 'customer')->assertRedirect(route('tma.home'));

        $this->assertAuthenticatedAs($customer);
    }

    public function test_menu_lists_qa_center_only_when_enabled_for_admin(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->assertSee('QA markazi');

        config(['qa.enabled' => false]);
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk()->assertDontSee('QA markazi');
    }
}
EOF

echo
echo "FAZA 1, sessiya B tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=QaCenterTest"
echo "  ./vendor/bin/sail artisan test --filter=AdminPanel"
echo "Qo'lda: .env da QA_MODE=true, admin panel -> Sozlamalar -> QA markazi."
