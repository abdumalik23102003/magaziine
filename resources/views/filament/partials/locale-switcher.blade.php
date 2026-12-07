{{-- Panel (admin, moderator, partner) uchun til tanlagichi: tanlov foydalanuvchi profiliga saqlanadi. --}}
<form method="POST" action="{{ route('locale.update') }}" style="margin-inline-end:.75rem">
    @csrf
    <select name="locale" onchange="this.form.submit()" class="fi-input" style="border-radius:.5rem;padding:.3rem .5rem;font-size:.85rem" aria-label="{{ __('Til / Язык / Language') }}">
        @foreach (['uz' => "O'zbekcha", 'ru' => 'Русский', 'en' => 'English'] as $code => $label)
            <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $label }}</option>
        @endforeach
    </select>
</form>
