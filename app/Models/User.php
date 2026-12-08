<?php

namespace App\Models;

use App\Enums\UserRole;
use App\Support\Demo\PublicDemo;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Models\Contracts\HasAvatar;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

/** role va is_active ataylab $fillable da yo'q: oddiy forma orqali o'zgarmasin. */
#[Fillable(['name', 'email', 'password', 'phone', 'address'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAvatar
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => 'customer',
        'is_active' => true,
        'has_password' => true,
        'telegram_notifications' => true,
    ];

    /** @var array<int, int>|null */
    protected ?array $brandIdsCache = null;

    protected static function booted(): void
    {
        static::updating(fn (User $user) => PublicDemo::guardUpdate($user));
        static::deleting(fn (User $user) => PublicDemo::guardDelete($user));
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'is_active' => 'boolean',
            'has_password' => 'boolean',
            'telegram_notifications' => 'boolean',
        ];
    }

    public function hasRole(UserRole ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(UserRole::Admin);
    }

    /** Admin panelga kira oladigan xodimlar. */
    public function isStaff(): bool
    {
        return $this->hasRole(UserRole::Admin, UserRole::Moderator, UserRole::Operator);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isStaff(),
            'partner' => $this->hasRole(UserRole::Partner, UserRole::Admin),
            default => false,
        };
    }

    /** Faqat Telegram orqali kiriladigan hisob (email va Google/GitHub yo'q): sayt hisobiga qo'shsa bo'ladi. */
    public function isTelegramPlaceholder(): bool
    {
        return $this->email === null
            && $this->hasRole(UserRole::Customer)
            && ! $this->socialAccounts()->exists();
    }

    /** Profil rasmi URL i (yo'q bo'lsa null: sayt bosh harf, Filament standart avatar ko'rsatadi). */
    public function avatarUrl(): ?string
    {
        return $this->avatar_path ? Storage::disk('public')->url($this->avatar_path) : null;
    }

    /** Filament panellaridagi avatar (admin va partner). */
    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatarUrl();
    }

    /** Google / GitHub hisoblari (Telegram bu yerda emas: u users.telegram_id da). */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(SocialAccount::class);
    }

    public function carts(): HasMany
    {
        return $this->hasMany(Cart::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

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

    /** Hamkor boshqaradigan brendlar. */
    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class)->withTimestamps();
    }

    public function ownsBrand(?int $brandId): bool
    {
        if ($brandId === null) {
            return false;
        }

        $this->brandIdsCache ??= $this->brands()->pluck('brands.id')->map(fn ($id): int => (int) $id)->all();

        return in_array($brandId, $this->brandIdsCache, true);
    }

    /** Xodim ishlaydigan nuqtalar (apartment_user). */
    public function apartments(): BelongsToMany
    {
        return $this->belongsToMany(Apartment::class, 'apartment_user')->withTimestamps();
    }

    /** Mijozning asosiy nuqtasi (users.apartment_id). */
    public function apartment(): BelongsTo
    {
        return $this->belongsTo(Apartment::class);
    }
}
