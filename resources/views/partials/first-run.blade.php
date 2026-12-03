@php
    $guideRole = $role ?? 'courier';
    $guideKey = 'fm_guide_'.$guideRole.'_'.(auth()->id() ?? 0);
    $guideSteps = [1, 2, 3];
@endphp

<div id="fm-guide" hidden data-key="{{ $guideKey }}" role="dialog" aria-modal="true" aria-label="{{ __('ux_guide.'.$guideRole.'.title') }}"
     style="position:fixed;inset:0;z-index:99998;background:rgba(0,0,0,.6);display:none;align-items:center;justify-content:center;padding:16px">
    <div style="background:#fff;color:#111;border-radius:16px;max-width:420px;width:100%;padding:20px;box-shadow:0 10px 40px rgba(0,0,0,.4);font-family:system-ui,sans-serif">
        <div style="font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#666">{{ __('ux_guide.'.$guideRole.'.title') }}</div>

        @foreach ($guideSteps as $n)
            <div data-guide-step="{{ $n }}" @if ($n > 1) hidden @endif>
                <h3 style="margin:10px 0 6px;font-size:20px">{{ $n }}. {{ __('ux_guide.'.$guideRole.'.'.$n.'.title') }}</h3>
                <p style="margin:0 0 16px;font-size:15px;line-height:1.45">{{ __('ux_guide.'.$guideRole.'.'.$n.'.text') }}</p>
            </div>
        @endforeach

        <div style="display:flex;gap:10px;align-items:center;justify-content:space-between">
            <button type="button" data-guide-skip style="background:none;border:0;color:#666;font-size:14px;padding:12px 4px;min-height:48px">{{ __('ux_guide.skip') }}</button>
            <button type="button" data-guide-next style="background:#2f9e6e;color:#fff;border:0;border-radius:12px;font-size:16px;font-weight:700;padding:12px 22px;min-height:48px"
                    data-next="{{ __('ux_guide.next') }}" data-done="{{ __('ux_guide.done') }}">{{ __('ux_guide.next') }}</button>
        </div>
    </div>
</div>

<button type="button" id="fm-guide-open" style="position:fixed;right:12px;bottom:12px;z-index:9999;background:#3b5bdb;color:#fff;border:0;border-radius:999px;padding:10px 14px;font:600 13px system-ui,sans-serif;min-height:44px;opacity:.9">? {{ __('ux_guide.reopen') }}</button>

<script>
(function () {
    var box = document.getElementById('fm-guide');
    var openBtn = document.getElementById('fm-guide-open');
    if (!box) { return; }
    var key = box.getAttribute('data-key');
    var steps = box.querySelectorAll('[data-guide-step]');
    var next = box.querySelector('[data-guide-next]');
    var current = 0;

    function seen() { try { return window.localStorage.getItem(key) === '1'; } catch (e) { return false; } }
    function remember() { try { window.localStorage.setItem(key, '1'); } catch (e) {} }

    function show(i) {
        current = i;
        steps.forEach(function (el, idx) { el.hidden = idx !== i; });
        next.textContent = i === steps.length - 1 ? next.getAttribute('data-done') : next.getAttribute('data-next');
    }
    function open() { show(0); box.hidden = false; box.style.display = 'flex'; }
    function close() { box.hidden = true; box.style.display = 'none'; remember(); }

    next.addEventListener('click', function () { if (current >= steps.length - 1) { close(); } else { show(current + 1); } });
    box.querySelector('[data-guide-skip]').addEventListener('click', close);
    openBtn.addEventListener('click', open);

    if (!seen()) { open(); }
})();
</script>
