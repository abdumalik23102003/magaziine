<nav class="tabbar" aria-label="{{ __('courier.app.title') }}">
    <a href="{{ route('courier.home') }}" class="{{ request()->is('courier') ? 'on' : '' }}"><i class="bi bi-house" aria-hidden="true"></i>{{ __('courier_home.nav') }}</a>
    <a href="{{ url('/courier/open') }}" class="{{ request()->is('courier/open') ? 'on' : '' }}"><i class="bi bi-inbox" aria-hidden="true"></i>{{ __('courier.nav.open') }}</a>
    <a href="{{ url('/courier/mine') }}" class="{{ request()->is('courier/mine', 'courier/orders/*') ? 'on' : '' }}"><i class="bi bi-bicycle" aria-hidden="true"></i>{{ __('courier.nav.mine') }}</a>
    <a href="{{ url('/courier/done') }}" class="{{ request()->is('courier/done') ? 'on' : '' }}"><i class="bi bi-check2-circle" aria-hidden="true"></i>{{ __('courier.nav.done') }}</a>
    <a href="{{ route('courier.account') }}" class="{{ request()->is('courier/account') ? 'on' : '' }}"><i class="bi bi-wallet2" aria-hidden="true"></i>{{ __('courier_account.title') }}</a>
</nav>
