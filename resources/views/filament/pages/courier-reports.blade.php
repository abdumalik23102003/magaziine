<x-filament-panels::page>
    @include('filament.partials.pos-styles')

    @php($money = fn ($value) => \App\Support\CourierText::money($value))
    @php($report = $this->report)

    <div class="pos">
        <section class="pos-panel">
            <div class="pos-panel-head">
                <div>
                    <h2 class="pos-h2">{{ $this->label }}</h2>
                    <p class="pos-muted">{{ __('Pul yozuvlari yozilgan vaqti bo\'yicha, buyurtmalar topshirilgan vaqti bo\'yicha. Qarz: hozirgi holat.') }}</p>
                </div>
                <div class="pos-tools" style="display: flex; flex-wrap: wrap; gap: .5rem; align-items: center">
                    @if ($period === 'range')
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="from">
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="to">
                    @else
                        <input type="date" class="pos-search" style="min-width: 0" wire:model.live="date">
                    @endif
                </div>
            </div>

            <div class="pos-tabs">
                <button type="button" wire:click="setPeriod('day')" class="pos-tab {{ $period === 'day' ? 'on' : '' }}"><i></i> {{ __('Kunlik') }}</button>
                <button type="button" wire:click="setPeriod('week')" class="pos-tab {{ $period === 'week' ? 'on' : '' }}"><i></i> {{ __('Haftalik') }}</button>
                <button type="button" wire:click="setPeriod('range')" class="pos-tab {{ $period === 'range' ? 'on' : '' }}"><i></i> {{ __('Oraliq') }}</button>
            </div>

            <div style="overflow-x: auto">
                <table style="width: 100%; border-collapse: collapse; font-size: .875rem">
                    <thead>
                        <tr class="pos-muted" style="text-align: right">
                            <th style="text-align: left; padding: .5rem">{{ __('Kuryer') }}</th>
                            <th style="padding: .5rem">{{ __('Buyurtma') }}</th>
                            <th style="padding: .5rem">{{ __('Yig\'ilgan') }}</th>
                            <th style="padding: .5rem">{{ __('Topshirgan') }}</th>
                            <th style="padding: .5rem">{{ __('Yetkazish haqi') }}</th>
                            <th style="padding: .5rem">{{ __('Bonus') }}</th>
                            <th style="padding: .5rem">{{ __('Jarima') }}</th>
                            <th style="padding: .5rem">{{ __('To\'langan') }}</th>
                            <th style="padding: .5rem">{{ __('Qarz') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($report['rows'] as $row)
                            <tr style="text-align: right; border-top: 1px solid var(--pos-line)" wire:key="rep-{{ $loop->index }}">
                                <td style="text-align: left; padding: .5rem"><b>{{ $row['name'] }}</b><br>@if ($row['phone'])<a href="{{ \App\Support\MapLink::tel($row['phone']) }}" class="pos-muted">{{ $row['phone'] }}</a>@endif</td>
                                <td style="padding: .5rem">{{ $row['orders'] }}</td>
                                <td style="padding: .5rem">{{ $money($row['collected']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['handed']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['earning']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['bonus']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['penalty']) }}</td>
                                <td style="padding: .5rem">{{ $money($row['payout']) }}</td>
                                <td style="padding: .5rem" class="{{ (float) $row['debt'] > 0 ? 'pos-red' : '' }}"><b>{{ $money($row['debt']) }}</b></td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="pos-empty">{{ __('Bu davrda yozuv yo\'q.') }}</td></tr>
                        @endforelse
                    </tbody>
                    @if ($report['rows'] !== [])
                        <tfoot>
                            <tr style="text-align: right; border-top: 2px solid var(--pos-line); font-weight: 800">
                                <td style="text-align: left; padding: .5rem">{{ __('JAMI') }}</td>
                                <td style="padding: .5rem">{{ $report['totals']['orders'] }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['collected']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['handed']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['earning']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['bonus']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['penalty']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['payout']) }}</td>
                                <td style="padding: .5rem">{{ $money($report['totals']['debt']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </section>
    </div>
</x-filament-panels::page>
