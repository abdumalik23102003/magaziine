#!/usr/bin/env bash
# kuryer-f2-t1-modellar.sh  |  FAZA 2, T2.1: couriers, courier_invites, courier_shifts + modellar
# Loyiha ildizida:  bash kuryer-f2-t1-modellar.sh   (avval 1-faza skriptlari ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - 3 ta jadval (couriers, courier_invites, courier_shifts) va orders.courier_id ga tashqi kalit
#   - Courier, CourierInvite, CourierShift modellari, CourierStatus va CourierVehicle enumlari, CourierFactory
#   - User::courier() / User::isCourier() (user roli `customer` bo'lib qoladi: kuryer ham mijoz bo'la oladi)
#   - Order::courier()
#   - AccountMerger: kuryer hisobi birlashtirilganda kuryer profili qoladigan hisobga ko'chadi
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
command -v python3 >/dev/null || { echo "Xato: python3 topilmadi." >&2; exit 1; }
grep -q "case OnTheWay" app/Enums/OrderStatus.php || { echo "Xato: avval 1-faza skriptlarini ishga tushiring." >&2; exit 1; }
[ -f database/migrations/2026_12_06_100200_add_courier_fields_to_orders_table.php ] || { echo "Xato: 1-faza T1.4 (orders ustunlari) topilmadi." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f2t1"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/6 Enumlar"
bk app/Enums/CourierStatus.php
cat > app/Enums/CourierStatus.php <<'EOF'
<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Kuryer holati: bloklangan kuryer smena boshlay olmaydi va buyurtma ola olmaydi. */
enum CourierStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case Blocked = 'blocked';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'Faol',
            self::Blocked => 'Bloklangan',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Blocked => 'danger',
        };
    }
}
EOF

bk app/Enums/CourierVehicle.php
cat > app/Enums/CourierVehicle.php <<'EOF'
<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Kuryer transporti (yo'q = piyoda). */
enum CourierVehicle: string implements HasLabel
{
    case None = 'none';
    case Bike = 'bike';
    case Moto = 'moto';
    case Car = 'car';

    public function getLabel(): string
    {
        return match ($this) {
            self::None => "Yo'q (piyoda)",
            self::Bike => 'Velosiped',
            self::Moto => 'Moto',
            self::Car => 'Mashina',
        };
    }
}
EOF
echo "  yozildi: CourierStatus, CourierVehicle"

echo ">> 2/6 Migratsiya"
cat > database/migrations/2026_12_07_100000_create_couriers_tables.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Kuryer = alohida profil. Hisob roli `customer` bo'lib qoladi.
        Schema::create('couriers', function (Blueprint $table) {
            $table->id();
            // Kuryer hisobi o'chib ketmasin: kassa kitobi shunga bog'lanadi (AccountMerger profilni ko'chiradi).
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('phone', 32);
            // none | bike | moto | car
            $table->string('vehicle', 16)->default('none');
            // active | blocked
            $table->string('status', 16)->default('active')->index();
            $table->boolean('on_shift')->default(false)->index();
            $table->boolean('on_pause')->default(false);
            $table->timestamp('shift_started_at')->nullable();
            // Har bir yetkazish uchun kuryer haqi.
            $table->decimal('delivery_rate', 12, 2)->default(0);
            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('courier_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('courier_id')->constrained('couriers')->cascadeOnDelete();
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('orders_count')->default(0);
            $table->decimal('cash_collected', 12, 2)->default(0);
            $table->decimal('cash_handed', 12, 2)->default(0);
            $table->decimal('difference', 12, 2)->default(0);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['courier_id', 'ended_at']);
        });

        // Bir martalik taklif havolasi: bazada faqat token xeshi turadi.
        Schema::create('courier_invites', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->foreignId('used_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
        });

        // 1-fazada courier_id tashqi kalitsiz qo'shilgan edi.
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->foreign('courier_id')->references('id')->on('couriers')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'sqlite') {
            Schema::table('orders', function (Blueprint $table) {
                $table->dropForeign(['courier_id']);
            });
        }

        Schema::dropIfExists('courier_invites');
        Schema::dropIfExists('courier_shifts');
        Schema::dropIfExists('couriers');
    }
};
EOF
echo "  yozildi: database/migrations/2026_12_07_100000_create_couriers_tables.php"

