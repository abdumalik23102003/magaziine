{{-- Katalog filtri: "Punkt: Avtomatik | nomi". $field va $label katalog sahifasidan keladi. --}}
@php
    $selection = app(\App\Services\Apartments\ApartmentSelection::class);
    $apartments = $selection->options();
    $chosen = $selection->chosen();
    $active = $selection->current(auth()->user());
@endphp
@if ($apartments->isNotEmpty())
    <div>
        <label for="punkt" class="{{ $label }}">{{ __('geo.label') }}</label>
        <select id="punkt" name="punkt" class="{{ $field }}" onchange="this.form.submit()">
            <option value="auto" @selected((string) $chosen === 'auto')>{{ __('geo.auto') }}</option>
            @foreach ($apartments as $point)
                <option value="{{ $point->id }}" @selected((string) $chosen === (string) $point->id)>{{ $point->name }}</option>
            @endforeach
        </select>
        @if ((string) $chosen === 'auto' && $active)
            <p class="mt-1 text-xs text-text-muted">{{ __('geo.current', ['name' => $active->name]) }}</p>
        @endif
    </div>
@endif
