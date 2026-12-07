<?php

namespace App\Filament\Pages;

use App\Enums\OrderStatus;
use App\Filament\Concerns\TranslatesPageLabels;
use App\Jobs\ResetDemoData;
use App\Models\Courier;
use App\Models\Order;
use App\Services\Couriers\CourierOrderService;
use App\Services\Couriers\CourierShiftService;
use App\Services\Couriers\OrderAssignmentService;
use App\Services\Orders\CashierService;
use App\Services\Orders\OrderStateMachine;
use App\Support\Demo\DemoGuard;
use App\Support\Qa;
use App\Support\Staff;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * QA buyurtma konsoli: har tugma haqiqiy servisni chaqiradi (OrderStateMachine, CourierOrderService,
 * OrderAssignmentService, CashierService, CourierShiftService), shuning uchun jurnal, ledger va xabarlar ham ishlaydi.
 */
class QaOrderConsole extends Page
{
    use TranslatesPageLabels;

    /** Xodim to'g'ridan-to'g'ri o'tkaza oladigan holatlar (qolganlari kuryer/kassa tugmalari orqali). */
    private const STAFF_TARGETS = ['confirmed', 'preparing', 'ready', 'cancelled'];

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-play-circle';

    protected static ?string $navigationLabel = 'QA buyurtma konsoli';

    protected static ?string $title = 'QA buyurtma konsoli';

    protected static ?int $navigationSort = 91;

    protected static ?string $slug = 'qa-orders';

    protected string $view = 'filament.pages.qa-order-console';

    public string $search = '';

    public ?int $orderId = null;

    public ?int $courierId = null;

    public string $failReason = 'no_answer';

    public string $forceTo = '';

