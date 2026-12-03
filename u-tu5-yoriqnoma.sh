#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
mkdir -p "$BK" "$ROOT/resources/views/partials"

cat > "$ROOT/lang/uz/ux_guide.php" <<'EOF'
<?php

/* Birinchi kirish yo'riqnomasi (FAZA U, TU.5): 3 qadam, kuryer 2 daqiqada, kassir 5 daqiqada o'rganadi. */
return [
    'next' => 'Keyingi',
    'done' => 'Tushundim',
    'skip' => "O'tkazib yuborish",
    'reopen' => "Yo'riqnoma",
    'step_of' => ':n / :total',
    'courier' => [
        'title' => 'Kuryer: 3 qadam',
        1 => ['title' => 'Smenani boshlang', 'text' => "Tepadagi tugma bilan smenani oching. Smena yopiq bo'lsa buyurtma ololmaysiz."],
        2 => ['title' => 'Buyurtmani oling', 'text' => "\"Ochiq\" bo'limidan buyurtmani tanlab \"Oldim\" ni bosing. Buyurtma sizning zimmangizga yoziladi."],
        3 => ['title' => 'Bitta katta tugma', 'text' => "Pastdagi katta tugma har safar keyingi qadamni ko'rsatadi: Yo'ldaman, Yetib keldim, Pul olindi. Pulni kassirga topshiring."],
    ],
    'cashier' => [
        'title' => 'Kassir: 3 qadam',
        1 => ['title' => 'Navbatga qarang', 'text' => 'Ekran "nima qilish kerak" bo\'yicha bo\'lingan. Har kartada bitta rangli tugma bor, shuni bosing. Qolgan amallar "Boshqa amallar" menyusida.'],
        2 => ['title' => 'Tayyorlang va kuryer biriktiring', 'text' => "Yangi buyurtmani qabul qiling, tayyor bo'lgach kuryer biriktiring (yoki kuryer o'zi oladi)."],
        3 => ['title' => 'Pulni tasdiqlang', 'text' => '"Pul kutilmoqda" bo\'limida kuryer pul olganini ko\'rasiz: "Pul olindi, tasdiqlash" ni bosing. Qarz va smena qabuli alohida bo\'limda.'],
    ],
];
EOF

cat > "$ROOT/lang/ru/ux_guide.php" <<'EOF'
<?php

/* Инструкция при первом входе (ФАЗА U, TU.5): 3 шага. */
return [
    'next' => 'Далее',
    'done' => 'Понятно',
    'skip' => 'Пропустить',
    'reopen' => 'Инструкция',
    'step_of' => ':n / :total',
    'courier' => [
        'title' => 'Курьер: 3 шага',
        1 => ['title' => 'Начните смену', 'text' => 'Откройте смену кнопкой сверху. При закрытой смене заказы брать нельзя.'],
        2 => ['title' => 'Возьмите заказ', 'text' => 'В разделе «Открытые» выберите заказ и нажмите «Беру». Сумма заказа запишется на вас.'],
        3 => ['title' => 'Одна большая кнопка', 'text' => 'Нижняя кнопка каждый раз показывает следующий шаг: В пути, Прибыл, Деньги получены. Деньги сдайте кассиру.'],
    ],
    'cashier' => [
        'title' => 'Кассир: 3 шага',
        1 => ['title' => 'Смотрите очередь', 'text' => 'Экран разделён по тому, что нужно сделать. В каждой карточке одна цветная кнопка, нажимайте её. Остальное в меню «Другие действия».'],
        2 => ['title' => 'Готовьте и назначайте курьера', 'text' => 'Примите новый заказ, когда он готов, назначьте курьера (или курьер возьмёт сам).'],
        3 => ['title' => 'Подтвердите деньги', 'text' => 'В разделе «Ждут деньги» нажмите «Деньги получены, подтвердить». Долг и приём смены в отдельном разделе.'],
    ],
];
EOF

