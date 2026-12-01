#!/usr/bin/env bash
# kuryer-f2-t2-filament.sh  |  FAZA 2, T2.2: Filament CourierResource (admin va moderator)
# Loyiha ildizida:  bash kuryer-f2-t2-filament.sh   (avval kuryer-f2-t1-modellar.sh ishga tushirilgan bo'lishi kerak)
# Nima qiladi:
#   - CourierService: telefon bo'yicha qo'shish, tahrirlash, bloklash/ochish, olib tashlash (tranzaksiya, lock, audit)
#   - CourierPolicy: admin va moderator boshqaradi, operator/mijoz/hamkor ko'rmaydi
#   - Filament `Kuryerlar` sahifasi: ro'yxat, filtr, tahrir (telefon, transport, yetkazish haqi), bloklash, olib tashlash
set -euo pipefail

[ -f artisan ] || { echo "Xato: loyiha ildizida (artisan turgan papkada) ishga tushiring." >&2; exit 1; }
[ -f app/Models/Courier.php ] || { echo "Xato: avval kuryer-f2-t1-modellar.sh ni ishga tushiring." >&2; exit 1; }

TS="$(date +%Y%m%d-%H%M%S)"; BK="storage/app/script-backups/$TS-f2t2"
bk() { if [ -f "$1" ]; then mkdir -p "$BK/$(dirname "$1")"; cp "$1" "$BK/$1"; fi; return 0; }

echo ">> 1/5 CourierService"
bk app/Services/CourierService.php
cat > app/Services/CourierService.php <<'EOF'
<?php

namespace App\Services;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Kuryer profillari: qo'shish, tahrirlash, bloklash, olib tashlash. Hammasi tranzaksiya, lock va audit bilan. */
class CourierService
{
    /** Shu holatlardagi buyurtmasi bor kuryerni olib tashlab bo'lmaydi. */
    private const ACTIVE_ORDERS = [OrderStatus::Assigned, OrderStatus::OnTheWay, OrderStatus::Arrived];

    public function __construct(private AuditLogger $audit) {}

