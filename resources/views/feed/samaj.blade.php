@extends('layouts.app')
@section('title', __('समाज'))
@section('content')
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="section-title !text-2xl sm:!text-3xl">{{ __('समाज') }}</h1>
        <a href="{{ route('posts.create') }}" class="btn-gold !min-h-12">+ {{ __('पोस्ट करें') }}</a>
    </div>

    <section>
        <div class="mb-2 flex items-center justify-between gap-2">
            <h2 class="font-display text-xl font-bold text-ink-900">{{ __('आने वाले कार्यक्रम') }}</h2>
            <a href="{{ route('events.index') }}" class="inline-flex min-h-11 items-center font-bold text-kumkum-700 underline">{{ __('सब देखें') }}</a>
        </div>
        <div class="space-y-2">
            @forelse($events as $event)
                <a href="{{ route('events.show', $event) }}" class="card card-pad block">
                    <span class="block text-lg font-bold text-ink-900">{{ $event->title }}</span>
                    <span class="block text-base text-ink-700">{{ $event->startsHuman() }}@if($event->place) &middot; {{ $event->place }}@endif</span>
                </a>
            @empty
                <p class="card card-pad text-base text-ink-700">{{ __('अभी कोई कार्यक्रम नहीं है।') }}</p>
            @endforelse
        </div>
    </section>

    <section>
        <h2 class="mb-2 font-display text-xl font-bold text-ink-900">{{ __('समाचार') }}</h2>
        <div class="space-y-2">
            @forelse($news as $item)
                <a href="{{ route('news.show', $item) }}" class="card card-pad flex items-center gap-3">
                    @if($item->image)<img src="{{ asset('storage/'.$item->image) }}" alt="" class="h-16 w-16 shrink-0 rounded-xl object-cover" loading="lazy">@endif
                    <span class="min-w-0 text-base font-bold text-ink-900">{{ $item->title }}</span>
                </a>
            @empty
                <p class="card card-pad text-base text-ink-700">{{ __('अभी कोई समाचार नहीं है।') }}</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
