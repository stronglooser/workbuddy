@php
    $items = [
        ['route' => 'start', 'match' => 'start', 'label' => 'Start', 'icon' => '<path d="M4 11 L12 4 L20 11 V20 H4 Z"/>'],
        ['route' => 'shifts.index', 'match' => 'shifts.*', 'label' => 'Dienste', 'icon' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10 H20 M8 3 V7 M16 3 V7"/>'],
        ['route' => 'account.index', 'match' => ['account.*', 'commute.*', 'timesheets.*', 'review.*'], 'label' => 'Konto', 'icon' => '<path d="M5 20 V12 M12 20 V5 M19 20 V9"/>'],
        ['route' => 'absences.index', 'match' => ['absences.*', 'vacation.*', 'wishes.*'], 'label' => 'Abwesend', 'icon' => '<path d="M12 3 V5 M12 19 V21 M3 12 H5 M19 12 H21 M5.6 5.6 L7 7 M17 17 L18.4 18.4 M5.6 18.4 L7 17 M17 7 L18.4 5.6"/><circle cx="12" cy="12" r="4"/>'],
        ['route' => 'settings.index', 'match' => ['settings.*', 'shift-types.*', 'rotation.*', 'rules.*'], 'label' => 'Mehr', 'icon' => '<path d="M5 7 H19 M5 12 H19 M5 17 H19"/>'],
    ];
@endphp
<nav aria-label="Hauptnavigation" class="fixed inset-x-0 bottom-0 z-20 px-4 pb-[max(1rem,env(safe-area-inset-bottom))]">
    <div class="mx-auto grid max-w-[28rem] grid-cols-5 gap-1 rounded-[30px] border border-line bg-card p-1.5 shadow-lg shadow-black/5">
        @foreach ($items as $item)
            @php $active = request()->routeIs($item['match']); @endphp
            <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
               class="flex h-[52px] flex-col items-center justify-center gap-0.5 rounded-[26px] text-[11px] font-semibold {{ $active ? 'bg-nav text-on-nav' : 'text-muted' }}">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $item['icon'] !!}</svg>
                {{ $item['label'] }}
            </a>
        @endforeach
    </div>
</nav>
