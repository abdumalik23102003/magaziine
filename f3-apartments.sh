#!/usr/bin/env bash
# FAZA 3 (Apartments poydevori) — T3.1..T3.6. Idempotent: mavjud fayllarga tegmaydi, faqat yo'q narsani qo'shadi.
set -euo pipefail
cd "$(dirname "$0")"
[ -f artisan ] || { echo "artisan topilmadi: skriptni loyiha ildizida ishga tushiring"; exit 1; }

B="storage/app/script-backups/$(date +%Y%m%d-%H%M%S)-f3"
mkdir -p "$B"
backup() { [ -f "$1" ] && { mkdir -p "$B/$(dirname "$1")"; cp "$1" "$B/$1"; } || true; }
put() { # put <path>  (stdin = mazmun); mavjud bo'lsa zaxiralanadi va qayta yoziladi
  mkdir -p "$(dirname "$1")"; backup "$1"; cat > "$1"; echo "  yozildi: $1"
}

# ---------------------------------------------------------------- T3.1 migratsiyalar
put database/migrations/2026_12_21_100000_create_apartments_tables.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apartments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->decimal('radius_km', 6, 2)->default(10);
            $table->boolean('is_active')->default(true);
            $table->string('timezone')->default('Asia/Tashkent');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        // Xodim (admin/moderator/operator) bir necha nuqtada ishlashi mumkin.
        Schema::create('apartment_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['apartment_id', 'user_id']);
        });

        // Mahsulot nuqtada: qoldiq (null = umumiy qoldiq) va ixtiyoriy narx (null = umumiy narx).
        Schema::create('apartment_product', function (Blueprint $table) {
            $table->id();
            $table->foreignId('apartment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('stock')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->timestamps();
            $table->unique(['apartment_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('apartment_product');
        Schema::dropIfExists('apartment_user');
        Schema::dropIfExists('apartments');
    }
};
EOF

put database/migrations/2026_12_21_100100_add_apartment_id_and_migrate_data.php <<'EOF'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** @var list<string> */
    private array $tables = ['orders', 'couriers', 'users'];

    public function up(): void
    {
        foreach ($this->tables as $name) {
            if (! Schema::hasColumn($name, 'apartment_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->foreignId('apartment_id')->nullable()->constrained('apartments')->nullOnDelete();
                });
            }
        }

        // Data-migratsiya: hamma narsa "Asosiy apartment" ga ko'chadi (qayta ishga tushsa ham xavfsiz).
        $now = now();
        $id = DB::table('apartments')->where('slug', 'asosiy')->value('id');
        if (! $id) {
            $id = DB::table('apartments')->insertGetId([
                'name' => 'Asosiy apartment',
                'slug' => 'asosiy',
                'radius_km' => 10,
                'is_active' => true,
                'timezone' => 'Asia/Tashkent',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('orders')->whereNull('apartment_id')->update(['apartment_id' => $id]);
        DB::table('couriers')->whereNull('apartment_id')->update(['apartment_id' => $id]);
        DB::table('users')->whereNull('apartment_id')->update(['apartment_id' => $id]);

        DB::table('users')->whereIn('role', ['admin', 'moderator', 'operator'])->pluck('id')->chunk(500)
            ->each(function ($ids) use ($id, $now) {
                $rows = $ids->map(fn ($u) => ['apartment_id' => $id, 'user_id' => $u, 'created_at' => $now, 'updated_at' => $now])->all();
                DB::table('apartment_user')->insertOrIgnore($rows);
            });

        DB::table('products')->pluck('id')->chunk(500)->each(function ($ids) use ($id, $now) {
            $rows = $ids->map(fn ($p) => ['apartment_id' => $id, 'product_id' => $p, 'created_at' => $now, 'updated_at' => $now])->all();
            DB::table('apartment_product')->insertOrIgnore($rows);
        });
    }

    public function down(): void
    {
        foreach ($this->tables as $name) {
            if (Schema::hasColumn($name, 'apartment_id')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropConstrainedForeignId('apartment_id');
                });
            }
        }
    }
};
EOF

# ---------------------------------------------------------------- T3.2 modellar
put app/Models/Apartment.php <<'EOF'
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Apartment = alohida ishlaydigan nuqta/filial (TZ 2.2). */
class Apartment extends Model
{
    use HasFactory;

    public const MAIN_SLUG = 'asosiy';

    protected $fillable = ['name', 'slug', 'address', 'lat', 'lng', 'radius_km', 'is_active', 'timezone', 'phone'];

    protected function casts(): array
    {
        return [
            'lat' => 'decimal:7',
            'lng' => 'decimal:7',
            'radius_km' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /** "Asosiy apartment": eski ma'lumot va aniqlab bo'lmagan holatlar uchun zaxira nuqta. */
    public static function main(): ?self
    {
        return static::query()->where('slug', self::MAIN_SLUG)->first()
            ?? static::query()->orderBy('id')->first();
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function couriers(): HasMany
    {
        return $this->hasMany(Courier::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** Biriktirilgan xodimlar (admin, moderator, operator). */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'apartment_user')->withTimestamps();
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'apartment_product')->withPivot(['stock', 'price'])->withTimestamps();
    }
}
EOF

put database/factories/ApartmentFactory.php <<'EOF'
<?php

namespace Database\Factories;

use App\Models\Apartment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Apartment> */
class ApartmentFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->city().' nuqtasi';

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'address' => fake()->streetAddress(),
            'lat' => 41.3111,
            'lng' => 69.2797,
            'radius_km' => 10,
            'is_active' => true,
            'timezone' => 'Asia/Tashkent',
            'phone' => '+99890'.fake()->numerify('#######'),
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
EOF

# ---------------------------------------------------------------- T3.3 kontekst, scope, trait
put app/Services/ApartmentContext.php <<'EOF'
<?php

namespace App\Services;

use App\Models\Apartment;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Joriy nuqta (TZ 2.2).
 * - Xodim: sessiyada tanlangan (ruxsat etilganlardan), bo'lmasa birinchi biriktirilgani.
 * - Mijoz: users.apartment_id, bo'lmasa Asosiy apartment.
 * Ko'rinish chegarasi (restrictedIds): admin, konsol/navbat va nuqtasiz xodim cheklanmaydi (xavfsiz zaxira).
 */
class ApartmentContext
{
    public const SESSION_KEY = 'apartment_id';

    /** Foydalanuvchi xodim bo'lsa biriktirilgan nuqtalar ID si. @return list<int> */
    public function staffApartmentIds(?User $user): array
    {
        if (! $user || ! $user->isStaff()) {
            return [];
        }

        return DB::table('apartment_user')->where('user_id', $user->id)->pluck('apartment_id')
            ->map(fn ($id) => (int) $id)->all();
    }

    /** null = cheklov yo'q. @return list<int>|null */
    public function restrictedIds(?User $user = null): ?array
    {
        $user ??= Auth::user();
        if (! $user instanceof User || $user->isAdmin() || ! $user->isStaff()) {
            return null;
        }

        $ids = $this->staffApartmentIds($user);

        return $ids === [] ? null : $ids;
    }

    public function current(?User $user = null): ?Apartment
    {
        $user ??= Auth::user();

        if ($user instanceof User && $user->isStaff()) {
            $allowed = $user->isAdmin() ? null : $this->staffApartmentIds($user);
            $picked = (int) (session()->get(self::SESSION_KEY) ?? 0);

            if ($picked > 0 && ($allowed === null || in_array($picked, $allowed, true))) {
                $found = Apartment::query()->find($picked);
                if ($found) {
                    return $found;
                }
            }

            if ($allowed) {
                return Apartment::query()->find($allowed[0]) ?? Apartment::main();
            }

            return Apartment::main();
        }

        if ($user instanceof User && $user->apartment_id) {
            return Apartment::query()->find($user->apartment_id) ?? Apartment::main();
        }

        return Apartment::main();
    }

    /** Xodim ish nuqtasini almashtiradi (faqat o'ziga ruxsat etilganidan). */
    public function select(User $user, int $apartmentId): bool
    {
        if (! $user->isStaff()) {
            return false;
        }
        if (! $user->isAdmin() && ! in_array($apartmentId, $this->staffApartmentIds($user), true)) {
            return false;
        }
        if (! Apartment::query()->whereKey($apartmentId)->exists()) {
            return false;
        }

        session()->put(self::SESSION_KEY, $apartmentId);

        return true;
    }
}
EOF

put app/Models/Scopes/ApartmentScope.php <<'EOF'
<?php

namespace App\Models\Scopes;

use App\Services\ApartmentContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Admin hamma nuqtani ko'radi; moderator/operator faqat biriktirilgan nuqtalarni (nuqtasi yo'q yozuvlar ham ko'rinadi: zaxira). */
class ApartmentScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $ids = app(ApartmentContext::class)->restrictedIds();
        if ($ids === null) {
            return;
        }

        $column = $model->qualifyColumn('apartment_id');
        $builder->where(fn (Builder $q) => $q->whereIn($column, $ids)->orWhereNull($column));
    }
}
EOF

put app/Models/Concerns/BelongsToApartment.php <<'EOF'
<?php

namespace App\Models\Concerns;

use App\Models\Apartment;
use App\Models\Scopes\ApartmentScope;
use App\Services\ApartmentContext;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** apartment_id + ApartmentScope; yangi yozuv nuqtasi berilmasa joriy nuqta (yoki Asosiy) olinadi. */
trait BelongsToApartment
{
    public static function bootBelongsToApartment(): void
    {
        static::addGlobalScope(new ApartmentScope);

        static::creating(function ($model): void {
            if (empty($model->apartment_id)) {
                $model->apartment_id = app(ApartmentContext::class)->current()?->id;
            }
        });
    }

    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }
}
EOF

# modellarga ulash (idempotent)
export NEED_TRAIT='use \App\Models\Concerns\BelongsToApartment;'
perl -0pi -e 'if (index($_, "BelongsToApartment") < 0) { s/(class (?:Order|Courier) extends Model\s*\{\n)/$1    use \\App\\Models\\Concerns\\BelongsToApartment;\n\n/ }' app/Models/Order.php app/Models/Courier.php
for f in app/Models/Order.php app/Models/Courier.php; do grep -q "BelongsToApartment" "$f" || { echo "XATO: $f ga trait qo'shilmadi (class sarlavhasini qo'lda tekshiring)"; exit 1; }; done

# User: nuqta aloqalari
if ! grep -q "function apartments" app/Models/User.php; then
  backup app/Models/User.php
  perl -0pi -e 's/\}\s*\z/\n    \/** Xodim ishlaydigan nuqtalar (apartment_user). *\/\n    public function apartments(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany\n    {\n        return \$this->belongsToMany(\\App\\Models\\Apartment::class, "apartment_user")->withTimestamps();\n    }\n\n    \/** Mijozning asosiy nuqtasi (users.apartment_id). *\/\n    public function apartment(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsTo\n    {\n        return \$this->belongsTo(\\App\\Models\\Apartment::class);\n    }\n}\n/' app/Models/User.php
fi
# Product: nuqtalar
if ! grep -q "function apartments" app/Models/Product.php; then
  backup app/Models/Product.php
  perl -0pi -e 's/\}\s*\z/\n    \/** Mahsulot mavjud nuqtalar (qoldiq va ixtiyoriy narx pivotda). *\/\n    public function apartments(): \\Illuminate\\Database\\Eloquent\\Relations\\BelongsToMany\n    {\n        return \$this->belongsToMany(\\App\\Models\\Apartment::class, "apartment_product")->withPivot(["stock", "price"])->withTimestamps();\n    }\n}\n/' app/Models/Product.php
fi

# Yangi xodim avtomatik Asosiy nuqtaga biriktiriladi (aks holda cheklovsiz qolardi)
put app/Observers/StaffApartmentObserver.php <<'EOF'
<?php

namespace App\Observers;

use App\Models\Apartment;
use App\Models\User;

/** Xodim roli berilganda nuqtasi bo'lmasa Asosiy apartmentga biriktiriladi (admin istasa o'zgartiradi). */
class StaffApartmentObserver
{
    public function saved(User $user): void
    {
        if (! $user->isStaff() || $user->isAdmin()) {
            return;
        }
        if ($user->apartments()->exists()) {
            return;
        }

        $main = Apartment::main();
        if ($main) {
            $user->apartments()->syncWithoutDetaching([$main->id]);
        }
    }
}
EOF
if ! grep -q "StaffApartmentObserver" app/Providers/AppServiceProvider.php; then
  backup app/Providers/AppServiceProvider.php
  perl -0pi -e 's/(\n\s*Order::observe\(OrderEtaObserver::class\);)/\n        \\App\\Models\\User::observe(\\App\\Observers\\StaffApartmentObserver::class);$1/' app/Providers/AppServiceProvider.php
  grep -q "StaffApartmentObserver" app/Providers/AppServiceProvider.php || { echo "XATO: AppServiceProvider ga observer qo'shilmadi"; exit 1; }
fi

# ---------------------------------------------------------------- T3.4 Filament
D=app/Filament/Resources/Apartments
put $D/ApartmentResource.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments;

use App\Filament\Resources\Apartments\Pages\CreateApartment;
use App\Filament\Resources\Apartments\Pages\EditApartment;
use App\Filament\Resources\Apartments\Pages\ListApartments;
use App\Filament\Resources\Apartments\RelationManagers\CouriersRelationManager;
use App\Filament\Resources\Apartments\RelationManagers\ProductsRelationManager;
use App\Filament\Resources\Apartments\RelationManagers\StaffRelationManager;
use App\Models\Apartment;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

/** Apartmentlar (nuqta/filial): faqat admin (ApartmentPolicy). */
class ApartmentResource extends Resource
{
    protected static ?string $model = Apartment::class;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $navigationLabel = 'Apartmentlar';

    protected static ?string $modelLabel = 'apartment';

    protected static ?string $pluralModelLabel = 'Apartmentlar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 9;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nomi')->required()->maxLength(255)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set, ?Apartment $record) => $record ? null : $set('slug', Str::slug((string) $state))),
            TextInput::make('slug')->label('ID (slug)')->required()->maxLength(255)->alphaDash()->unique(ignoreRecord: true),
            TextInput::make('address')->label('Manzil')->maxLength(255),
            TextInput::make('phone')->label('Telefon')->tel()->maxLength(32),
            TextInput::make('lat')->label('Kenglik (lat)')->numeric()->minValue(-90)->maxValue(90)
                ->helperText('Xaritadan (Google/Yandex) nuqtani bosib koordinatani nusxalang.'),
            TextInput::make('lng')->label('Uzunlik (lng)')->numeric()->minValue(-180)->maxValue(180),
            TextInput::make('radius_km')->label('Radius (km)')->numeric()->minValue(0.1)->maxValue(500)->default(10)->required(),
            TextInput::make('timezone')->label('Vaqt zonasi')->default('Asia/Tashkent')->required()->maxLength(64),
            Toggle::make('is_active')->label('Faol')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nomi')->searchable()->sortable(),
                TextColumn::make('slug')->label('ID')->searchable(),
                TextColumn::make('address')->label('Manzil')->limit(40)->placeholder('-'),
                TextColumn::make('radius_km')->label('Radius')->suffix(' km'),
                TextColumn::make('staff_count')->counts('staff')->label('Xodim'),
                TextColumn::make('couriers_count')->counts('couriers')->label('Kuryer'),
                TextColumn::make('products_count')->counts('products')->label('Mahsulot'),
                IconColumn::make('is_active')->label('Faol')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->hidden(fn (Apartment $record): bool => $record->slug === Apartment::MAIN_SLUG),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            StaffRelationManager::class,
            CouriersRelationManager::class,
            ProductsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApartments::route('/'),
            'create' => CreateApartment::route('/create'),
            'edit' => EditApartment::route('/{record}/edit'),
        ];
    }
}
EOF

