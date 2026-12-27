@extends('layouts.base')

@section('title', 'Anmelden')

@section('body')
    <main class="mx-auto flex min-h-dvh w-full max-w-[26rem] flex-col justify-center gap-8 px-5 py-10">
        <div class="flex items-center gap-4">
            @include('partials.logo', ['size' => 64, 'draw' => true])
            <div>
                <p class="text-4xl font-extrabold tracking-tight">workbuddy</p>
                <p class="text-muted">Dienste, Ruhezeiten und Überstunden im Blick.</p>
            </div>
        </div>

        <form method="POST" action="{{ route('login') }}" class="card flex flex-col gap-4">
            @csrf
            <h1 class="text-2xl">Anmelden</h1>

            <div>
                <label class="label" for="email">E-Mail-Adresse</label>
                <input class="field" id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required autofocus>
                @error('email') <p class="error">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="label" for="password">Passwort</label>
                <input class="field" id="password" name="password" type="password" autocomplete="current-password" required>
                @error('password') <p class="error">{{ $message }}</p> @enderror
            </div>

            <button class="btn mt-1" type="submit">Anmelden</button>
        </form>

        <div class="stripe rounded-lg" aria-hidden="true"></div>
    </main>
@endsection
