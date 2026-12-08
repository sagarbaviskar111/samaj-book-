{{-- Home "what needs you now": waiting requests, biodata status, new profiles nearby, next event. --}}
@php
    $qa = auth()->user();
    $waiting = \App\Models\Interest::where('to_user_id', $qa->id)->where('status', 'sent')
        ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()));
    $waitingCount = (clone $waiting)->count();
    $expiresFirst = (clone $waiting)->whereNotNull('expires_at')->orderBy('expires_at')->value('expires_at');
    $mine = $qa->biodatas()->latest('id')->first();
    $newNearby = 0;
    if ($mine && $qa->district && ! \App\Support\AccessLevel::isLite($qa)) {
        $newNearby = \App\Models\Biodata::approved()->where('user_id', '!=', $qa->id)->where('district', $qa->district)
            ->where('gender', $mine->gender === 'male' ? 'female' : 'male')->where('created_at', '>=', now()->subDays(7))->count();
    }
    $nextEvent = \App\Models\Event::published()->forAudience($qa)->upcoming()->orderBy('starts_at')->first();
    $statusText = [
        'draft' => __('ड्राफ़्ट है, पूरा करके भेजिए'),
        'pending' => __('एडमिन की जाँच बाकी है'),
        'approved' => __('मंज़ूर है, सब देख सकते हैं'),
        'rejected' => __('नामंज़ूर हुआ, सुधार कर दोबारा भेजिए'),
        'paused' => __('रुका हुआ है'),
        'married' => __('रिश्ता हो गया'),
    ];

    $rows = [];
    if ($waitingCount) {
        $rows[] = [route('interests.index', ['tab' => 'received']), __(':n अनुरोध आपके जवाब का इंतज़ार कर रहे हैं', ['n' => $waitingCount]),
            $expiresFirst ? __('पहला :date को बंद होगा', ['date' => \Illuminate\Support\Carbon::parse($expiresFirst)->translatedFormat('d M')]) : '', __('जवाब दें')];
    }
    if ($mine) {
        $rows[] = [route('biodata.mine'), __('मेरा बायोडाटा'), $statusText[$mine->status] ?? $mine->status, __('देखें')];
    }
    if ($newNearby) {
        $rows[] = [route('biodata.index', ['district' => $qa->district, 'new_days' => 7, 'nd' => 1]), __('आपके ज़िले में :n नए रिश्ते', ['n' => $newNearby]), __('पिछले 7 दिन में'), __('देखें')];
    }
    if ($nextEvent) {
        $rows[] = [route('events.show', $nextEvent), $nextEvent->title, $nextEvent->startsHuman(), __('देखें')];
    }
@endphp
@if(! $mine)
    <a href="{{ route('biodata.create') }}" class="relative flex items-center gap-4 overflow-hidden rounded-3xl bg-gradient-to-r from-gold-400 to-gold-300 p-4 text-ink-950 shadow-lg ring-2 ring-gold-500/40 transition active:scale-[.98]">
        <span class="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-white/80 text-kumkum-700"><svg class="h-8 w-8" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg></span>
        <span class="min-w-0 flex-1">
            <span class="block font-display text-xl font-bold leading-snug">{{ __('अपना बायोडाटा बनाएँ') }}</span>
            <span class="block text-base font-medium leading-snug">{{ __('अपने या परिवार के किसी सदस्य के लिए रिश्ता खोजना शुरू करें।') }}</span>
        </span>
        <span class="shrink-0 rounded-full bg-kumkum-700 px-4 py-2 text-base font-bold text-white">{{ __('शुरू करें') }}</span>
    </a>
@endif
@if($rows)
    <section class="card divide-y divide-ink-100" aria-label="{{ __('आपके लिए अभी') }}">
        <h2 class="px-4 py-3 font-display text-lg font-bold text-ink-900">{{ __('आपके लिए अभी') }}</h2>
        @foreach($rows as [$url, $title, $detail, $action])
            <a href="{{ $url }}" class="flex min-h-16 items-center gap-3 px-4 py-3 transition hover:bg-ink-50">
                <span class="min-w-0 flex-1">
                    <span class="block text-base font-bold leading-snug text-ink-900">{{ $title }}</span>
                    @if($detail)<span class="block text-sm text-ink-700">{{ $detail }}</span>@endif
                </span>
                <span class="shrink-0 rounded-full bg-kumkum-700 px-3.5 py-1.5 text-sm font-bold text-white">{{ $action }}</span>
            </a>
        @endforeach
    </section>
@endif
