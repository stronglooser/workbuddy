@props(['title', 'back' => null, 'lead' => null])
<header class="mb-[18px] flex flex-col gap-1">
    @if ($back)
        <a href="{{ $back }}" class="mb-2 inline-flex items-center gap-1 self-start text-sm font-semibold text-muted">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5 L8 12 L15 19"/></svg>
            Zurück
        </a>
    @endif
    <h1>{{ $title }}</h1>
    @if ($lead)
        <p class="text-[15px] text-muted">{{ $lead }}</p>
    @endif
</header>