echo ">> 3/6 Modellar va factory"
bk app/Models/Courier.php
cat > app/Models/Courier.php <<'EOF'
<?php

namespace App\Models;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use Database\Factories\CourierFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Kuryer profili. Hisob (users) mijoz bo'lib qoladi, shuning uchun kuryer ham buyurtma bera oladi. */
class Courier extends Model
{
    /** @use HasFactory<CourierFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'phone',
        'vehicle',
        'status',
        'on_shift',
        'on_pause',
        'shift_started_at',
        'delivery_rate',
        'added_by',
    ];

    protected $attributes = [
        'vehicle' => 'none',
        'status' => 'active',
        'on_shift' => false,
        'on_pause' => false,
        'delivery_rate' => 0,
    ];

    protected function casts(): array
    {
        return [
            'vehicle' => CourierVehicle::class,
            'status' => CourierStatus::class,
            'on_shift' => 'boolean',
            'on_pause' => 'boolean',
            'shift_started_at' => 'datetime',
            'delivery_rate' => 'decimal:2',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Kuryerni qo'shgan xodim. */
    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(CourierShift::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function isActive(): bool
    {
        return $this->status === CourierStatus::Active;
    }

    /** Hozir ochiq smena (bo'lmasa null). */
    public function openShift(): ?CourierShift
    {
        return $this->shifts()->whereNull('ended_at')->latest('started_at')->first();
    }

    /** @param  Builder<Courier>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('status', CourierStatus::Active->value);
    }
}
EOF

bk app/Models/CourierShift.php
cat > app/Models/CourierShift.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuryer smenasi: boshlanishi, tugashi va kassa hisobi (4 va 7-fazalarda to'ldiriladi). */
class CourierShift extends Model
{
    protected $fillable = [
        'courier_id',
        'started_at',
        'ended_at',
        'orders_count',
        'cash_collected',
        'cash_handed',
        'difference',
        'closed_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'orders_count' => 'integer',
            'cash_collected' => 'decimal:2',
            'cash_handed' => 'decimal:2',
            'difference' => 'decimal:2',
        ];
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function isOpen(): bool
    {
        return $this->ended_at === null;
    }
}
EOF

bk app/Models/CourierInvite.php
cat > app/Models/CourierInvite.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kuryer bo'lish uchun bir martalik taklif (24 soat). Bazada faqat token xeshi saqlanadi. */
class CourierInvite extends Model
{
    protected $fillable = ['token_hash', 'created_by', 'expires_at', 'used_by', 'used_at'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function usedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function isUsable(): bool
    {
        return $this->used_at === null && $this->expires_at->isFuture();
    }

    /** @param  Builder<CourierInvite>  $query */
    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('used_at')->where('expires_at', '>', now());
    }
}
EOF

bk database/factories/CourierFactory.php
cat > database/factories/CourierFactory.php <<'EOF'
<?php

namespace Database\Factories;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Courier> */
class CourierFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'phone' => '+99890'.fake()->numerify('#######'),
            'vehicle' => CourierVehicle::None,
            'status' => CourierStatus::Active,
            'on_shift' => false,
            'on_pause' => false,
            'delivery_rate' => '0.00',
        ];
    }

    public function blocked(): static
    {
        return $this->state(['status' => CourierStatus::Blocked]);
    }

    public function onShift(): static
    {
        return $this->state(['on_shift' => true, 'shift_started_at' => now()]);
    }
}
EOF
echo "  yozildi: Courier, CourierShift, CourierInvite, CourierFactory"

echo ">> 4/6 User, Order va AccountMerger aloqalari"
bk app/Models/User.php
bk app/Models/Order.php
bk app/Services/AccountMerger.php
python3 - <<'PY'
import re, pathlib

def patch(path, fn):
    p = pathlib.Path(path)
    src = p.read_text()
    out = fn(src)
    if out != src:
        p.write_text(out)
        print("  yangilandi:", path)
    else:
        print("  o'zgarishsiz:", path)

