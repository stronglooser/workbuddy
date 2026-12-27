<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function index(Request $request): View
    {
        $feedUrl = route('feed', ['token' => $request->user()->calendar_token]);

        return view('settings.index', [
            'user' => $request->user(),
            'feedUrl' => $feedUrl,
            'webcalUrl' => preg_replace('#^https?://#', 'webcal://', $feedUrl),
        ]);
    }

    public function updateDesign(Request $request): RedirectResponse
    {
        $request->user()->update($request->validate([
            'theme' => ['required', Rule::in(config('workbuddy.themes'))],
            'appearance' => ['required', Rule::in(config('workbuddy.appearances'))],
        ]));

        return back()->with('status', 'Design gespeichert.');
    }

    public function updateAccount(Request $request): RedirectResponse
    {
        $user = $request->user();

        $user->update($request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
        ], [], ['name' => 'Name', 'email' => 'E-Mail-Adresse']));

        return back()->with('status', 'Konto gespeichert.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ], [], ['current_password' => 'Aktuelles Passwort', 'password' => 'Neues Passwort']);

        $request->user()->update(['password' => $data['password']]);
        Auth::logoutOtherDevices($data['password']);

        return back()->with('status', 'Passwort geändert.');
    }

    public function regenerateFeed(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['calendar_token' => User::newCalendarToken()])->save();

        return back()->with('status', 'Neuer Abo-Link erstellt. Der alte Link ist ab sofort ungültig.');
    }
}
