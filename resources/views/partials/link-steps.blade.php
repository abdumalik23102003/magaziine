{{-- Hisobni bog'lash/birlashtirish qadamlari. $current: 1 = kod tasdiqlandi, 2 = tekshiring va tasdiqlang, 3 = tayyor. --}}
@php($steps = ['Verify the code', 'Review and confirm', 'Done'])
<ol aria-label="Steps" style="display:flex;gap:.5rem;list-style:none;padding:0;margin:0 0 1rem;font-size:.75rem;flex-wrap:wrap">
    @foreach ($steps as $i => $label)
        @php($n = $i + 1)
        <li style="display:flex;align-items:center;gap:.35rem;opacity:{{ $n <= $current ? 1 : .5 }};font-weight:{{ $n === $current ? 700 : 400 }}" @if ($n === $current) aria-current="step" @endif>
            <span style="display:inline-flex;width:1.25rem;height:1.25rem;border-radius:9999px;border:1px solid currentColor;align-items:center;justify-content:center">{{ $n < $current ? '✓' : $n }}</span>{{ $label }}
        </li>
    @endforeach
</ol>
