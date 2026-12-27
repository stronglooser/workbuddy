@extends('layouts.base')

@section('body')
    <div class="mx-auto flex min-h-dvh w-full max-w-[30rem] flex-col px-4 pt-[max(1.25rem,env(safe-area-inset-top))] pb-32">
        @if (session('status'))
            <p role="status" class="mb-4 rounded-2xl border border-line bg-card px-4 py-3 text-sm font-semibold">{{ session('status') }}</p>
        @endif

        @yield('content')
    </div>

    @include('partials.nav')
@endsection