# ---- User ----
def user(src):
    if "function courier()" in src:
        return src
    if "use Illuminate\\Database\\Eloquent\\Relations\\HasOne;" not in src:
        src = src.replace(
            "use Illuminate\\Database\\Eloquent\\Relations\\HasMany;\n",
            "use Illuminate\\Database\\Eloquent\\Relations\\HasMany;\nuse Illuminate\\Database\\Eloquent\\Relations\\HasOne;\n", 1)
    old = "    public function orders(): HasMany\n    {\n        return $this->hasMany(Order::class);\n    }\n"
    new = old + """
    /** Kuryer profili (bo'lsa). Rol `customer` bo'lib qoladi: kuryer ham mijoz sifatida buyurtma bera oladi. */
    public function courier(): HasOne
    {
        return $this->hasOne(Courier::class);
    }

    /** Faol (bloklanmagan) kuryermi. */
    public function isCourier(): bool
    {
        $courier = $this->courier;

        return $courier !== null && $courier->isActive();
    }
"""
    assert old in src, "User::orders() topilmadi"
    return src.replace(old, new, 1)
patch("app/Models/User.php", user)

# ---- Order ----
def order(src):
    if "function courier()" in src:
        return src
    marker = "    /** Kassada summani tasdiqlagan xodim. */"
    assert marker in src, "Order marker topilmadi"
    add = """    /** Buyurtmani yetkazadigan kuryer (biriktirilmaguncha null). */
    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

"""
    return src.replace(marker, add + marker, 1)
patch("app/Models/Order.php", order)

# ---- AccountMerger ----
def merger(src):
    if "function courier(" in src:
        return src
    # 1) ikkala hisob ham kuryer bo'lsa, birlashtirilmaydi
    old = "        return null;\n    }\n\n    /**\n     * Foydalanuvchiga ko'rsatish uchun"
    new = """        // Ikkita kuryer profili bitta hisobga sig'maydi (kassa kitobi aralashib ketmasin).
        if (Courier::withTrashed()->where('user_id', $from->id)->exists()
            && Courier::withTrashed()->where('user_id', $into->id)->exists()) {
            return 'Both accounts are couriers and cannot be merged.';
        }

        return null;
    }

    /**
     * Foydalanuvchiga ko'rsatish uchun"""
    assert old in src, "AccountMerger::refusal oxiri topilmadi"
    src = src.replace(old, new, 1)
    # 2) kuryer profili ko'chadi
    old = "            $this->notifications($from, $into);\n"
    assert old in src, "AccountMerger notifications chaqiruvi topilmadi"
    src = src.replace(old, old + "            $this->courier($from, $into);\n", 1)
    # 3) metod
    old = "    private function comments(User $from, User $into): void"
    method = """    /** Kuryer profili qoladigan hisobga ko'chadi (unda kuryer profili bo'lmasa), aks holda o'chiriladigan hisob kuryer emas. */
    private function courier(User $from, User $into): void
    {
        $mine = Courier::withTrashed()->where('user_id', $from->id)->first();

        if ($mine && ! Courier::withTrashed()->where('user_id', $into->id)->exists()) {
            $mine->forceFill(['user_id' => $into->id])->save();
        }
    }

"""
    src = src.replace(old, method + old, 1)
    # 4) import
    src = src.replace("use App\\Models\\Comment;\n", "use App\\Models\\Comment;\nuse App\\Models\\Courier;\n", 1)
    return src
patch("app/Services/AccountMerger.php", merger)
PY

