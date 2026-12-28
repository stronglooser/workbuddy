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
        $user = $request->user();
        $feedUrl = route('feed', ['token' => $user->calendar_token]);
        $familyUrl = $user->family_token ? route('feed', ['token' => $user->family_token]) : null;

        return view('settings.index', [
            'user' => $user,
            'feedUrl' => $feedUrl,
            'webcalUrl' => preg_replace('#^https?://#', 'webcal://', $feedUrl),
            'familyUrl' => $familyUrl,
            'familyPageUrl' => $user->family_token ? route('family', ['token' => $user->family_token]) : null,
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

    /** Erstellt den Link für Familie und Freunde oder ersetzt ihn durch einen neuen. */
    public function regenerateFamilyFeed(Request $request): RedirectResponse
    {
        $user = $request->user();
        $existed = $user->family_token !== null;
        $user->forceFill(['family_token' => User::newCalendarToken()])->save();

        return redirect()->to(route('settings.index').'#familie')->with('status', $existed
            ? 'Neuer Link für Familie und Freunde erstellt. Der alte Link ist ab sofort ungültig.'
            : 'Link für Familie und Freunde erstellt.');
    }

    public function updateFamilyFeed(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['family_planned_only' => $request->boolean('planned_only')])->save();

        return redirect()->to(route('settings.index').'#familie')->with('status', 'Link für Familie und Freunde gespeichert.');
    }

    public function removeFamilyFeed(Request $request): RedirectResponse
    {
        $request->user()->forceFill(['family_token' => null])->save();

        return redirect()->to(route('settings.index').'#familie')->with('status', 'Link für Familie und Freunde gelöscht. Er ist ab sofort ungültig.');
    }
}
