#!/usr/bin/env bash
set -euo pipefail

[ -f artisan ] || { echo "XATO: loyiha ildizida ishga tushiring"; exit 1; }

export ANCHOR="    Route::post('/settings/avatar', [SettingsController::class, 'updateAvatar'])"
export ADD="    Route::get('/settings/avatar', fn () => redirect()->route('settings'));"

if grep -qF -- "$ADD" routes/web.php; then
    echo "o'zgartirilgan: routes/web.php"
else
    grep -qF -- "$ANCHOR" routes/web.php || { echo "XATO: anchor topilmadi: routes/web.php"; exit 1; }
    perl -0pi -e 's/\Q$ENV{ANCHOR}\E/$ENV{ADD}\n$ENV{ANCHOR}/' routes/web.php
    echo "yangilandi: routes/web.php"
fi

cat > tests/Feature/SettingsAvatarRouteTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsAvatarRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_upload_address_redirects_to_settings(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/settings/avatar')
            ->assertRedirect(route('settings'));
    }

    public function test_guest_is_sent_to_login(): void
    {
        $this->get('/settings/avatar')->assertRedirect(route('login'));
    }
}
EOF

./vendor/bin/sail artisan route:clear
echo "Tayyor"