cat > "$ROOT/lang/en/ux_guide.php" <<'EOF'
<?php

/* First-run guide (PHASE U, TU.5): 3 steps. */
return [
    'next' => 'Next',
    'done' => 'Got it',
    'skip' => 'Skip',
    'reopen' => 'Guide',
    'step_of' => ':n / :total',
    'courier' => [
        'title' => 'Courier: 3 steps',
        1 => ['title' => 'Start your shift', 'text' => 'Open the shift with the button at the top. With the shift closed you cannot take orders.'],
        2 => ['title' => 'Take an order', 'text' => 'Pick an order in "Open" and tap "Take". The order amount is recorded as your cash on hand.'],
        3 => ['title' => 'One big button', 'text' => 'The big button at the bottom always shows the next step: On the way, Arrived, Cash collected. Hand the cash to the cashier.'],
    ],
    'cashier' => [
        'title' => 'Cashier: 3 steps',
        1 => ['title' => 'Watch the queue', 'text' => 'The screen is split by what needs doing. Each card has one coloured button: press it. Everything else is under "More actions".'],
        2 => ['title' => 'Prepare and assign a courier', 'text' => 'Accept the new order, and when it is ready assign a courier (or a courier takes it).'],
        3 => ['title' => 'Confirm the cash', 'text' => 'In "Waiting for cash" press "Cash received, confirm". Debts and shift handover live in their own section.'],
    ],
];
EOF

cat > "$ROOT/resources/views/partials/first-run.blade.php" <<'EOF'
@php
    $guideRole = $role ?? 'courier';
    $guideKey = 'fm_guide_'.$guideRole.'_'.(auth()->id() ?? 0);
    $guideSteps = [1, 2, 3];
@endphp

<div id="fm-guide" hidden data-key="{{ $guideKey }}" role="dialog" aria-modal="true" aria-label="{{ __('ux_guide.'.$guideRole.'.title') }}"
     style="position:fixed;inset:0;z-index:99998;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;padding:16px">
    <div style="background:#fff;color:#111;border-radius:16px;max-width:420px;width:100%;padding:20px;box-shadow:0 10px 40px rgba(0,0,0,.4);font-family:system-ui,sans-serif">
        <div style="font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#666">{{ __('ux_guide.'.$guideRole.'.title') }}</div>

        @foreach ($guideSteps as $n)
            <div data-guide-step="{{ $n }}" @if ($n > 1) hidden @endif>
                <h3 style="margin:10px 0 6px;font-size:20px">{{ $n }}. {{ __('ux_guide.'.$guideRole.'.'.$n.'.title') }}</h3>
                <p style="margin:0 0 16px;font-size:15px;line-height:1.45">{{ __('ux_guide.'.$guideRole.'.'.$n.'.text') }}</p>
            </div>
        @endforeach

        <div style="display:flex;gap:10px;align-items:center;justify-content:space-between">
            <button type="button" data-guide-skip style="background:none;border:0;color:#666;font-size:14px;padding:12px 4px;min-height:48px">{{ __('ux_guide.skip') }}</button>
            <button type="button" data-guide-next style="background:#2f9e6e;color:#fff;border:0;border-radius:12px;font-size:16px;font-weight:700;padding:12px 22px;min-height:48px"
                    data-next="{{ __('ux_guide.next') }}" data-done="{{ __('ux_guide.done') }}">{{ __('ux_guide.next') }}</button>
        </div>
    </div>
</div>

<button type="button" id="fm-guide-open" style="position:fixed;right:12px;bottom:12px;z-index:9999;background:#3b5bdb;color:#fff;border:0;border-radius:999px;padding:10px 14px;font:600 13px system-ui,sans-serif;min-height:44px;opacity:.9">? {{ __('ux_guide.reopen') }}</button>