put $D/Pages/ListApartments.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListApartments extends ListRecords
{
    protected static string $resource = ApartmentResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
EOF
put $D/Pages/CreateApartment.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateApartment extends CreateRecord
{
    protected static string $resource = ApartmentResource::class;
}
EOF
put $D/Pages/EditApartment.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\Pages;

use App\Filament\Resources\Apartments\ApartmentResource;
use Filament\Resources\Pages\EditRecord;

class EditApartment extends EditRecord
{
    protected static string $resource = ApartmentResource::class;
}
EOF

put $D/RelationManagers/StaffRelationManager.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/** Nuqtaga biriktirilgan xodimlar (admin/moderator/operator). */
class StaffRelationManager extends RelationManager
{
    protected static string $relationship = 'staff';

    protected static ?string $title = 'Xodimlar';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Ism')->searchable(),
                TextColumn::make('email')->label('Email')->searchable(),
                TextColumn::make('role')->label('Rol')->badge(),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name', 'email'])
                    ->recordSelectOptionsQuery(fn (Builder $query) => $query->whereIn('role', ['admin', 'moderator', 'operator'])->where('is_active', true)),
            ])
            ->recordActions([
                DetachAction::make(),
            ]);
    }
}
EOF

put $D/RelationManagers/CouriersRelationManager.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use Filament\Actions\AssociateAction;
use Filament\Actions\DissociateAction;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nuqtaga biriktirilgan kuryerlar (bitta kuryer = bitta nuqta; boshqasiga biriktirilsa ko'chadi). */
class CouriersRelationManager extends RelationManager
{
    protected static string $relationship = 'couriers';

    protected static ?string $title = 'Kuryerlar';

    protected static ?string $recordTitleAttribute = 'phone';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('phone')
            ->columns([
                TextColumn::make('user.name')->label('Ism'),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('status')->label('Holat')->badge(),
            ])
            ->headerActions([
                AssociateAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['phone']),
            ])
            ->recordActions([
                DissociateAction::make(),
            ]);
    }
}
EOF

