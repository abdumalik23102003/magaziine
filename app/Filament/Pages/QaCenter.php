<?php

namespace App\Filament\Pages;

use App\Enums\CourierVehicle;
use App\Enums\UserRole;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Models\QaMessage;
use App\Models\User;
use App\Services\Accounts\QaImpersonation;
use App\Services\Couriers\CourierService;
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
    use TranslatesPageLabels;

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

    /**
     * Botdan chiqqan (fake) xabarlar: kimga va nima.
     *
     * @return Collection<int, array{id: int, at: ?string, to: string, method: string, text: string, buttons: list<string>}>
     */
    #[Computed]
    public function outbox(): Collection
    {
        $messages = QaMessage::query()->latest('id')->limit(40)->get();

        $users = $messages->isEmpty() ? collect() : User::query()
            ->whereIn('telegram_id', $messages->pluck('chat_id')->all())
            ->get(['id', 'name', 'telegram_id'])
            ->keyBy(fn (User $user): string => (string) $user->telegram_id);

        return $messages->map(fn (QaMessage $message): array => [
            'id' => $message->id,
            'at' => $message->created_at?->format('H:i:s'),
            'to' => $users->get($message->chat_id)?->name ?? 'chat '.$message->chat_id,
            'method' => $message->method,
            'text' => $message->plainText(),
            'buttons' => $message->buttonLabels(),
        ]);
    }

    public function clearOutbox(): void
    {
        abort_unless(static::canAccess(), 403);

        QaMessage::query()->delete();
        unset($this->outbox);

        Notification::make()->success()->title(__('Xabarlar jurnali tozalandi'))->send();
    }

    /** Shu brauzerda ochadi: admin "Chiqish" bosganda parolsiz qaytadi. */
    public function openAs(int $id, string $role): void
    {
        abort_unless(static::canAccess(), 403);

        try {
            $url = app(QaImpersonation::class)->start(auth()->user(), User::query()->findOrFail($id), $role);
        } catch (\DomainException $e) {
            Notification::make()->danger()->title(__($e->getMessage()))->send();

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
            Notification::make()->danger()->title(__($e->getMessage()))->send();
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
            Notification::make()->danger()->title(__((string) collect($e->errors())->flatten()->first()))->send();

            return;
        }

        unset($this->people);
        Notification::make()->success()->title(__(':name kuryer qilindi', ['name' => $user->name]))->send();
    }
}
