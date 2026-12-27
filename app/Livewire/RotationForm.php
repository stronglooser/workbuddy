<?php

namespace App\Livewire;

use App\Models\RotationRule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class RotationForm extends Component
{
    public ?int $ruleId = null;

    public string $name = 'Regeldienst';

    public string $purpose = RotationRule::PURPOSE_SHIFTS;

    public string $validFrom = '';

    public string $validUntil = '';

    public string $referenceDate = '';

    public string $verifiedUntil = '';

    public bool $confirmRequired = true;

    /** @var list<string> Dienstart-ID oder "" für frei, ein Eintrag je Tag */
    public array $pattern = ['', ''];

    public function mount(?int $ruleId = null): void
    {
        $rule = $ruleId ? $this->user()->rotationRules()->find($ruleId) : null;
        $this->ruleId = $rule?->id;

        if ($rule) {
            $this->name = $rule->name;
            $this->purpose = $rule->purpose;
            $this->validFrom = $rule->valid_from->format('Y-m-d');
            $this->validUntil = $rule->valid_until?->format('Y-m-d') ?? '';
            $this->referenceDate = $rule->reference_date->format('Y-m-d');
            $this->verifiedUntil = $rule->verified_until?->format('Y-m-d') ?? '';
            $this->confirmRequired = $rule->confirm_required;
            $this->pattern = array_map(fn ($id) => $id === null ? '' : (string) $id, $rule->pattern);
        } else {
            $this->validFrom = $this->referenceDate = now()->format('Y-m-d');
            $this->pattern = [(string) $this->user()->shiftTypes()->active()->value('id'), ''];
        }
    }

    public function addDay(): void
    {
        if (count($this->pattern) < 56) {
            $this->pattern[] = '';
        }
    }

    public function removeDay(): void
    {
        if (count($this->pattern) > 1) {
            array_pop($this->pattern);
        }
    }

    public function save(): void
    {
        $typeIds = $this->user()->shiftTypes()->pluck('id')->map(fn ($id) => (string) $id)->all();

        $this->validate([
            'name' => ['required', 'string', 'max:60'],
            'purpose' => ['required', 'in:'.implode(',', array_keys(RotationRule::PURPOSES))],
            'validFrom' => ['required', 'date_format:Y-m-d'],
            'validUntil' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:validFrom'],
            'referenceDate' => ['required', 'date_format:Y-m-d'],
            'verifiedUntil' => ['nullable', 'date_format:Y-m-d'],
            'pattern' => ['required', 'array', 'min:1', 'max:56'],
            'pattern.*' => ['nullable', 'in:'.implode(',', $typeIds)],
        ], [], [
            'name' => 'Name',
            'purpose' => 'Aufgabe',
            'validFrom' => 'Gültig ab',
            'validUntil' => 'Gültig bis',
            'referenceDate' => 'Erster Tag des Musters',
            'verifiedUntil' => 'Abgeglichen bis',
            'pattern' => 'Muster',
            'pattern.*' => 'Dienstart',
        ]);

        $values = [
            'name' => $this->name,
            'purpose' => $this->purpose,
            'valid_from' => $this->validFrom,
            'valid_until' => $this->validUntil ?: null,
            'reference_date' => $this->referenceDate,
            'verified_until' => $this->verifiedUntil ?: null,
            'confirm_required' => $this->confirmRequired,
            'pattern' => array_map(fn ($id) => $id === '' || $id === null ? null : (int) $id, array_values($this->pattern)),
        ];

        if ($this->ruleId) {
            $this->user()->rotationRules()->findOrFail($this->ruleId)->update($values);
        } else {
            $this->user()->rotationRules()->create($values);
        }

        session()->flash('status', 'Regel gespeichert.');
        $this->redirectRoute('rotation.index');
    }

    public function render(): View
    {
        $types = $this->user()->shiftTypes()->get()->keyBy('id');

        return view('livewire.rotation-form', [
            'types' => $types->filter(fn ($type) => $type->archived_at === null || in_array((string) $type->id, $this->pattern, true)),
            'preview' => $this->preview($types->all()),
        ]);
    }

    /**
     * Die nächsten 14 Tage ab dem ersten Tag des Musters, zur Kontrolle.
     *
     * @return list<array{date: CarbonImmutable, short: ?string}>
     */
    private function preview(array $types): array
    {
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $this->referenceDate);
        } catch (\Throwable) {
            return [];
        }

        if (! $start) {
            return [];
        }

        $rule = new RotationRule([
            'pattern' => array_map(fn ($id) => $id === '' || $id === null ? null : (int) $id, array_values($this->pattern)),
            'reference_date' => $start,
        ]);

        $days = [];

        for ($i = 0; $i < 14; $i++) {
            $date = $start->addDays($i);
            $typeId = $rule->shiftTypeIdOn($date);
            $days[] = ['date' => $date, 'short' => $typeId ? ($types[$typeId]->short ?? '?') : null];
        }

        return $days;
    }

    private function user(): User
    {
        return Auth::user();
    }
}