    /** Telefon raqami bo'yicha faol mijozni topadi (probel, tire va qavslar e'tiborga olinmaydi). */
    public function findCustomerByPhone(string $phone): User
    {
        $clean = $this->cleanPhone($phone);
        $digits = preg_replace('/\D+/', '', $clean) ?? '';
        $tail = substr($digits, -9);

        $matches = User::query()
            ->where('role', UserRole::Customer->value)
            ->where('is_active', true)
            ->whereNotNull('phone')
            ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, ' ', ''), '-', ''), '(', ''), ')', ''), '+', '') LIKE ?", ['%'.$tail])
            ->limit(2)
            ->get();

        if ($matches->isEmpty()) {
            $this->fail('phone', 'No customer with this phone number.');
        }

        if ($matches->count() > 1) {
            $this->fail('phone', 'Several customers share this phone number. Use the invite link instead.');
        }

        return $matches->first();
    }

    public function add(
        User $user,
        string $phone,
        ?User $by = null,
        CourierVehicle $vehicle = CourierVehicle::None,
        string|int|float $rate = 0,
    ): Courier {
        $phone = $this->cleanPhone($phone);
        $rate = $this->rate($rate);

        return DB::transaction(function () use ($user, $phone, $by, $vehicle, $rate): Courier {
            $account = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if (! $account->is_active) {
                $this->fail('user', 'This account is disabled.');
            }

            // Xodim va hamkor hisoblari kuryer bo'lmaydi: kuryer oddiy mijoz hisobida ishlaydi.
            if (! $account->hasRole(UserRole::Customer)) {
                $this->fail('user', 'Only customer accounts can become couriers.');
            }

            $existing = Courier::withTrashed()->where('user_id', $account->id)->lockForUpdate()->first();

            if ($existing && ! $existing->trashed()) {
                $this->fail('user', 'This user is already a courier.');
            }

            $attributes = [
                'phone' => $phone,
                'vehicle' => $vehicle,
                'status' => CourierStatus::Active,
                'on_shift' => false,
                'on_pause' => false,
                'shift_started_at' => null,
                'delivery_rate' => $rate,
                'added_by' => $by?->getKey(),
            ];

            if ($existing) {
                // Avval olib tashlangan kuryer qayta qo'shilsa, eski profil tiklanadi (kassa tarixi saqlanadi).
                $existing->restore();
                $existing->forceFill($attributes)->save();
                $courier = $existing;
            } else {
                $courier = new Courier(['user_id' => $account->id] + $attributes);
                $courier->save();
            }

            if (blank($account->phone)) {
                $account->forceFill(['phone' => $phone])->save();
            }

            $this->audit->record('courier.created', $courier, null, [
                'user_id' => $account->id,
                'vehicle' => $vehicle->value,
                'delivery_rate' => $rate,
                'restored' => $existing !== null,
            ], $by);

            return $courier;
        });
    }

    /**
     * Telefon, transport va yetkazish haqini yangilaydi. Faqat berilgan kalitlar o'zgaradi.
     *
     * @param  array<string, mixed>  $data  phone, vehicle, delivery_rate
     */
    public function update(Courier $courier, array $data, ?User $by = null): Courier
    {
        $changes = [];

        if (array_key_exists('phone', $data)) {
            $changes['phone'] = $this->cleanPhone((string) $data['phone']);
        }

        if (array_key_exists('vehicle', $data)) {
            $changes['vehicle'] = $data['vehicle'] instanceof CourierVehicle
                ? $data['vehicle']
                : (CourierVehicle::tryFrom((string) $data['vehicle']) ?? $this->fail('vehicle', 'Unknown vehicle.'));
        }

        if (array_key_exists('delivery_rate', $data)) {
            $changes['delivery_rate'] = $this->rate($data['delivery_rate']);
        }

        return DB::transaction(function () use ($courier, $changes, $by): Courier {
            $locked = $this->lock($courier);
            $old = [];
            $new = [];

            foreach ($changes as $field => $value) {
                $before = $this->scalar($locked->{$field});
                $after = $this->scalar($value);

                if ((string) $before !== (string) $after) {
                    $old[$field] = $before;
                    $new[$field] = $after;
                }
            }

            if ($new === []) {
                return $locked;
            }

            $locked->forceFill($changes)->save();
            $this->audit->record('courier.updated', $locked, $old, $new, $by);

            return $locked;
        });
    }

    /** Kuryerni bloklaydi: ochiq smena yopiladi, u yangi buyurtma ola olmaydi. Mavjud buyurtmalari qoladi. */
    public function block(Courier $courier, ?User $by = null): Courier
    {
        return DB::transaction(function () use ($courier, $by): Courier {
            $locked = $this->lock($courier);

            if ($locked->status === CourierStatus::Blocked) {
                return $locked;
            }

            $this->closeShifts($locked, $by);
            $locked->forceFill([
                'status' => CourierStatus::Blocked,
                'on_shift' => false,
                'on_pause' => false,
                'shift_started_at' => null,
            ])->save();

            $this->audit->record('courier.blocked', $locked, ['status' => 'active'], ['status' => 'blocked'], $by);

            return $locked;
        });
    }

    public function unblock(Courier $courier, ?User $by = null): Courier
    {
        return DB::transaction(function () use ($courier, $by): Courier {
            $locked = $this->lock($courier);

            if ($locked->status === CourierStatus::Active) {
                return $locked;
            }

            $locked->forceFill(['status' => CourierStatus::Active])->save();
            $this->audit->record('courier.unblocked', $locked, ['status' => 'blocked'], ['status' => 'active'], $by);

            return $locked;
        });
    }

    /** Kuryerlikdan olib tashlaydi (profil yashirin saqlanadi, mijoz hisobi o'zgarmaydi). */
    public function remove(Courier $courier, ?User $by = null): void
    {
        DB::transaction(function () use ($courier, $by): void {
            $locked = $this->lock($courier);

            $busy = Order::query()
                ->where('courier_id', $locked->id)
                ->whereIn('status', array_map(fn (OrderStatus $status): string => $status->value, self::ACTIVE_ORDERS))
                ->exists();

            if ($busy) {
                $this->fail('courier', 'This courier has active orders. Reassign them first.');
            }

            $this->closeShifts($locked, $by);
            $locked->forceFill(['on_shift' => false, 'on_pause' => false, 'shift_started_at' => null])->save();
            $locked->delete();

            $this->audit->record('courier.removed', $locked, ['user_id' => $locked->user_id], null, $by);
        });
    }

    /** Telefonni tozalaydi va tekshiradi: faqat raqam, +, qavs, tire va probel; 7-32 belgi. */
    public function cleanPhone(string $phone): string
    {
        $value = Str::squish($phone);

        if (mb_strlen($value) < 7 || mb_strlen($value) > 32 || ! preg_match('/^[0-9+()\-\s]+$/', $value)) {
            $this->fail('phone', 'Enter a valid phone number.');
        }

        return $value;
    }

    private function rate(string|int|float|null $rate): string
    {
        if (! is_numeric($rate) || (float) $rate < 0 || (float) $rate > 999999999) {
            $this->fail('delivery_rate', 'The delivery rate must be a number from 0.');
        }

        return Money::format(Money::cents($rate));
    }

    private function lock(Courier $courier): Courier
    {
        return Courier::query()->whereKey($courier->getKey())->lockForUpdate()->firstOrFail();
    }

    private function closeShifts(Courier $courier, ?User $by): void
    {
        CourierShift::query()
            ->where('courier_id', $courier->id)
            ->whereNull('ended_at')
            ->update(['ended_at' => now(), 'closed_by' => $by?->getKey()]);
    }

    private function scalar(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
EOF
echo "  yozildi: app/Services/CourierService.php"

echo ">> 2/5 CourierPolicy"
bk app/Policies/CourierPolicy.php
cat > app/Policies/CourierPolicy.php <<'EOF'
<?php

namespace App\Policies;

use App\Models\User;
use App\Policies\Concerns\AdminOnlyByDefault;
use App\Support\Staff;

/** Kuryerlarni admin va moderator boshqaradi. Operator, mijoz va hamkor ko'rmaydi. */
class CourierPolicy
{
    use AdminOnlyByDefault;

    public function viewAny(User $user): bool
    {
        return Staff::isModerator($user);
    }

    public function view(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }

    public function create(User $user): bool
    {
        return Staff::isModerator($user);
    }

    public function update(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }

    public function delete(User $user, mixed $record = null): bool
    {
        return Staff::isModerator($user);
    }
}
EOF
echo "  yozildi: app/Policies/CourierPolicy.php"

echo ">> 3/5 Filament resurs"
mkdir -p app/Filament/Resources/Couriers/{Actions,Pages,Schemas,Tables}

bk app/Filament/Resources/Couriers/CourierResource.php
cat > app/Filament/Resources/Couriers/CourierResource.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers;

use App\Filament\Resources\Couriers\Pages\EditCourier;
use App\Filament\Resources\Couriers\Pages\ListCouriers;
use App\Filament\Resources\Couriers\Schemas\CourierForm;
use App\Filament\Resources\Couriers\Tables\CouriersTable;
use App\Models\Courier;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/** Kuryerlar (admin va moderator; CourierPolicy). Yangi kuryer: telefon bo'yicha yoki taklif havolasi orqali. */
class CourierResource extends Resource
{
    protected static ?string $model = Courier::class;

    protected static ?string $recordTitleAttribute = 'phone';

    protected static ?string $navigationLabel = 'Kuryerlar';

    protected static ?string $modelLabel = 'kuryer';

    protected static ?string $pluralModelLabel = 'Kuryerlar';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static ?int $navigationSort = 8;

    public static function form(Schema $schema): Schema
    {
        return CourierForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CouriersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCouriers::route('/'),
            'edit' => EditCourier::route('/{record}/edit'),
        ];
    }
}
EOF