put $D/RelationManagers/ProductsRelationManager.php <<'EOF'
<?php

namespace App\Filament\Resources\Apartments\RelationManagers;

use App\Support\Money;
use Filament\Actions\AttachAction;
use Filament\Actions\DetachAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/** Nuqtadagi mahsulotlar: qoldiq (bo'sh = umumiy) va ixtiyoriy narx (bo'sh = umumiy narx). */
class ProductsRelationManager extends RelationManager
{
    protected static string $relationship = 'products';

    protected static ?string $title = 'Mahsulotlar';

    protected static ?string $recordTitleAttribute = 'name';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')->label('Nomi')->searchable(),
                TextColumn::make('pivot.stock')->label('Qoldiq')->placeholder('umumiy'),
                TextColumn::make('pivot.price')->label('Narx')
                    ->formatStateUsing(fn ($state): string => $state === null ? 'umumiy' : Money::display($state)),
            ])
            ->headerActions([
                AttachAction::make()
                    ->preloadRecordSelect()
                    ->recordSelectSearchColumns(['name'])
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect(),
                        TextInput::make('stock')->label('Qoldiq')->numeric()->integer()->minValue(0),
                        TextInput::make('price')->label('Narx')->numeric()->minValue(0)->suffix(Money::suffix()),
                    ]),
            ])
            ->recordActions([
                DetachAction::make(),
            ]);
    }
}
EOF

