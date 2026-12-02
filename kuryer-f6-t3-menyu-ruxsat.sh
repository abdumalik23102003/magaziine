#!/usr/bin/env bash
# F6 T6.7: maxsus admin menyusi ruxsatni tekshirsin (operator kassa elementini ko'rmasin).
set -euo pipefail
[ -f artisan ] || { echo "XATO: loyiha ildizida ishga tushiring."; exit 1; }
F=app/Filament/AdminNavigation.php
[ -f "$F" ] || { echo "XATO: $F topilmadi."; exit 1; }
if grep -q 'visibleTo' "$F"; then echo "  allaqachon bor: $F"; exit 0; fi

BK="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f6t3"
mkdir -p "$BK/$(dirname "$F")" && cp "$F" "$BK/$F"

export OLD1='                if (class_exists($class)) {'
export NEW1='                if (class_exists($class) && self::visibleTo($class)) {'
export OLD2='    public static function build(NavigationBuilder $builder): NavigationBuilder'
export NEW2='    /** Maxsus menyu Filament ning odatiy tekshiruvini chetlab o'"'"'tadi: ruxsati yo'"'"'q sahifa va resurs bu yerda yashiriladi. */
    private static function visibleTo(string $class): bool
    {
        if (method_exists($class, '"'"'shouldRegisterNavigation'"'"') && ! $class::shouldRegisterNavigation()) {
            return false;
        }

        if (method_exists($class, '"'"'canAccess'"'"') && ! $class::canAccess()) {
            return false;
        }

        return true;
    }

    public static function build(NavigationBuilder $builder): NavigationBuilder'

for n in 1 2; do
    O="OLD$n" N="NEW$n"
    NEEDLE="${!O}" perl -0 -ne 'exit(index($_, $ENV{NEEDLE}) >= 0 ? 0 : 1)' "$F" || { echo "XATO: anchor topilmadi ($n)"; exit 1; }
    OLD="${!O}" NEW="${!N}" perl -0pi -e 's/\Q$ENV{OLD}\E/$ENV{NEW}/' "$F"
done
echo "  yangilandi: $F"
cat <<'EOT'

Tekshirish:
  ./vendor/bin/sail artisan test --filter=AdminPanelNavigation
  ./vendor/bin/sail artisan test
EOT
