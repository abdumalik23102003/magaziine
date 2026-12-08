@if (\App\Support\Demo\PublicDemo::enabled())
<div role="status" class="border-b border-amber-400/30 bg-amber-400/10 px-4 py-2 text-center text-xs font-medium text-amber-200">
    <i class="bi bi-info-circle-fill"></i> {{ __('demo.banner') }}
</div>
@endif