bk app/Filament/Resources/Couriers/Schemas/CourierForm.php
cat > app/Filament/Resources/Couriers/Schemas/CourierForm.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers\Schemas;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CourierForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            // Faqat ko'rsatish uchun: hisob o'zgarmaydi.
            TextInput::make('owner_name')
                ->label('Hisob')
                ->disabled()
                ->dehydrated(false)
                ->formatStateUsing(fn (?Courier $record): string => (string) ($record?->user?->name ?? '')),
            TextInput::make('phone')
                ->label('Telefon')
                ->required()
                ->minLength(7)
                ->maxLength(32)
                ->regex('/^[0-9+()\-\s]+$/'),
            Select::make('vehicle')
                ->label('Transport')
                ->options(CourierVehicle::class)
                ->required(),
            TextInput::make('delivery_rate')
                ->label('Har yetkazish uchun haq (USD)')
                ->numeric()
                ->minValue(0)
                ->required(),
        ]);
    }
}
EOF

bk app/Filament/Resources/Couriers/Tables/CouriersTable.php
cat > app/Filament/Resources/Couriers/Tables/CouriersTable.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers\Tables;

use App\Enums\CourierStatus;
use App\Filament\Resources\Couriers\Actions\CourierActions;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class CouriersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('user.name')->label('Kuryer')->searchable()->sortable(),
                TextColumn::make('phone')->label('Telefon')->searchable(),
                TextColumn::make('vehicle')->label('Transport')->badge(),
                TextColumn::make('status')->label('Holat')->badge()->sortable(),
                IconColumn::make('on_shift')->label('Smenada')->boolean(),
                TextColumn::make('delivery_rate')->label('Yetkazish haqi')->money('USD')->sortable(),
                TextColumn::make('orders_count')->counts('orders')->label('Buyurtmalar')->sortable(),
                TextColumn::make('created_at')->label("Qo'shilgan")->dateTime()->sortable(),
            ])
            ->modifyQueryUsing(fn ($query) => $query->with('user'))
            ->defaultSort('id', 'desc')
            ->filters([
                SelectFilter::make('status')->label('Holat')->options(CourierStatus::class),
                TernaryFilter::make('on_shift')->label('Smenada'),
            ])
            ->recordActions([
                EditAction::make(),
                CourierActions::block(),
                CourierActions::unblock(),
                CourierActions::remove(),
            ]);
    }
}
EOF

