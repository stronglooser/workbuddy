<?php

namespace App\Livewire;

use App\Import\CalendarImport;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Vorschau einer hochgeladenen Kalenderdatei: je Titel wählen, was daraus
 * wird, einzelne Termine anders zuordnen oder auslassen, dann übernehmen.
 */
class ImportPreview extends Component
{
    /** @var array<string, string> Gruppenschlüssel => Ziel, "" für nicht übernehmen */
    public array $mapping = [];

    /** @var array<string, string> Terminschlüssel => Ziel oder "skip", "" für wie die Gruppe */
    public array $overrides = [];

    public function mount(): void
    {
        $this->mapping = CalendarImport::for($this->user())?->guess() ?? [];
    }

    public function import()
    {
        $import = CalendarImport::for($this->user());

        if (! $import) {
            return $this->redirectRoute('import.show');
        }

        $result = $import->apply($this->mapping, $this->overrides);

        $parts = [];
        $parts[] = $result['shifts'] === 1 ? '1 Dienst' : "{$result['shifts']} Dienste";
        $parts[] = $result['absences'] === 1 ? '1 Abwesenheit' : "{$result['absences']} Abwesenheiten";
        $message = implode(' und ', $parts).' übernommen.';

        if ($result['existing'] > 0) {
            $message .= " {$result['existing']} waren schon vorhanden.";
        }

        session()->flash('status', $message);

        return $this->redirectRoute('import.show');
    }

    public function render(): View
    {
        $import = CalendarImport::for($this->user());

        if (! $import) {
            return view('livewire.import-preview', ['groups' => [], 'plan' => [], 'targets' => ['types' => [], 'absences' => []], 'summary' => null]);
        }

        return view('livewire.import-preview', [
            'groups' => $import->groups(),
            'plan' => $import->plan($this->mapping, $this->overrides),
            'targets' => $import->targets(),
            'summary' => $import->summary($this->mapping, $this->overrides),
        ]);
    }

    private function user(): User
    {
        return Auth::user();
    }
}
