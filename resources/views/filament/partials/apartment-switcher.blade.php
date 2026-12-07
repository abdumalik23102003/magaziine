@php
    $user = auth()->user();
    $options = $user ? app(\App\Services\Apartments\ApartmentContext::class)->switchableFor($user) : [];
    $picked = app(\App\Services\Apartments\ApartmentContext::class)->pickedId();
@endphp

@if ($user && count($options) > 0 && ($user->isAdmin() || count($options) > 1))
    <form method="POST" action="{{ route('staff.apartment.select') }}" style="margin-inline-end:.75rem">
        @csrf
        <select name="apartment" onchange="this.form.submit()" class="fi-input" style="border-radius:.5rem;padding:.3rem .5rem;font-size:.85rem" aria-label="{{ __('Punkt') }}">
            @if ($user->isAdmin())
                <option value="all" @selected($picked === 0)>{{ __('Hamma punkt') }}</option>
            @endif
            @foreach ($options as $id => $name)
                <option value="{{ $id }}" @selected($picked === (int) $id)>{{ $name }}</option>
            @endforeach
        </select>
    </form>
@endif