bk app/Filament/Resources/Couriers/Actions/CourierActions.php
cat > app/Filament/Resources/Couriers/Actions/CourierActions.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers\Actions;

use App\Enums\CourierVehicle;
use App\Models\Courier;
use App\Services\CourierService;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/** Kuryer tugmalari. Ko'rinish ham, bajarish ham CourierPolicy orqali. */
class CourierActions
{
    public static function addByPhone(): Action
    {
        return Action::make('addByPhone')
            ->label("Telefon bo'yicha qo'shish")
            ->icon('heroicon-o-phone')
            ->color('primary')
            ->modalHeading("Mavjud mijozni kuryer qilish")
            ->schema([
                TextInput::make('phone')
                    ->label('Mijoz telefoni')
                    ->helperText("Mijoz saytda yoki botda ro'yxatdan o'tgan va telefonini profiliga yozgan bo'lishi kerak.")
                    ->required()
                    ->minLength(7)
                    ->maxLength(32)
                    ->regex('/^[0-9+()\-\s]+$/'),
                Select::make('vehicle')
                    ->label('Transport')
                    ->options(CourierVehicle::class)
                    ->default(CourierVehicle::None->value)
                    ->required(),
                TextInput::make('delivery_rate')
                    ->label('Har yetkazish uchun haq (USD)')
                    ->numeric()
                    ->minValue(0)
                    ->default(0)
                    ->required(),
            ])
            ->visible(fn (): bool => (bool) auth()->user()?->can('create', Courier::class))
            ->action(function (array $data): void {
                abort_unless(auth()->user()?->can('create', Courier::class), 403);

                self::run(function () use ($data): void {
                    $service = app(CourierService::class);
                    $user = $service->findCustomerByPhone((string) $data['phone']);

                    $service->add(
                        $user,
                        (string) $data['phone'],
                        auth()->user(),
                        CourierVehicle::from((string) $data['vehicle']),
                        $data['delivery_rate'],
                    );
                }, "Kuryer qo'shildi");
            });
    }

