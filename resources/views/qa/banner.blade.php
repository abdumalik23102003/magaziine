@if (\App\Support\Qa::bannerVisible())
    <style>body{padding-top:42px}</style>
    <div style="position:fixed;top:0;left:0;right:0;z-index:99999;background:#d62828;color:#fff;font:600 13px/1.2 system-ui,sans-serif;padding:8px 10px;padding-top:calc(8px + env(safe-area-inset-top));display:flex;gap:10px;align-items:center;justify-content:center">
        <span>{{ __('qa.banner', ['name' => auth()->user()?->name, 'role' => __('qa.role.'.session('qa.as_role', 'customer'))]) }}</span>
        <form method="POST" action="{{ route('qa.stop') }}" style="margin:0">
            @csrf
            <button type="submit" style="background:#fff;color:#d62828;border:0;border-radius:6px;padding:4px 10px;font:700 12px system-ui,sans-serif">{{ __('qa.exit') }}</button>
        </form>
    </div>
@endif
