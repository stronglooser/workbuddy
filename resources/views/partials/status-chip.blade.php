@props(['status', 'label'])
@php
    $dot = ['geplant' => 'border-2 border-fg', 'eingereicht' => 'bg-warn', 'genehmigt' => 'bg-ok', 'abgelehnt' => 'bg-danger'][$status] ?? 'bg-muted';
@endphp
<span class="chip gap-2 bg-soft"><span class="size-2.5 flex-none rounded-full {{ $dot }}" aria-hidden="true"></span>{{ $label }}</span>
