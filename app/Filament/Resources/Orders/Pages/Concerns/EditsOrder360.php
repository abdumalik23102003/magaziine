<?php

namespace App\Filament\Resources\Orders\Pages\Concerns;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Services\Orders\OrderEditor;
use App\Services\Orders\OrderStateMachine;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Order 360 amallari: holat, mijoz ma'lumoti, manzil + pin, mahsulot qo'shish/soni/o'chirish.
 * Hammasi OrderEditor va OrderStateMachine orqali (ombor, jami, tarix, audit bir joyda). Sabab har amalda majburiy.
 */
trait EditsOrder360
{
    /** Xodim tahrirlay oladimi: yakunlanmagan buyurtma va OrderPolicy::update. */
    public function canEditOrder(): bool
    {
        $order = $this->getRecord();

        return auth()->user()?->can('update', $order) === true && ! $order->status->isFinal();
    }

    /**
     * Qo'lda o'tkazish mumkin bo'lgan holatlar. Delivered va Completed kuryer va kassa orqali o'tadi:
     * pul yozuvi (kassa kitobi) shu oqimsiz yaratilmaydi.
     *
     * @return array<string, string>
     */
    public function statusChoices(): array
    {
        $order = $this->getRecord();
        $machine = app(OrderStateMachine::class);
        $choices = [];

        foreach (OrderStatus::cases() as $status) {
            if (in_array($status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                continue;
            }

            if ($machine->can($order->status, $status, true)) {
                $choices[$status->value] = $status->getLabel();
            }
        }

        return $choices;
    }

    public function statusAction(): Action
    {
        return Action::make('status')
            ->label(__("Holatni o'zgartirish"))
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->modalHeading(fn (): string => __('Holat: :number', ['number' => $this->getRecord()->number]))
            ->modalDescription(__("Bekor qilinsa mahsulotlar omborga qaytadi. «Topshirildi» va «Yakunlandi» kuryer va kassa orqali o'tadi."))
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([
                Select::make('status')->label(__('Yangi holat'))->options(fn (): array => $this->statusChoices())->required(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $to = OrderStatus::tryFrom((string) ($data['status'] ?? ''));
                abort_unless($to !== null && array_key_exists($to->value, $this->statusChoices()), 422);

                $this->runEdit(
                    fn () => app(OrderStateMachine::class)->transition($this->getRecord(), $to, auth()->user(), 'staff', (string) $data['reason'], force: true),
                    "Holat o'zgartirildi",
                );
            });
    }

    public function detailsAction(): Action
    {
        return Action::make('details')
            ->label(__("Ma'lumotni tahrirlash"))
            ->icon('heroicon-o-pencil-square')
            ->color('gray')
            ->modalHeading(__("Mijoz va to'lov ma'lumoti"))
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(fn (): array => [
                'name' => $this->getRecord()->customer_name,
                'phone' => $this->getRecord()->phone,
                'delivery_method' => $this->getRecord()->delivery_method,
                'payment_method' => $this->getRecord()->payment_method,
                'note' => $this->getRecord()->note,
            ])
            ->schema([
                TextInput::make('name')->label(__('Qabul qiluvchi'))->required()->maxLength(120),
                TextInput::make('phone')->label(__('Telefon'))->required()->maxLength(32),
                Select::make('delivery_method')->label(__('Yetkazish usuli'))->options(fn (): array => $this->methodOptions('shop.delivery_methods')),
                Select::make('payment_method')->label(__("To'lov usuli"))->options(fn (): array => $this->methodOptions('shop.payment_methods')),
                TextInput::make('fee')->label(__("Yetkazish haqi (bo'sh qoldirsangiz qoida bo'yicha)"))->numeric()->minValue(0)->maxValue(9999),
                Textarea::make('note')->label(__('Izoh'))->maxLength(1000),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $input = ['name' => $data['name'], 'phone' => $data['phone'], 'note' => $data['note'] ?? null];

                foreach (['delivery_method', 'payment_method'] as $key) {
                    if (filled($data[$key] ?? null)) {
                        $input[$key] = $data[$key];
                    }
                }

                if (filled($data['fee'] ?? null)) {
                    $input['delivery_fee'] = $data['fee'];
                }

                $this->runEdit(
                    fn () => app(OrderEditor::class)->updateDetails($this->getRecord(), $input, auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Ma'lumot saqlandi",
                );
            });
    }

    public function addressAction(): Action
    {
        return Action::make('address')
            ->label(__('Manzil va pin'))
            ->icon('heroicon-o-map-pin')
            ->color('gray')
            ->modalHeading(__('Manzil va xaritadagi pin'))
            ->modalDescription(__('Pin (kenglik va uzunlik) ikkalasi birga kiritiladi. Kuryer xaritasi shu nuqtaga olib boradi.'))
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(function (): array {
                $order = $this->getRecord();

                return [
                    'city' => $order->delivery_city,
                    'address' => $order->delivery_street,
                    'house_number' => $order->delivery_house_number,
                    'apartment' => $order->delivery_apartment,
                    'entrance' => $order->delivery_entrance,
                    'floor' => $order->delivery_floor,
                    'district' => $order->delivery_district,
                    'delivery_lat' => $order->delivery_lat,
                    'delivery_lng' => $order->delivery_lng,
                ];
            })
            ->schema([
                TextInput::make('city')->label(__('Shahar'))->maxLength(50),
                TextInput::make('address')->label(__("Ko'cha"))->maxLength(150),
                TextInput::make('house_number')->label(__('Uy'))->maxLength(20),
                TextInput::make('apartment')->label(__('Kvartira'))->maxLength(50),
                TextInput::make('entrance')->label(__('Kirish'))->maxLength(20),
                TextInput::make('floor')->label(__('Qavat'))->maxLength(10),
                TextInput::make('district')->label(__('Tuman'))->maxLength(80),
                TextInput::make('delivery_lat')->label(__('Kenglik (lat)'))->numeric(),
                TextInput::make('delivery_lng')->label(__('Uzunlik (lng)'))->numeric(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $input = [];
                foreach (['city', 'address', 'house_number', 'apartment', 'entrance', 'floor', 'district', 'delivery_lat', 'delivery_lng'] as $key) {
                    $value = $data[$key] ?? null;
                    $input[$key] = $value === '' ? null : $value;
                }

                $this->runEdit(
                    fn () => app(OrderEditor::class)->updateDetails($this->getRecord(), $input, auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    'Manzil saqlandi',
                );
            });
    }

    public function addItemAction(): Action
    {
        return Action::make('addItem')
            ->label(__("Mahsulot qo'shish"))
            ->icon('heroicon-o-plus')
            ->color('primary')
            ->modalHeading(__("Mahsulot qo'shish"))
            ->modalDescription(__("Omborda bor va sotuvdagi mahsulotlar. Shu mahsulot buyurtmada bo'lsa uning soni oshadi."))
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([
                Select::make('variant_id')
                    ->label(__('Mahsulot (ID, nomi)'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => $this->variantOptions($search))
                    ->getOptionLabelUsing(fn ($value): ?string => $this->variantLabel((int) $value))
                    ->required(),
                TextInput::make('quantity')->label(__('Soni'))->numeric()->integer()->minValue(1)->default(1)->required(),
                $this->reasonField(),
            ])
            ->action(function (array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->addItem($this->getRecord(), (int) $data['variant_id'], (int) $data['quantity'], auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Mahsulot qo'shildi",
                );
            });
    }

    public function qtyAction(): Action
    {
        return Action::make('qty')
            ->label(__("Sonini o'zgartirish"))
            ->icon('heroicon-o-pencil')
            ->modalHeading(__("Mahsulot sonini o'zgartirish"))
            ->modalDescription(__("O'chirish uchun alohida «O'chirish» tugmasidan foydalaning."))
            ->visible(fn (): bool => $this->canEditOrder())
            ->fillForm(fn (array $arguments): array => [
                'quantity' => (int) $this->getRecord()->items()->whereKey((int) ($arguments['item'] ?? 0))->value('quantity'),
            ])
            ->schema([
                TextInput::make('quantity')->label(__('Yangi soni'))->numeric()->integer()->minValue(1)->required(),
                $this->reasonField(),
            ])
            ->action(function (array $arguments, array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->setQuantity($this->getRecord(), (int) ($arguments['item'] ?? 0), (int) $data['quantity'], auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Soni o'zgardi",
                );
            });
    }

    public function removeItemAction(): Action
    {
        return Action::make('removeItem')
            ->label(__("O'chirish"))
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__("Mahsulotni buyurtmadan o'chirasizmi?"))
            ->modalDescription(__("Mahsulot omborga qaytadi va jami summa qayta hisoblanadi. Oxirgi mahsulotni o'chirib bo'lmaydi: buyurtmani bekor qiling."))
            ->visible(fn (): bool => $this->canEditOrder())
            ->schema([$this->reasonField()])
            ->action(function (array $arguments, array $data): void {
                $this->guardEdit();

                $this->runEdit(
                    fn () => app(OrderEditor::class)->removeItem($this->getRecord(), (int) ($arguments['item'] ?? 0), auth()->user(), OrderEditor::STAFF, (string) $data['reason']),
                    "Mahsulot o'chirildi",
                );
            });
    }

    protected function reasonField(): TextInput
    {
        return TextInput::make('reason')->label(__('Sabab (majburiy)'))->required()->maxLength(200);
    }

    protected function guardEdit(): void
    {
        abort_unless($this->canEditOrder(), 403);
    }

    /** @return array<string, string> */
    protected function methodOptions(string $configKey): array
    {
        return collect((array) config($configKey))->map(fn ($method, $key): string => (string) ($method['name'] ?? $key))->all();
    }

    /** @return array<int, string> */
    protected function variantOptions(string $search): array
    {
        $term = trim($search);
        $like = '%'.addcslashes($term, '%_\\').'%';

        return ProductVariant::query()
            ->with('product:id,name')
            ->where('is_active', true)
            ->where('stock', '>', 0)
            ->whereHas('product', fn ($product) => $product->active())
            ->when($term !== '', function ($query) use ($like, $term): void {
                $query->where(function ($inner) use ($like, $term): void {
                    $inner->where('name', 'like', $like)
                        ->orWhereHas('product', fn ($product) => $product->where('name', 'like', $like));

                    if (ctype_digit($term)) {
                        $inner->orWhere('id', (int) $term)->orWhere('product_id', (int) $term);
                    }
                });
            })
            ->orderBy('product_id')
            ->limit(30)
            ->get()
            ->mapWithKeys(fn (ProductVariant $variant): array => [$variant->id => $this->variantText($variant)])
            ->all();
    }

    protected function variantLabel(int $id): ?string
    {
        $variant = ProductVariant::query()->with('product:id,name')->find($id);

        return $variant ? $this->variantText($variant) : null;
    }

    private function variantText(ProductVariant $variant): string
    {
        return 'P'.$variant->product_id.'·V'.$variant->id.' · '.($variant->product?->name ?? '?').' / '.$variant->name
            .' (qoldiq '.rtrim(rtrim((string) $variant->stock, '0'), '.').')';
    }

    /** Servis xatosi bildirishnoma bo'lib chiqadi, muvaffaqiyatda yozuv yangilanadi. */
    protected function runEdit(callable $callback, string $success): void
    {
        try {
            $callback();
        } catch (ValidationException $e) {
            Notification::make()->title(__((string) collect($e->errors())->flatten()->first()))->danger()->send();

            return;
        } catch (AuthorizationException $e) {
            Notification::make()->title(__($e->getMessage()))->danger()->send();

            return;
        }

        $this->refreshRecord();
        Notification::make()->title(__($success))->success()->send();
    }

    public function refreshRecord(): void
    {
        /** @var Order $order */
        $order = $this->getRecord();
        $order->refresh();

        unset($this->lines, $this->history);
    }
}
