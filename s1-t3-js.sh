#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/lang/uz/money.php" ]; then echo "Avval s1-t1-money.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
bk() { mkdir -p "$ROOT/$(dirname "$1")"; if [ -f "$ROOT/$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$ROOT/$1" "$BK/$1"; fi; }
rep() {
  F="$ROOT/$1"
  if [ ! -f "$F" ]; then echo "Fayl yo'q: $1"; exit 1; fi
  MARK="${4:-$3}"
  if grep -qF -- "$MARK" "$F"; then return 0; fi
  bk "$1"
  OLD="$2" NEW="$3" perl -0pi -e 'BEGIN{$o=$ENV{OLD};$n=$ENV{NEW};$c=0} $c+=s/\Q$o\E/$n/; END{exit($c?0:3)}' "$F" || { echo "Anchor topilmadi: $1 ($2)"; exit 1; }
}

bk public/js/money.js
cat > "$ROOT/public/js/money.js" <<'EOF'
// Yagona pul formati: 1250000 -> "1 250 000 so'm". Qo'shimcha layoutdagi window.FM_CURRENCY dan olinadi.
(function () {
  window.FM_money = function (n) {
    var v = Math.round(Number(n) || 0);
    var s = String(Math.abs(v)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ');
    var c = window.FM_CURRENCY || {};
    return (v < 0 ? '-' : '') + s + ' ' + (c.suffix || "so'm");
  };
})();
EOF

CUR="<script>window.FM_CURRENCY = {suffix: @json(\\App\\Support\\Money::suffix()), free: @json(__('money.free'))};</script>"

rep resources/views/layouts/app.blade.php "<script src=\"{{ asset('js/core.js') }}\"></script>" "$CUR
    <script src=\"{{ asset('js/money.js') }}\"></script>
    <script src=\"{{ asset('js/core.js') }}\"></script>" "js/money.js"

rep resources/views/tma/layout.blade.php "<script src=\"{{ asset('js/pages/tma.js') }}\"></script>" "$CUR
    <script src=\"{{ asset('js/money.js') }}\"></script>
    <script src=\"{{ asset('js/pages/tma.js') }}\"></script>" "js/money.js"

rep public/js/core.js "fm.money = (n) => '\$' + Number(n || 0).toFixed(2);" "fm.money = (n) => window.FM_money(n);"

rep public/js/cart-drawer.js "'\$' + (state.subtotal || '0.00')" "window.FM_money(state.subtotal)"
rep public/js/cart-drawer.js "'\$' + (state.tax || '0.00')" "window.FM_money(state.tax)"
rep public/js/cart-drawer.js "'\$' + (state.total || '0.00')" "window.FM_money(state.total)"
rep public/js/cart-drawer.js 'Proceed to Checkout ($${state.total || '"'"'0.00'"'"'})' 'Proceed to Checkout (${window.FM_money(state.total)})'
rep public/js/cart-drawer.js 'Free delivery from $${state.free_from}' 'Free delivery from ${window.FM_money(state.free_from)}'
rep public/js/cart-drawer.js "state.qualifies ? 'FREE' : 'at checkout'" "state.qualifies ? ((window.FM_CURRENCY || {}).free || 'FREE') : 'at checkout'"

rep public/js/wishlist-drawer.js "'\$' + (state.total || '0.00')" "window.FM_money(state.total)"

rep public/js/pages/tma.js "'\$' + (parseFloat(total.dataset.base) + fee).toFixed(2)" "window.FM_money(parseFloat(total.dataset.base) + fee)"

rep public/js/pages/checkout.js "const money = (n) => '\$' + n.toFixed(2);" "const money = (n) => window.FM_money(n);"
rep public/js/pages/checkout.js "fee === 0 ? 'FREE' : money(fee)" "fee === 0 ? ((window.FM_CURRENCY || {}).free || 'FREE') : money(fee)"

rep public/js/pages/product.js "const money = (n) => '\$' + Number(n).toFixed(2);" "const money = (n) => window.FM_money(n);"

rep public/js/cart-drawer.js '$${e(i.old_price)}' '${window.FM_money(i.old_price)}'
rep public/js/cart-drawer.js '$${e(i.price)}' '${window.FM_money(i.price)}'
rep public/js/cart-drawer.js '$${e(i.line_total)}' '${window.FM_money(i.line_total)}'
rep public/js/cart-drawer.js 'Add $${state.remaining} more' 'Add ${window.FM_money(state.remaining)} more'
rep public/js/wishlist-drawer.js '$${e(i.old_price)}' '${window.FM_money(i.old_price)}'
rep public/js/wishlist-drawer.js '$${e(i.price)}' '${window.FM_money(i.price)}'

cat > "$ROOT/tests/Feature/JsNoDollarTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use Tests\TestCase;

class JsNoDollarTest extends TestCase
{
    public function test_js_files_have_no_hardcoded_dollar_money(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(public_path('js')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.js')) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, "'$' +") || str_contains($text, "'$'+") || str_contains($text, '$${')) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad, 'JS da qattiq $ qolgan');
    }

    public function test_money_js_and_layouts_are_wired(): void
    {
        $this->assertFileExists(public_path('js/money.js'));
        $this->assertStringContainsString('js/money.js', (string) file_get_contents(resource_path('views/layouts/app.blade.php')));
        $this->assertStringContainsString('js/money.js', (string) file_get_contents(resource_path('views/tma/layout.blade.php')));
        $this->assertStringContainsString('FM_CURRENCY', (string) file_get_contents(resource_path('views/tma/layout.blade.php')));
    }
}
EOF

LEFT="$(cd "$ROOT" && grep -rnE "'\\\$' ?\+|\\\$\\\$\{" public/js || true)"
if [ -n "$LEFT" ]; then echo "Qolgan joylar:"; echo "$LEFT"; else echo "JS da \$ qolmadi."; fi

echo
echo "T-S.3 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=JsNoDollarTest"
echo "Qo'lda: saytda savat chekini va Mini App checkoutda yetkazish usulini almashtirib summa '15 000 so'm' ko'rinishida yangilanishini tekshiring."