# ---------------------------------------------------------------- T3.5 policy + docs
put app/Policies/ApartmentPolicy.php <<'EOF'
<?php

namespace App\Policies;

use App\Policies\Concerns\AdminOnlyByDefault;

/** Apartmentlarni faqat admin boshqaradi (AdminOnlyByDefault: boshqa rollar hech narsa qila olmaydi). */
class ApartmentPolicy
{
    use AdminOnlyByDefault;
}
EOF

if ! grep -q "FAZA 3: Apartments" docs/permissions.md; then
  backup docs/permissions.md
  cat >> docs/permissions.md <<'EOF'

## Apartments (FAZA 3)
- `Apartment` resursi: faqat admin (ApartmentPolicy). Asosiy apartment (`slug=asosiy`) o'chirilmaydi.
- Ko'rinish (`ApartmentScope`, `Order` va `Courier` da): admin hamma nuqtani ko'radi; moderator/operator faqat biriktirilgan nuqtalarni (`apartment_user`). Nuqtasi bo'lmagan yozuvlar va nuqtasiz xodim cheklanmaydi (xavfsiz zaxira). Konsol, navbat va mijoz/kuryer so'rovlari scope bilan cheklanmaydi.
- Yangi xodim avtomatik Asosiy apartmentga biriktiriladi; admin boshqa nuqtaga o'tkazadi.
- Yangi buyurtma/kuryer nuqtasi: `ApartmentContext::current()` (xodim: tanlangan, mijoz: `users.apartment_id`, aks holda Asosiy).
- Mahsulot/mijoz bo'yicha scope va nuqta tanlash UI: FAZA 4 (G bilan birga).
EOF
fi

