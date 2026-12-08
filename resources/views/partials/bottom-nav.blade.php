@php
    $items = [
        ['route' => 'home', 'label' => 'होम', 'match' => ['home'], 'icon' => 'M2.25 12 11.2 3.05a1.13 1.13 0 0 1 1.6 0L21.75 12M4.5 9.75v10.5h5.25v-6h4.5v6H19.5V9.75'],
        ['route' => 'biodata.index', 'label' => 'रिश्ते', 'match' => ['biodata.index', 'biodata.show', 'shortlist.*'], 'icon' => 'M21 21l-5.2-5.2m0 0A7.5 7.5 0 1 0 5.2 5.2a7.5 7.5 0 0 0 10.6 10.6Z'],
        ['route' => 'interests.index', 'label' => 'अनुरोध', 'match' => ['interests.*'], 'icon' => 'M21 8.25c0-2.49-2.02-4.5-4.5-4.5-1.74 0-3.25.99-4 2.44-.75-1.45-2.26-2.44-4-2.44A4.5 4.5 0 0 0 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12Z', 'badge' => true],
        ['route' => 'samaj', 'label' => 'समाज', 'match' => ['samaj', 'events.*', 'news.*', 'posts.create'], 'icon' => 'M17 20v-1.5a3.5 3.5 0 0 0-3.5-3.5h-3A3.5 3.5 0 0 0 7 18.5V20M12 11a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm8 9v-1a3 3 0 0 0-2-2.8M4 20v-1a3 3 0 0 1 2-2.8'],
        ['route' => 'profile.show', 'label' => 'प्रोफ़ाइल', 'match' => ['profile.*'], 'icon' => 'M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.5 20.12a7.5 7.5 0 0 1 15 0A17.9 17.9 0 0 1 12 21.75c-2.68 0-5.22-.59-7.5-1.63Z'],
    ];
    $navWaiting = $reqWaiting ?? 0;
    $navPending = (bool) auth()->user()?->isPending();
    if ($navPending) {
        $items = array_values(array_filter($items, fn ($i) => in_array($i['route'], ['home', 'profile.show'], true)));
    }
@endphp
<nav class="mb-navbar safe-bottom fixed inset-x-0 bottom-0 z-40 lg:hidden" aria-label="{{ __('Main') }}">
    <ul class="mx-auto grid max-w-2xl {{ $navPending ? 'grid-cols-2' : 'grid-cols-5' }} items-end px-1 pt-1.5">
        @foreach($items as $i)
            @php($has = \Illuminate\Support\Facades\Route::has($i['route']))
            @php($active = $has && request()->routeIs(...$i['match']))
            <li class="min-w-0 text-center">
                <a href="{{ $has ? route($i['route']) : '#' }}" @if($active) aria-current="page" @endif
                   class="flex min-h-[3.75rem] flex-col items-center justify-end gap-0.5 px-0.5 pb-1 transition active:scale-95 {{ $active ? 'text-kumkum-800' : 'text-ink-800' }}">
                        <span class="mb-nav-ico relative grid h-8 w-14 place-items-center rounded-full transition-colors {{ $active ? 'bg-kumkum-700 text-white' : '' }}">
                            <svg class="relative h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="{{ $active ? 2.2 : 1.9 }}" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $i['icon'] }}"/></svg>
                            @if(!empty($i['badge']) && $navWaiting)
                                <span class="mb-badge absolute -right-0.5 -top-1.5 grid h-5 min-w-5 place-items-center rounded-full bg-rose-brand px-1 text-xs font-bold leading-none text-white ring-2 ring-cream">{{ $navWaiting > 99 ? '99+' : $navWaiting }}</span>
                            @endif
                        </span>
                        <span class="mb-nav-label {{ $active ? 'underline decoration-2 underline-offset-4' : '' }}">{{ __($i['label']) }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</nav>