    public static function block(): Action
    {
        return Action::make('block')
            ->label('Bloklash')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->requiresConfirmation()
            ->modalDescription("Kuryerning ochiq smenasi yopiladi va u yangi buyurtma ola olmaydi. Mavjud buyurtmalarini qayta biriktirish kerak bo'ladi.")
            ->visible(fn (Courier $record): bool => $record->isActive() && (bool) auth()->user()?->can('update', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->block(self::authorized($record, 'update'), auth()->user()),
                'Kuryer bloklandi',
            ));
    }

    public static function unblock(): Action
    {
        return Action::make('unblock')
            ->label('Blokdan chiqarish')
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->requiresConfirmation()
            ->visible(fn (Courier $record): bool => ! $record->isActive() && (bool) auth()->user()?->can('update', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->unblock(self::authorized($record, 'update'), auth()->user()),
                'Kuryer blokdan chiqarildi',
            ));
    }

    public static function remove(): Action
    {
        return Action::make('remove')
            ->label('Olib tashlash')
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->requiresConfirmation()
            ->modalDescription("Kuryerlik olib tashlanadi. Mijoz hisobi va kassa tarixi saqlanadi, kerak bo'lsa qayta qo'shish mumkin.")
            ->visible(fn (Courier $record): bool => (bool) auth()->user()?->can('delete', $record))
            ->action(fn (Courier $record) => self::run(
                fn () => app(CourierService::class)->remove(self::authorized($record, 'delete'), auth()->user()),
                'Kuryer olib tashlandi',
            ));
    }

    private static function authorized(Courier $record, string $ability): Courier
    {
        abort_unless(auth()->user()?->can($ability, $record), 403);

        return $record;
    }

    private static function run(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title((string) collect($e->errors())->flatten()->first())->danger()->send();

            return;
        }

        Notification::make()->title($success)->success()->send();
    }
}
EOF

bk app/Filament/Resources/Couriers/Pages/ListCouriers.php
cat > app/Filament/Resources/Couriers/Pages/ListCouriers.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\Actions\CourierActions;
use App\Filament\Resources\Couriers\CourierResource;
use Filament\Resources\Pages\ListRecords;

class ListCouriers extends ListRecords
{
    protected static string $resource = CourierResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CourierActions::addByPhone(),
        ];
    }
}
EOF

bk app/Filament/Resources/Couriers/Pages/EditCourier.php
cat > app/Filament/Resources/Couriers/Pages/EditCourier.php <<'EOF'
<?php

namespace App\Filament\Resources\Couriers\Pages;

use App\Filament\Resources\Couriers\CourierResource;
use App\Services\CourierService;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class EditCourier extends EditRecord
{
    protected static string $resource = CourierResource::class;

    /** Saqlash servis orqali: lock va audit bilan. */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(CourierService::class)->update($record, $data, auth()->user());
        } catch (ValidationException $e) {
            Notification::make()->danger()->title((string) collect($e->errors())->flatten()->first())->send();
            $this->halt();
        }

        return $record;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
