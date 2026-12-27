<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RotationRuleController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        return view('settings.rotation', [
            'rules' => $user->rotationRules()->orderByDesc('valid_from')->orderByDesc('id')->get(),
            'types' => $user->shiftTypes()->get()->keyBy('id'),
            'editingId' => $request->filled('bearbeiten') ? $request->integer('bearbeiten') : null,
        ]);
    }

    public function destroy(Request $request, int $rule): RedirectResponse
    {
        $request->user()->rotationRules()->findOrFail($rule)->delete();

        return redirect()->route('rotation.index')->with('status', 'Regel gelöscht.');
    }
}
