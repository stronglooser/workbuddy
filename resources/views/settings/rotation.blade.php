@extends('layouts.app')

@section('title', 'Rotationsregel')

@section('content')
    @include('partials.page-header', ['title' => 'Rotationsregel', 'back' => route('settings.index'), 'lead' => 'Der Rhythmus füllt den Kalender. Einzelne Tage änderst du im Kalender.'])

    <main class="flex flex-col gap-4">
        <section class="list">
            @forelse ($rules as $rule)
                <div class="row flex-wrap">
                    <span class="flex min-w-0 flex-col gap-px">
                        <span class="text-[15px] font-bold">{{ $rule->name }}</span>
                        <span class="text-sm text-muted">
                            ab {{ $rule->valid_from->isoFormat('D.M.YYYY') }}@if ($rule->valid_until) bis {{ $rule->valid_until->isoFormat('D.M.YYYY') }}@endif
                            · {{ collect($rule->pattern)->map(fn ($id) => $id === null ? 'frei' : ($types->get($id)?->short ?? '?'))->implode(' · ') }}
                            · {{ $rule->confirm_required ? 'Dienste werden bestätigt' : 'jeder Rhythmustag ist Dienst' }}
                        </span>
                    </span>
                    <span class="ml-auto flex gap-2">
                        <a class="btn-quiet" href="{{ route('rotation.index', ['bearbeiten' => $rule->id]) }}#formular">Ändern</a>
                        <form method="POST" action="{{ route('rotation.destroy', $rule->id) }}" onsubmit="return confirm('Regel löschen? Die daraus berechneten Dienste verschwinden aus dem Kalender.')">
                            @csrf @method('DELETE')
                            <button class="btn-danger" type="submit">Löschen</button>
                        </form>
                    </span>
                </div>
            @empty
                <p class="py-4 text-[15px] text-muted">Noch keine Regel. Ohne Regel trägst du jeden Dienst von Hand ein.</p>
            @endforelse
        </section>

        <div id="formular">
            <livewire:rotation-form :rule-id="$editingId" :key="'rule-'.($editingId ?? 'new')" />
        </div>

        <p class="mx-1 text-sm text-muted">Wechselst du die Wachabteilung, lege eine neue Regel mit dem neuen Startdatum an. Die alte gilt dann bis zum Tag davor weiter, und die Vergangenheit bleibt, wie sie war.</p>
    </main>
@endsection
