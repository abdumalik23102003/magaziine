{{-- Login sahifasidagi demo hisoblar. $fill = true bo'lsa, tugma formadagi email va parolni to'ldiradi. --}}
@if (\App\Support\Demo\PublicDemo::enabled())
<div class="mt-6 rounded-2xl border border-amber-400/30 bg-amber-400/5 p-4" data-demo-accounts>
    <p class="text-sm font-bold text-amber-200">{{ __('demo.accounts.title') }}</p>
    <p class="mt-1 text-xs text-text-muted">{{ ($fill ?? false) ? __('demo.accounts.hint', ['password' => \App\Support\Demo\PublicDemo::password()]) : __('demo.accounts.panel_hint', ['password' => \App\Support\Demo\PublicDemo::password()]) }}</p>
    <ul class="mt-3 grid gap-2">
        @foreach (\App\Support\Demo\PublicDemo::loginAccounts() as $account)
            <li>
                @if ($fill ?? false)
                    <button type="button" data-demo-email="{{ $account['email'] }}" class="flex w-full items-center justify-between gap-3 rounded-xl border border-border-glass px-3 py-2 text-left text-sm hover:border-amber-400/50 hover:bg-white/5">
                        <span class="font-medium text-text-crisp">{{ __('demo.roles.'.$account['role']) }}</span>
                        <span class="font-mono text-xs text-text-muted">{{ $account['email'] }}</span>
                    </button>
                @else
                    <span class="flex items-center justify-between gap-3 text-sm">
                        <span>{{ __('demo.roles.'.$account['role']) }}</span>
                        <span class="font-mono text-xs opacity-75">{{ $account['email'] }}</span>
                    </span>
                @endif
            </li>
        @endforeach
    </ul>
</div>
@if ($fill ?? false)
<script>
document.querySelectorAll('[data-demo-email]').forEach(function (button) {
    button.addEventListener('click', function () {
        var form = document.querySelector('form input[name="email"]').form;
        form.querySelector('input[name="email"]').value = button.dataset.demoEmail;
        form.querySelector('input[name="password"]').value = @json(\App\Support\Demo\PublicDemo::password());
        form.querySelector('input[name="email"]').focus();
    });
});
</script>
@endif
@endif
