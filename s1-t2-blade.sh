#!/usr/bin/env bash
set -euo pipefail
ROOT="$(pwd)"
if [ ! -f "$ROOT/artisan" ]; then echo "Loyiha ildizida ishga tushiring"; exit 1; fi
if [ ! -f "$ROOT/lang/uz/money.php" ]; then echo "Avval s1-t1-money.sh ni yurgizing"; exit 1; fi
BK="$ROOT/storage/app/script-backups/$(date +%Y%m%d-%H%M%S)"
PL="$(mktemp)"

cat > "$PL" <<'EOF'
s{\$\{\{\s*(.+?)\s*\}\}}{ my $e = $1; if ($e =~ /^number_format\((.*),\s*\d+(?:,\s*'\.',\s*'')?\)$/s) { $e = $1 } "{{ \\App\\Support\\Money::display($e) }}" }ge;
s{\(float\)\s*(\$[\w>\[\]'\-]+)\s*===\s*0\.0\s*\?\s*'FREE'\s*:\s*'\$'\.\1}{(float) $1 === 0.0 ? __('money.free') : \\App\\Support\\Money::display($1)}g;
s{'\$'\.number_format\(\$info\['was'\],\s*2\)}{\\App\\Support\\Money::display(\$info['was'])}g;
s{'\$'\.\$stats\['spent'\]}{\\App\\Support\\Money::display(\$stats['spent'])}g;
EOF

COUNT=0
while IFS= read -r f; do
  mkdir -p "$BK/$(dirname "$f")"
  cp "$ROOT/$f" "$BK/$f"
  perl -0pi "$PL" "$ROOT/$f"
  COUNT=$((COUNT + 1))
done < <(cd "$ROOT" && grep -rlE "\\\$\{\{|'FREE'|'\\\$'\." resources/views || true)

rm -f "$PL"
echo "O'zgartirilgan fayllar: $COUNT"

LEFT="$(cd "$ROOT" && grep -rnF '${{' resources/views || true)"
LEFT2="$(cd "$ROOT" && grep -rn "'\$'\." resources/views || true)"
if [ -n "$LEFT$LEFT2" ]; then echo "Qolgan joylar (qo'lda ko'ring):"; echo "$LEFT"; echo "$LEFT2"; else echo "Blade da \$ qolmadi."; fi

mkdir -p "$ROOT/tests/Feature"
cat > "$ROOT/tests/Feature/BladeNoDollarTest.php" <<'EOF'
<?php

namespace Tests\Feature;

use Tests\TestCase;

class BladeNoDollarTest extends TestCase
{
    public function test_views_have_no_hardcoded_dollar_prices(): void
    {
        $bad = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));

        foreach ($iterator as $file) {
            if (! $file->isFile() || ! str_ends_with($file->getFilename(), '.blade.php')) {
                continue;
            }

            $text = (string) file_get_contents($file->getPathname());

            if (str_contains($text, '${{') || str_contains($text, "'\$'.")) {
                $bad[] = $file->getPathname();
            }
        }

        $this->assertSame([], $bad, 'Blade da qattiq $ narx qolgan');
    }
}
EOF

echo
echo "T-S.2 tayyor. Yurgizing:"
echo "  ./vendor/bin/sail artisan view:clear"
echo "  ./vendor/bin/sail artisan test --filter=BladeNoDollarTest"
echo "  ./vendor/bin/sail artisan test --filter=Cart"
echo "  ./vendor/bin/sail artisan test --filter=TelegramMiniApp"
