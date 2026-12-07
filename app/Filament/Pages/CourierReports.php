<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\TranslatesPageLabels;
use App\Services\Couriers\CourierReport;
use App\Support\LocalDay;
use App\Support\SimpleXlsx;
use App\Support\Staff;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Kuryer hisobotlari: kunlik, haftalik yoki oraliq; Excel (.xlsx) yuklab olish. Admin va moderator ko'radi. */
class CourierReports extends Page
{
    use TranslatesPageLabels;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Kuryer hisobotlari';

    protected static ?string $title = 'Kuryer hisobotlari';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'courier-reports';

    protected string $view = 'filament.pages.courier-reports';

    /** day | week | range */
    public string $period = 'day';

    public string $date = '';

    public string $from = '';

    public string $to = '';

    public static function canAccess(): bool
    {
        return Staff::isModerator(auth()->user()) && (bool) auth()->user()?->is_active;
    }

    public function mount(): void
    {
        $today = now()->timezone(LocalDay::timezone())->format('Y-m-d');
        $this->date = $today;
        $this->from = now()->timezone(LocalDay::timezone())->subDays(6)->format('Y-m-d');
        $this->to = $today;
    }

    public function setPeriod(string $period): void
    {
        $this->period = in_array($period, ['day', 'week', 'range'], true) ? $period : 'day';
    }

    /** Tanlangan davr chegaralari (ilova vaqtida) va sarlavha. @return array{0: Carbon, 1: Carbon, 2: string} */
    public function bounds(): array
    {
        $tz = LocalDay::timezone();
        $date = $this->validDate($this->date) ?? now()->timezone($tz)->format('Y-m-d');

        if ($this->period === 'week') {
            [$from, $to] = LocalDay::week(Carbon::parse($date, $tz));
        } elseif ($this->period === 'range') {
            $a = $this->validDate($this->from) ?? $date;
            $b = $this->validDate($this->to) ?? $date;
            if ($a > $b) {
                [$a, $b] = [$b, $a];
            }
            if (Carbon::parse($a)->diffInDays(Carbon::parse($b)) > 366) {
                $a = Carbon::parse($b)->subDays(366)->format('Y-m-d');
            }
            [$from, $to] = LocalDay::between($a, $b);
        } else {
            [$from, $to] = LocalDay::range(Carbon::parse($date, $tz));
        }

        $label = $from->copy()->timezone($tz)->format('d.m.Y').' – '.$to->copy()->timezone($tz)->format('d.m.Y');

        return [$from, $to, $label];
    }

    /** @return array{rows: list<array<string, mixed>>, totals: array<string, string|int>} */
    #[Computed]
    public function report(): array
    {
        [$from, $to] = $this->bounds();

        return app(CourierReport::class)->build($from, $to);
    }

    #[Computed]
    public function label(): string
    {
        return $this->bounds()[2];
    }

    public function download(): StreamedResponse
    {
        abort_unless(static::canAccess(), 403);

        $service = app(CourierReport::class);
        [$from, $to, $label] = $this->bounds();
        $bytes = SimpleXlsx::make(__('Kuryerlar'), array_map(fn (string $column): string => __($column), CourierReport::COLUMNS), $service->sheetRows($service->build($from, $to)));
        $name = 'kuryer-hisobot-'.$from->copy()->timezone(LocalDay::timezone())->format('Ymd').'-'.$to->copy()->timezone(LocalDay::timezone())->format('Ymd').'.xlsx';

        return response()->streamDownload(function () use ($bytes): void {
            echo $bytes;
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')
                ->label(__('Excel (.xlsx) yuklab olish'))
                ->icon('heroicon-o-arrow-down-tray')
                ->action(fn () => $this->download()),
        ];
    }

    private function validDate(string $value): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1 && strtotime($value) !== false ? $value : null;
    }
}