# ---------------------------------------------------------------- T3.6 testlar
put tests/Feature/ApartmentFoundationTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Models\Apartment;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Services\ApartmentContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MakesCouriers;
use Tests\TestCase;

class ApartmentFoundationTest extends TestCase
{
    use MakesCouriers, RefreshDatabase;

    private function order(?int $apartmentId = null): Order
    {
        $order = Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => 'pending',
            'total_price' => '10000.00',
        ]);

        if ($apartmentId) {
            $order->forceFill(['apartment_id' => $apartmentId])->saveQuietly();
        }

        return $order->fresh();
    }

    public function test_main_apartment_exists_after_migration(): void
    {
        $main = Apartment::main();

        $this->assertNotNull($main);
        $this->assertSame(Apartment::MAIN_SLUG, $main->slug);
    }

    public function test_new_order_defaults_to_main_apartment(): void
    {
        $this->assertSame(Apartment::main()->id, $this->order()->apartment_id);
    }

    public function test_new_staff_is_attached_to_main_apartment(): void
    {
        $operator = User::factory()->operator()->create();

        $this->assertSame([Apartment::main()->id], $operator->apartments()->pluck('apartments.id')->all());
    }

    public function test_admin_sees_all_apartments(): void
    {
        $second = Apartment::factory()->create();
        $a = $this->order();
        $b = $this->order($second->id);

        $this->actingAs(User::factory()->admin()->create());

        $this->assertEqualsCanonicalizing([$a->id, $b->id], Order::query()->pluck('id')->all());
    }

    public function test_staff_of_other_apartment_does_not_see_orders_and_couriers(): void
    {
        $second = Apartment::factory()->create();
        $mainOrder = $this->order();
        $secondOrder = $this->order($second->id);

        $courierUser = $this->makeCourier();
        $courier = Courier::withoutGlobalScopes()->where('user_id', $courierUser->id)->firstOrFail();
        $courier->forceFill(['apartment_id' => $second->id])->saveQuietly();

        $operator = User::factory()->operator()->create();
        $operator->apartments()->sync([$second->id]);

        $this->actingAs($operator);
        $this->assertSame([$secondOrder->id], Order::query()->pluck('id')->all());
        $this->assertSame(1, Courier::query()->count());

        $mainOperator = User::factory()->operator()->create();
        $this->actingAs($mainOperator);
        $this->assertSame([$mainOrder->id], Order::query()->pluck('id')->all());
        $this->assertSame(0, Courier::query()->where('id', $courier->id)->count());
    }

    public function test_admin_links_staff_courier_and_product_to_second_apartment(): void
    {
        $second = Apartment::factory()->create();
        $operator = User::factory()->operator()->create();
        $courierUser = $this->makeCourier();
        $courier = Courier::withoutGlobalScopes()->where('user_id', $courierUser->id)->firstOrFail();
        $product = Product::factory()->create();

        $second->staff()->attach($operator->id);
        $second->couriers()->save($courier);
        $second->products()->attach($product->id, ['stock' => 5, 'price' => '1000.00']);

        $this->assertTrue($second->staff()->whereKey($operator->id)->exists());
        $this->assertSame($second->id, $courier->fresh()->apartment_id);
        $this->assertSame(5, (int) $second->products()->first()->pivot->stock);
    }

    public function test_context_uses_selected_apartment_only_if_allowed(): void
    {
        $second = Apartment::factory()->create();
        $operator = User::factory()->operator()->create();
        $ctx = app(ApartmentContext::class);

        $this->assertFalse($ctx->select($operator, $second->id));
        $operator->apartments()->attach($second->id);
        $this->assertTrue($ctx->select($operator, $second->id));
        $this->assertSame($second->id, $ctx->current($operator)->id);
    }

    public function test_customer_context_is_main_by_default(): void
    {
        $this->assertSame(Apartment::main()->id, app(ApartmentContext::class)->current(User::factory()->create())->id);
    }

    public function test_only_admin_can_manage_apartments(): void
    {
        $this->assertTrue(User::factory()->admin()->create()->can('viewAny', Apartment::class));
        $this->assertFalse(User::factory()->operator()->create()->can('viewAny', Apartment::class));
        $this->assertFalse(User::factory()->moderator()->create()->can('create', Apartment::class));
    }
}
EOF