<script>
(function () {
    var box = document.getElementById('fm-guide');
    var openBtn = document.getElementById('fm-guide-open');
    if (!box) { return; }
    var key = box.getAttribute('data-key');
    var steps = box.querySelectorAll('[data-guide-step]');
    var next = box.querySelector('[data-guide-next]');
    var current = 0;

    function seen() { try { return window.localStorage.getItem(key) === '1'; } catch (e) { return false; } }
    function remember() { try { window.localStorage.setItem(key, '1'); } catch (e) {} }

    function show(i) {
        current = i;
        steps.forEach(function (el, idx) { el.hidden = idx !== i; });
        next.textContent = i === steps.length - 1 ? next.getAttribute('data-done') : next.getAttribute('data-next');
    }
    function open() { show(0); box.hidden = false; box.style.display = 'flex'; }
    function close() { box.hidden = true; box.style.display = 'none'; remember(); }

    next.addEventListener('click', function () { if (current >= steps.length - 1) { close(); } else { show(current + 1); } });
    box.querySelector('[data-guide-skip]').addEventListener('click', close);
    openBtn.addEventListener('click', open);

    if (!seen()) { open(); }
})();
</script>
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
  ['resources/views/courier/layout.blade.php',
   q~    @includeIf('qa.banner')~,
   qq~    \@includeIf('qa.banner')\n    \@auth\n        \@include('partials.first-run', ['role' => 'courier'])\n    \@endauth~],
  ['resources/views/filament/pages/cashier.blade.php',
   q~    @include('filament.partials.pos-queue-styles')~,
   qq~    \@include('filament.partials.pos-queue-styles')\n    \@include('partials.first-run', ['role' => 'cashier'])~],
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
print "Yo'riqnoma kuryer layouti va kassa sahifasiga ulandi.\n";
EOF
ROOT="$ROOT" BK="$BK" perl "$PL"
rm -f "$PL"

cat > "$ROOT/tests/Feature/FirstRunGuideTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class FirstRunGuideTest extends TestCase
{
    use MakesCouriers;
    use RefreshDatabase;

    public function test_all_locales_have_three_steps_for_both_roles(): void
    {
        foreach (['uz', 'ru', 'en'] as $locale) {
            $guide = require lang_path("{$locale}/ux_guide.php");

            foreach (['courier', 'cashier'] as $role) {
                $this->assertNotSame('', $guide[$role]['title']);

                foreach ([1, 2, 3] as $n) {
                    $this->assertNotSame('', $guide[$role][$n]['title'], "{$locale}.{$role}.{$n}");
                    $this->assertNotSame('', $guide[$role][$n]['text'], "{$locale}.{$role}.{$n}");
                }
            }
        }
    }

    public function test_courier_app_includes_the_guide(): void
    {
        app()->setLocale('en');

        $this->actingAs($this->makeCourier())->get('/courier')
            ->assertOk()
            ->assertSee('Start your shift')
            ->assertSee('fm_guide_courier_', false);
    }

    public function test_cashier_page_includes_the_guide(): void
    {
        app()->setLocale('en');

        $this->actingAs(User::factory()->admin()->create())->get('/admin/cashier')
            ->assertOk()
            ->assertSee('Watch the queue')
            ->assertSee('fm_guide_cashier_', false);
    }

    public function test_guide_is_remembered_in_the_browser_not_in_the_database(): void
    {
        $partial = (string) file_get_contents(resource_path('views/partials/first-run.blade.php'));

        $this->assertStringContainsString('localStorage', $partial);
        $this->assertStringContainsString('try {', $partial);
    }
}
EOF

echo
echo "TU.5 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=FirstRunGuideTest"
echo "  ./vendor/bin/sail artisan test --filter=Cashier"
echo "  ./vendor/bin/sail artisan test --filter=Courier"
echo "Qo'lda: kuryer ilovasi va Kassa terminalini oching: birinchi kirishda 3 qadamli oyna chiqadi; 'Tushundim' dan keyin chiqmaydi, pastdagi '? Yo'riqnoma' tugmasi qayta ochadi."