    public static function canAccess(): bool
    {
        return Qa::enabled() && Staff::isAdmin(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    /** @return Collection<int, Order> */
    #[Computed]
    public function orders(): Collection
    {
        $query = Order::query()->with('courier.user:id,name')->latest('id');

        $term = trim($this->search);
        if ($term !== '') {
            $digits = preg_replace('/\D+/', '', $term) ?? '';
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(function ($inner) use ($digits, $like): void {
                $inner->where('customer_name', 'like', $like);
                if ($digits !== '') {
                    $inner->orWhere('id', (int) $digits);
                }
            });
        }

        return $query->limit(30)->get();
    }

    #[Computed]
    public function order(): ?Order
    {
        return $this->orderId === null
            ? null
            : Order::query()->with(['courier.user:id,name', 'user:id,name'])->find($this->orderId);
    }

    /** @return Collection<int, Courier> */
    #[Computed]
    public function couriers(): Collection
    {
        return Courier::query()->with('user:id,name')->get()
            ->sortBy(fn (Courier $courier): string => (string) $courier->user?->name)
            ->values();
    }

    /** Xodim tugma sifatida o'tkaza oladigan keyingi holatlar (faqat OrderStateMachine ruxsat bergani). @return list<OrderStatus> */
    #[Computed]
    public function staffTargets(): array
    {
        $order = $this->order;
        if ($order === null) {
            return [];
        }

        $machine = app(OrderStateMachine::class);

        return array_values(array_filter(
            $machine->allowed($order->status),
            fn (OrderStatus $to): bool => in_array($to->value, self::STAFF_TARGETS, true) && $machine->can($order->status, $to),
        ));
    }

    /** "O'tkazib yuborish" uchun: ketma-ketlikdan tashqari, lekin mashina force bilan ruxsat bergan holatlar. @return list<OrderStatus> */
    #[Computed]
    public function forceTargets(): array
    {
        $order = $this->order;
        if ($order === null) {
            return [];
        }

        $machine = app(OrderStateMachine::class);

        return array_values(array_filter(
            OrderStatus::cases(),
            fn (OrderStatus $to): bool => $machine->can($order->status, $to, true),
        ));
    }

    /** @return list<string> */
    public function failReasons(): array
    {
        return array_values((array) config('courier.failed_reasons', []));
    }

    public function selectOrder(int $id): void
    {
        $this->guard();

        $order = Order::query()->find($id);
        $this->orderId = $order?->id;
        $this->forceTo = '';

        if ($order !== null && $order->courier_id !== null) {
            $this->courierId = (int) $order->courier_id;
        }

        unset($this->order, $this->staffTargets, $this->forceTargets);
    }

    /** Xodim nomidan holat: confirmed / preparing / ready / cancelled. */
    public function moveTo(string $to): void
    {
        $target = OrderStatus::tryFrom($to);

        $this->run(function () use ($target): void {
            if ($target === null || ! in_array($target->value, self::STAFF_TARGETS, true)) {
                throw new \DomainException("Bu holatga to'g'ridan-to'g'ri o'tib bo'lmaydi.");
            }

            app(OrderStateMachine::class)->transition($this->currentOrder(), $target, auth()->user(), 'staff', 'QA konsol');
        }, 'Holat o\'zgardi');
    }

    /** Ketma-ketlikni o'tkazib yuborish (faqat xodim; yakuniy holatdan chiqib bo'lmaydi). */
    public function forceMove(): void
    {
        $target = OrderStatus::tryFrom($this->forceTo);

        $this->run(function () use ($target): void {
            if ($target === null) {
                throw new \DomainException('Holatni tanlang.');
            }

            app(OrderStateMachine::class)->transition(
                $this->currentOrder(), $target, auth()->user(), 'staff', "QA konsol (o'tkazib yuborildi)", true,
            );
        }, "Holat majburan o'zgartirildi");
    }

    public function startShift(): void
    {
        $this->run(function (): void {
            app(CourierShiftService::class)->start($this->pickCourier());
        }, "Kuryer smenaga qo'yildi");
    }

    public function endShift(): void
    {
        $this->run(function (): void {
            app(CourierShiftService::class)->end($this->pickCourier());
        }, 'Kuryer smenasi tugatildi');
    }

    /** Tanlangan kuryer buyurtmani o'zi oladi (Ready bo'lishi kerak). */
    public function takeOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->take($this->pickCourier(), $order->id);
        }, 'Kuryer buyurtmani oldi');
    }

    /** Kuryer qadami: Assigned -> OnTheWay -> Arrived. */
    public function advanceOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->advance($this->orderCourier($order), $order->id);
        }, 'Kuryer qadami bajarildi');
    }

    /** "Pul olindi": Arrived -> Delivered (yetkazish kodi bo'lsa avtomatik kiritiladi). */
    public function collectCash(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            $code = $order->getAttribute('delivery_code');

            app(CourierOrderService::class)->collect(
                $this->orderCourier($order), $order->id, null, $code === null ? null : (string) $code,
            );
        }, 'Pul olindi, buyurtma topshirildi');
    }

    public function failOrder(): void
    {
        $this->run(function (): void {
            $order = $this->currentOrder();
            app(CourierOrderService::class)->fail($this->orderCourier($order), $order->id, $this->failReason, __('QA konsol'));
        }, '"Yetkazilmadi" deb belgilandi');
    }

    /** Xodim kuryerni biriktiradi. */
    public function assignCourier(): void
    {
        $this->run(function (): void {
            app(OrderAssignmentService::class)->assign($this->currentOrder(), $this->pickCourier(), auth()->user(), 'QA konsol');
        }, 'Kuryer biriktirildi');
    }

    public function unassignCourier(): void
    {
        $this->run(function (): void {
            app(OrderAssignmentService::class)->unassign($this->currentOrder(), auth()->user(), 'QA konsol');
        }, 'Kuryer olib tashlandi');
    }

    /** Kassa: pulni tasdiqlash (Delivered -> Completed). */
    public function confirmPayment(): void
    {
        $this->run(function (): void {
            app(CashierService::class)->confirm($this->currentOrder(), auth()->user());
        }, 'Summa tasdiqlandi, buyurtma yakunlandi');
    }

    /** Demo ma'lumotni noldan qayta yaratish: faqat DemoGuard ruxsat bergan muhitda. @return list<Action> */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('resetDemo')
                ->label(__('Demo qayta yaratish'))
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => DemoGuard::isAllowed())
                ->requiresConfirmation()
                ->modalHeading(__("Demo ma'lumot noldan qayta yaratilsinmi?"))
                ->modalDescription(__("Barcha buyurtma, mahsulot, foydalanuvchi va yuklangan fayllar o'chib, demo to'plam qayta yaratiladi. Hisoblar: admin@demo.test (parol: password)."))
                ->action(function (): void {
                    $this->guard();
                    DemoGuard::assertAllowed();

                    ResetDemoData::dispatch();

                    $this->orderId = null;
                    unset($this->orders, $this->order, $this->couriers, $this->staffTargets, $this->forceTargets);

                    Notification::make()->success()->title(__("Demo qayta yaratildi (yoki navbatga qo'yildi)"))->send();
                }),
        ];
    }

    private function guard(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    private function currentOrder(): Order
    {
        if ($this->orderId === null) {
            throw new \DomainException('Avval buyurtmani tanlang.');
        }

        return Order::query()->with('courier')->findOrFail($this->orderId);
    }

    /** Tanlangan kuryer (yoki buyurtmadagi kuryer). */
    private function pickCourier(): Courier
    {
        $id = $this->courierId ?? $this->order?->courier_id;
        if ($id === null) {
            throw new \DomainException('Kuryerni tanlang.');
        }

        return Courier::query()->findOrFail((int) $id);
    }

    /** Buyurtmaga biriktirilgan kuryer. */
    private function orderCourier(Order $order): Courier
    {
        if ($order->courier === null) {
            throw new \DomainException("Buyurtmada kuryer yo'q.");
        }

        return $order->courier;
    }

    /** Amalni bajaradi: servis xatolari xabar bo'lib chiqadi, muvaffaqiyatda ro'yxatlar yangilanadi. */
    private function run(Closure $work, string $success): void
    {
        $this->guard();

        try {
            $work();
        } catch (ValidationException $e) {
            $this->fail((string) collect($e->errors())->flatten()->first());

            return;
        } catch (AuthorizationException|\DomainException $e) {
            $this->fail($e->getMessage());

            return;
        } catch (ModelNotFoundException) {
            $this->fail(__('Topilmadi yoki bu amal hozir mumkin emas.'));

            return;
        }

        unset($this->orders, $this->order, $this->couriers, $this->staffTargets, $this->forceTargets);

        Notification::make()->success()->title(__($success))->send();
    }

    private function fail(string $message): void
    {
        Notification::make()->danger()->title($message !== '' ? __($message) : __('Xatolik'))->send();
    }
}