EOF
echo "  yozildi: Filament/Resources/Couriers/*"

echo ">> 4/5 Testlar"
cat > tests/Feature/CourierAdminTest.php <<'EOF'
<?php

namespace Tests\Feature;

use App\Enums\CourierStatus;
use App\Enums\CourierVehicle;
use App\Enums\OrderStatus;
use App\Filament\Resources\Couriers\Pages\EditCourier;
use App\Filament\Resources\Couriers\Pages\ListCouriers;
use App\Models\AuditLog;
use App\Models\Courier;
use App\Models\CourierShift;
use App\Models\Order;
use App\Models\User;
use App\Services\CourierService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class CourierAdminTest extends TestCase
{
    use RefreshDatabase;

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->forceFill(['role' => $role])->save();

        return $user;
    }

    private function service(): CourierService
    {
        return app(CourierService::class);
    }

    private function customerWithPhone(string $phone): User
    {
        return User::factory()->create(['phone' => $phone]);
    }

    // ---- Ruxsatlar ----

    public function test_only_admin_and_moderator_manage_couriers(): void
    {
        foreach (['admin', 'moderator'] as $role) {
            $user = $this->staff($role);
            $this->assertTrue($user->can('viewAny', Courier::class), $role);
            $this->assertTrue($user->can('create', Courier::class), $role);
        }

        foreach (['operator', 'partner'] as $role) {
            $user = $this->staff($role);
            $this->assertFalse($user->can('viewAny', Courier::class), $role);
            $this->assertFalse($user->can('create', Courier::class), $role);
        }

        $this->assertFalse(User::factory()->create()->can('viewAny', Courier::class));
    }

    public function test_a_disabled_moderator_has_no_access(): void
    {
        $moderator = $this->staff('moderator');
        $moderator->forceFill(['is_active' => false])->save();

        $this->assertFalse($moderator->can('viewAny', Courier::class));
    }

    public function test_admin_and_moderator_open_the_pages_operator_does_not(): void
    {
        $courier = Courier::factory()->create();

        foreach (['admin', 'moderator'] as $role) {
            $this->actingAs($this->staff($role));
            $this->get('/admin/couriers')->assertOk();
            $this->get("/admin/couriers/{$courier->id}/edit")->assertOk();
        }

        $this->actingAs($this->staff('operator'));
        $this->get('/admin/couriers')->assertForbidden();

        $this->actingAs(User::factory()->create());
        $this->get('/admin/couriers')->assertForbidden();
    }

    // ---- Servis ----

    public function test_a_customer_is_found_by_phone_in_any_format(): void
    {
        $user = $this->customerWithPhone('+998 90 123-45-67');

        $this->assertTrue($this->service()->findCustomerByPhone('998901234567')->is($user));
        $this->assertTrue($this->service()->findCustomerByPhone('(90) 123 45 67')->is($user));
    }

    public function test_an_unknown_or_ambiguous_phone_is_refused(): void
    {
        $this->customerWithPhone('+998901111111');
        $this->customerWithPhone('+998902222222');
        // Boshqa davlat kodi, oxirgi 9 raqami bir xil.
        $this->customerWithPhone('+7 902 222 222');

        try {
            $this->service()->findCustomerByPhone('+998909999999');
            $this->fail('Telefon topilmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }

        try {
            $this->service()->findCustomerByPhone('902222222');
            $this->fail('Ikkita mijoz bo\'lgani uchun rad etilishi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('phone', $e->errors());
        }
    }

    public function test_staff_and_partner_phones_are_never_matched(): void
    {
        $admin = $this->staff('admin');
        $admin->forceFill(['phone' => '+998903333333'])->save();

        $this->expectException(ValidationException::class);

        $this->service()->findCustomerByPhone('+998903333333');
    }

    public function test_adding_a_courier_keeps_the_customer_role_and_writes_audit(): void
    {
        $by = $this->staff('moderator');
        $user = User::factory()->create(['phone' => null]);

        $courier = $this->service()->add($user, ' +998 90 555 66 77 ', $by, CourierVehicle::Moto, '1.5');

        $this->assertSame('+998 90 555 66 77', $courier->phone);
        $this->assertSame(CourierVehicle::Moto, $courier->vehicle);
        $this->assertSame('1.50', $courier->delivery_rate);
        $this->assertSame($by->id, $courier->added_by);
        $this->assertSame('customer', $user->fresh()->role->value);
        // Mijoz profilida telefon bo'lmasa, to'ldiriladi.
        $this->assertSame('+998 90 555 66 77', $user->fresh()->phone);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.created')->where('actor_id', $by->id)->count());
    }

    public function test_one_user_cannot_be_added_twice(): void
    {
        $user = User::factory()->create();
        $this->service()->add($user, '+998901234567');

        $this->expectException(ValidationException::class);

        $this->service()->add($user, '+998901234567');
    }

    public function test_staff_disabled_and_partner_accounts_cannot_become_couriers(): void
    {
        foreach (['admin', 'moderator', 'operator', 'partner'] as $role) {
            try {
                $this->service()->add($this->staff($role), '+998901234567');
                $this->fail("{$role} kuryer bo'lmasligi kerak edi.");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('user', $e->errors(), $role);
            }
        }

        $disabled = User::factory()->inactive()->create();
        $this->expectException(ValidationException::class);
        $this->service()->add($disabled, '+998901234567');
    }

    public function test_a_bad_phone_or_rate_is_refused(): void
    {
        $user = User::factory()->create();

        foreach ([['abc', 0], ['123', 0], ['+998901234567', -1], ['+998901234567', 'x']] as [$phone, $rate]) {
            try {
                $this->service()->add($user, $phone, null, CourierVehicle::None, $rate);
                $this->fail('Rad etilishi kerak edi: '.$phone.' / '.$rate);
            } catch (ValidationException $e) {
                $this->assertNotEmpty($e->errors());
            }
        }

        $this->assertSame(0, Courier::query()->count());
    }

    public function test_update_changes_only_given_fields_and_audits_the_difference(): void
    {
        $by = $this->staff('admin');
        $courier = Courier::factory()->create(['delivery_rate' => '1.00', 'phone' => '+998900000001']);

        $this->service()->update($courier, ['delivery_rate' => '2.5', 'vehicle' => 'car'], $by);

        $fresh = $courier->fresh();
        $this->assertSame('2.50', $fresh->delivery_rate);
        $this->assertSame(CourierVehicle::Car, $fresh->vehicle);
        $this->assertSame('+998900000001', $fresh->phone);

        $log = AuditLog::query()->where('action', 'courier.updated')->firstOrFail();
        $this->assertSame('1.00', $log->old_values['delivery_rate']);
        $this->assertSame('2.50', $log->new_values['delivery_rate']);

        // O'zgarish yo'q bo'lsa, qayta audit yozilmaydi.
        $this->service()->update($fresh, ['delivery_rate' => '2.50'], $by);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.updated')->count());
    }

    public function test_blocking_closes_the_open_shift_and_unblocking_restores_access(): void
    {
        $by = $this->staff('moderator');
        $courier = Courier::factory()->onShift()->create();
        $shift = CourierShift::create(['courier_id' => $courier->id, 'started_at' => now()->subHour()]);

        $this->service()->block($courier, $by);

        $fresh = $courier->fresh();
        $this->assertSame(CourierStatus::Blocked, $fresh->status);
        $this->assertFalse($fresh->on_shift);
        $this->assertNull($fresh->shift_started_at);
        $this->assertNotNull($shift->fresh()->ended_at);
        $this->assertSame($by->id, $shift->fresh()->closed_by);

        $this->service()->unblock($fresh, $by);

        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.blocked')->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.unblocked')->count());
    }

    public function test_blocking_twice_writes_one_audit_record(): void
    {
        $courier = Courier::factory()->create();

        $this->service()->block($courier);
        $this->service()->block($courier);

        $this->assertSame(1, AuditLog::query()->where('action', 'courier.blocked')->count());
    }

    public function test_removing_is_refused_while_the_courier_has_active_orders(): void
    {
        $courier = Courier::factory()->create();
        Order::create([
            'user_id' => User::factory()->create()->id,
            'customer_name' => 'Ali',
            'status' => OrderStatus::OnTheWay,
            'total_price' => '10.00',
            'courier_id' => $courier->id,
        ]);

        try {
            $this->service()->remove($courier);
            $this->fail('Faol buyurtmasi bor kuryer olib tashlanmasligi kerak edi.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('courier', $e->errors());
        }

        $this->assertNotNull(Courier::query()->find($courier->id));
    }

    public function test_a_removed_courier_can_be_added_again_with_the_same_profile(): void
    {
        $courier = Courier::factory()->create();
        $user = $courier->user;
        $this->service()->remove($courier);

        $this->assertNull(Courier::query()->find($courier->id));

        $again = $this->service()->add($user, '+998907777777', null, CourierVehicle::Bike, 3);

        $this->assertSame($courier->id, $again->id);
        $this->assertSame(CourierStatus::Active, $again->fresh()->status);
        $this->assertSame(1, Courier::query()->count());
    }

    // ---- Filament ----

    public function test_admin_adds_a_courier_by_phone_from_the_list_page(): void
    {
        $user = $this->customerWithPhone('+998 91 000-11-22');
        $this->actingAs($this->staff('admin'));

        Livewire::test(ListCouriers::class)
            ->callAction('addByPhone', ['phone' => '910001122', 'vehicle' => 'bike', 'delivery_rate' => 2]);

        $courier = Courier::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame(CourierVehicle::Bike, $courier->vehicle);
        $this->assertSame('2.00', $courier->delivery_rate);
    }

    public function test_the_list_page_blocks_and_unblocks(): void
    {
        $courier = Courier::factory()->create();
        $this->actingAs($this->staff('moderator'));

        Livewire::test(ListCouriers::class)->callTableAction('block', $courier);
        $this->assertSame(CourierStatus::Blocked, $courier->fresh()->status);

        Livewire::test(ListCouriers::class)->callTableAction('unblock', $courier);
        $this->assertSame(CourierStatus::Active, $courier->fresh()->status);
    }

    public function test_the_edit_page_saves_through_the_service(): void
    {
        $courier = Courier::factory()->create();
        $this->actingAs($this->staff('admin'));

        Livewire::test(EditCourier::class, ['record' => $courier->getRouteKey()])
            ->fillForm(['phone' => '+998 90 111 22 33', 'vehicle' => 'moto', 'delivery_rate' => 4])
            ->call('save')
            ->assertHasNoFormErrors();

        $fresh = $courier->fresh();
        $this->assertSame('+998 90 111 22 33', $fresh->phone);
        $this->assertSame(CourierVehicle::Moto, $fresh->vehicle);
        $this->assertSame('4.00', $fresh->delivery_rate);
        $this->assertSame(1, AuditLog::query()->where('action', 'courier.updated')->count());
    }
}
EOF
echo "  yozildi: tests/Feature/CourierAdminTest.php"

echo ">> 5/5 Tayyor"
cat <<'DONE'

==================== T2.2 TAYYOR ====================
Admin panelda: Kuryerlar (ro'yxat, tahrir, bloklash, olib tashlash, telefon bo'yicha qo'shish)
Buyruqlar:
  ./vendor/bin/sail artisan test --filter='CourierAdmin|CourierModels'
  ./vendor/bin/sail artisan test
  ./vendor/bin/sail bin pint
Zaxira: storage/app/script-backups/<vaqt>-f2t2
Keyingi: kuryer-f2-t3-taklif.sh
=====================================================
DONE