# ---------------------------------------------------------------- progress
if ! grep -q "FAZA 3" docs/progress.md || ! grep -q "T3.6" docs/progress.md; then
  backup docs/progress.md
  cat >> docs/progress.md <<'EOF'

## FAZA 3 — Apartments poydevori (bajarildi, testlarni ishga tushirish kerak)
- T3.1 migratsiyalar + data-migratsiya (Asosiy apartment), T3.2 modellar/factory, T3.3 ApartmentContext + ApartmentScope (Order, Courier) + BelongsToApartment, T3.4 Filament ApartmentResource (xodim/kuryer/mahsulot relation manager), T3.5 ApartmentPolicy + docs/permissions.md, T3.6 tests/Feature/ApartmentFoundationTest.php.
- Qoldi: FAZA G (geo, eng yaqin punkt) + FAZA F4 (mahsulot/mijoz scope, nuqta tanlash UI, savat bitta nuqtada), keyin F2 qoldig'i, L, D, R, F5-F7.
EOF
fi

echo
echo "Tayyor. Endi:"
echo "  ./vendor/bin/sail artisan migrate"
echo "  ./vendor/bin/sail artisan test --filter=ApartmentFoundationTest"
echo "  ./vendor/bin/sail artisan test        # eski testlar yashil qolishi kerak"
echo "Zaxira: $B"
