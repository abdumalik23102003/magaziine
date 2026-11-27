@auth
    @php($bannerUser = auth()->user())
    @if ($bannerUser->email && ! $bannerUser->email_verified_at && ! request()->routeIs('profile', 'profile.email.*'))
        <div class="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-red-400/30 bg-red-500/10 px-4 py-3 text-sm font-mono text-red-300" role="alert">
            <span>Your email {{ $bannerUser->email }} is not verified yet.</span>
            <a href="{{ route('profile') }}" class="font-bold underline">Verify it</a>
        </div>
    @endif
@endauth