echo ">> 5/6 Test"
mkdir -p tests/Feature
cat > tests/Feature/CourierModelsTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\UserRole;
use App\Models\Courier;
use App\Models\CourierInvite;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\AccountMerger;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CourierModelsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_courier_is_a_profile_on_a_customer_account(): void
    {
        $user = User::factory()->create();
        $courier = Courier::factory()->for($user)->create();

        $this->assertTrue($user->courier->is($courier));
        $this->assertTrue($courier->user->is($user));
        // Rol o'zgarmaydi: kuryer ham mijoz.
        $this->assertSame(UserRole::Customer, $user->fresh()->role);
        $this->assertTrue($user->fresh()->isCourier());
        $this->assertFalse($user->fresh()->isStaff());
    }

    public function test_defaults_and_casts(): void
    {
        $courier = Courier::factory()->create();

        $this->assertSame(CourierStatus::Active, $courier->status);
        $this->assertSame(CourierVehicle::None, $courier->vehicle);
        $this->assertFalse($courier->on_shift);
        $this->assertFalse($courier->on_pause);
        $this->assertSame('0.00', $courier->delivery_rate);
    }

    public function test_a_blocked_courier_is_not_an_active_courier(): void
    {
        $courier = Courier::factory()->blocked()->create();

        $this->assertFalse($courier->isActive());
        $this->assertFalse($courier->user->fresh()->isCourier());
        $this->assertSame(0, Courier::query()->active()->count());
    }

    public function test_one_user_cannot_have_two_courier_profiles(): void
    {
        $user = User::factory()->create();
        Courier::factory()->for($user)->create();

        $this->expectException(QueryException::class);

        Courier::factory()->for($user)->create();
    }

    public function test_orders_can_reference_a_courier(): void
    {
        $courier = Courier::factory()->create();
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => 'pending',
            'total_price' => '10.00',
            'courier_id' => $courier->id,
        ]);

        $this->assertTrue($order->courier->is($courier));
        $this->assertTrue($courier->orders->first()->is($order));
    }

    public function test_soft_deleting_a_courier_keeps_the_account(): void
    {
        $courier = Courier::factory()->create();
        $user = $courier->user;

        $courier->delete();

        $this->assertNull($user->fresh()->courier);
        $this->assertNotNull(User::query()->find($user->id));
        $this->assertNotNull(Courier::withTrashed()->find($courier->id));
    }

    public function test_open_shift_lookup(): void
    {
        $courier = Courier::factory()->create();
        CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()->subDay(), 'ended_at' => now()->subDay()->addHours(8)]);
        $open = CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()]);

        $this->assertTrue($courier->openShift()->is($open));
        $this->assertTrue($open->isOpen());
        $this->assertSame(0, $open->orders_count);
    }

    public function test_invite_usability(): void
    {
        $fresh = CourierInvite::create(['token_hash' => hash('sha256', 'a'), 'expires_at' => now()->addHours(24)]);
        $expired = CourierInvite::create(['token_hash' => hash('sha256', 'b'), 'expires_at' => now()->subMinute()]);
        $used = CourierInvite::create(['token_hash' => hash('sha256', 'c'), 'expires_at' => now()->addHour(), 'used_at' => now()]);

        $this->assertTrue($fresh->isUsable());
        $this->assertFalse($expired->isUsable());
        $this->assertFalse($used->isUsable());
        $this->assertSame([$fresh->id], CourierInvite::query()->usable()->pluck('id')->all());
    }

    public function test_merging_a_courier_placeholder_moves_the_courier_profile(): void
    {
        $from = User::factory()->create(['email' => null]);
        $from->forceFill(['telegram_id' => 777, 'has_password' => false])->save();
        $into = User::factory()->create();
        $courier = Courier::factory()->for($from)->create();

        app(AccountMerger::class)->merge($from, $into);

        $this->assertSame($into->id, $courier->fresh()->user_id);
        $this->assertNull(User::query()->find($from->id));
    }

    public function test_two_couriers_cannot_be_merged(): void
    {
        $from = User::factory()->create();
        $into = User::factory()->create();
        Courier::factory()->for($from)->create();
        Courier::factory()->for($into)->create();

        $this->assertNotNull(app(AccountMerger::class)->refusal($from, $into));
    }
}
EOF
echo "  yozildi: tests/Feature/CourierModelsTest.php"

echo ">> 6/6 Tayyor"
cat <<'DONE'

==================== T2.1 TAYYOR ====================
Yangi: CourierStatus, CourierVehicle, Courier, CourierShift, CourierInvite, CourierFactory, migratsiya,
       User::courier()/isCourier(), Order::courier(), AccountMerger (kuryer profilini ko'chirish)
Buyruqlar:
  ./vendor/bin/sail artisan migrate
  ./vendor/bin/sail artisan test --filter='CourierModels|AccountMerge'
  ./vendor/bin/sail artisan test
Zaxira: storage/app/script-backups/<vaqt>-f2t1
Keyingi: kuryer-f2-t2-filament.sh
=====================================================
DONE
