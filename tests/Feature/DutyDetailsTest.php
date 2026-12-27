<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Livewire\ShiftCalendar;
use App\Models\DutyOption;
use App\Models\Mission;
use App\Models\Shift;
use App\Models\User;
use App\Review\DutyYear;
use App\Review\MissionYear;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DutyDetailsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        // Feste Regeldienste an jedem zweiten Tag ab dem 1. März.
        config(['workbuddy.defaults.rotation_confirm' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));

        $this->user = User::factory()->create();
        (new SetUpNewUser)($this->user, CarbonImmutable::parse('2026-03-01'));
        $this->actingAs($this->user);
    }

    private function shift(string $date, array $values = []): Shift
    {
        $type = $this->user->shiftTypes()->where('key', '24h')->first();

        return $this->user->shifts()->create($values + [
            'shift_type_id' => $type->id,
            'date' => $date,
            'starts_at' => "{$date} 07:30",
            'ends_at' => CarbonImmutable::parse("{$date} 07:30")->addDay(),
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_MANUAL,
        ]);
    }

    private function mission(string $date, string $from, string $to, array $values = []): Mission
    {
        return $this->user->missions()->create($values + [
            'date' => $date,
            'kind' => Mission::KIND_MISSION,
            'starts_at' => "{$date} {$from}",
            'ends_at' => "{$date} {$to}",
        ]);
    }

    public function test_new_user_starts_with_lists_from_the_defaults(): void
    {
        $lists = DutyOption::listsFor($this->user);

        $this->assertSame(config('workbuddy.defaults.duty_options.vehicle'), $lists['vehicle']);
        $this->assertNotEmpty($lists['station']);
        $this->assertNotEmpty($lists['role']);
        $this->assertNotEmpty($lists['exercise']);
    }

    public function test_details_on_a_rule_shift_create_its_record(): void
    {
        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-09')
            ->assertSee('Einteilung eintragen')
            ->call('startDetails', 'r2026-03-09')
            ->assertSee('Einteilung im Dienst')
            ->set('station', 'Wache 1')
            ->set('vehicle', 'HLF')
            ->set('role', 'Maschinist')
            ->set('remarks', 'Brandmeldeanlage Halle 4')
            ->set('exercises', ['Unterricht'])
            ->set('underPa', ['Atemschutzübung'])
            ->call('saveDetails')
            ->assertHasNoErrors()
            ->assertSee('Wache 1 · HLF · Maschinist')
            ->assertSee('Atemschutzübung (unter PA)')
            ->assertSee('Einteilung ändern')
            ->assertSee('16 Dienste');

        $record = $this->user->shifts()->sole();
        $this->assertSame(Shift::ORIGIN_RULE, $record->origin);
        $this->assertSame('2026-03-09', $record->date->format('Y-m-d'));
        $this->assertSame(960, $record->credited_minutes);
        $this->assertSame('Brandmeldeanlage Halle 4', $record->remarks);
        $this->assertSame([['name' => 'Unterricht', 'pa' => false], ['name' => 'Atemschutzübung', 'pa' => true]], $record->exerciseList());
    }

    public function test_form_is_prefilled_from_the_last_shift_and_keeps_times_and_note(): void
    {
        $this->shift('2026-03-04', ['station' => 'Wache 2', 'vehicle' => 'DLK', 'role' => 'Maschinist', 'remarks' => 'nur damals']);
        $current = $this->shift('2026-03-08', ['note' => 'Tausch mit Kollege', 'credited_minutes' => 600]);

        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-08')
            ->call('startDetails', 's'.$current->id)
            ->assertSet('station', 'Wache 2')
            ->assertSet('vehicle', 'DLK')
            ->assertSet('role', 'Maschinist')
            ->assertSet('remarks', '')
            ->assertSee('Vorbelegt wie im letzten Dienst')
            ->set('vehicle', 'TLF')
            ->call('saveDetails');

        $current->refresh();
        $this->assertSame('Wache 2 · TLF · Maschinist', $current->assignmentLabel());
        $this->assertSame('Tausch mit Kollege', $current->note);
        $this->assertSame(600, $current->credited_minutes);
    }

    public function test_details_can_be_cleared_and_are_not_offered_for_possible_shifts(): void
    {
        $shift = $this->shift('2026-03-08', ['station' => 'Wache 1', 'exercises' => [['name' => 'Unterricht', 'pa' => false]]]);

        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-08')
            ->call('startDetails', 's'.$shift->id)
            ->assertSet('exercises', ['Unterricht'])
            ->set('station', '')
            ->set('exercises', [])
            ->call('saveDetails');

        $this->assertFalse($shift->refresh()->hasDetails());

        $this->user->rotationRules()->update(['confirm_required' => true]);

        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-13')
            ->assertDontSee('Einteilung eintragen')
            ->call('startDetails', 'r2026-03-13')
            ->assertSet('detailing', null);
    }

    public function test_lists_can_be_extended_renamed_and_reduced(): void
    {
        $shift = $this->shift('2026-03-05', ['vehicle' => 'HLF', 'exercises' => [['name' => 'Unterricht', 'pa' => true]]]);
        $mission = $this->mission('2026-03-05', '10:00', '11:00', ['vehicle' => 'HLF']);

        $this->get('/einstellungen/listen')->assertOk()->assertSee('Wachen')->assertSee('Übungsarten');

        $this->post('/einstellungen/listen', ['kind' => 'vehicle', 'name' => 'KdoW'])->assertSessionHasNoErrors();
        $this->post('/einstellungen/listen', ['kind' => 'vehicle', 'name' => 'KdoW'])->assertSessionHasErrorsIn('neu-vehicle', ['name']);
        $this->post('/einstellungen/listen', ['kind' => 'unsinn', 'name' => 'X'])->assertSessionHasErrorsIn('neu-unsinn', ['kind']);
        $this->assertContains('KdoW', DutyOption::listsFor($this->user)['vehicle']);

        $hlf = $this->user->dutyOptions()->where('kind', 'vehicle')->where('name', 'HLF')->first();
        $this->put("/einstellungen/listen/{$hlf->id}", ['name' => 'HLF 20'])->assertSessionHasNoErrors();
        $this->assertSame('HLF 20', $shift->refresh()->vehicle);
        $this->assertSame('HLF 20', $mission->refresh()->vehicle);

        $lesson = $this->user->dutyOptions()->where('kind', 'exercise')->where('name', 'Unterricht')->first();
        $this->put("/einstellungen/listen/{$lesson->id}", ['name' => 'Schulung'])->assertSessionHasNoErrors();
        $this->assertSame([['name' => 'Schulung', 'pa' => true]], $shift->refresh()->exerciseList());

        $this->delete("/einstellungen/listen/{$hlf->id}")->assertSessionHasNoErrors();
        $this->assertNotContains('HLF 20', DutyOption::listsFor($this->user)['vehicle']);
        $this->assertSame('HLF 20', $shift->refresh()->vehicle);
    }

    public function test_lists_of_another_user_are_out_of_reach(): void
    {
        $other = User::factory()->create();
        (new SetUpNewUser)($other);
        $foreign = $other->dutyOptions()->first();

        $this->put("/einstellungen/listen/{$foreign->id}", ['name' => 'Fremd'])->assertNotFound();
        $this->delete("/einstellungen/listen/{$foreign->id}")->assertNotFound();
        $this->assertNotNull($foreign->fresh());
    }

    public function test_review_counts_duties_and_missions_inherit_from_the_shift(): void
    {
        $this->shift('2026-03-02', ['station' => 'Wache 1', 'vehicle' => 'HLF', 'role' => 'Maschinist', 'exercises' => [['name' => 'Atemschutzübung', 'pa' => true], ['name' => 'Unterricht', 'pa' => false]]]);
        $this->shift('2026-03-04', ['station' => 'Wache 1', 'vehicle' => 'DLK', 'role' => 'Maschinist', 'exercises' => [['name' => 'Atemschutzübung', 'pa' => false]]]);
        $this->shift('2026-03-06', ['station' => 'Wache 2', 'vehicle' => 'HLF', 'status' => Shift::STATUS_CANCELLED]);

        $inherits = $this->mission('2026-03-02', '10:00', '11:00');
        $differs = $this->mission('2026-03-02', '14:00', '14:30', ['vehicle' => 'RTW', 'note' => 'ausgeholfen']);
        $this->mission('2026-03-04', '09:00', '09:20');
        $this->mission('2026-03-08', '09:00', '09:20');

        $duty = DutyYear::for($this->user, 2026);
        $this->assertSame(2, $duty->count());
        $this->assertSame(['Wache 1' => 2], $duty->frequency('station'));
        $this->assertSame(['HLF' => 1, 'DLK' => 1], $duty->frequency('vehicle'));
        $this->assertSame(['Atemschutzübung' => ['count' => 2, 'pa' => 1], 'Unterricht' => ['count' => 1, 'pa' => 0]], $duty->exercises());
        $this->assertSame(1, $duty->paCount());
        // Regeldienste am 1., 3., 5., 7. und 9. März ohne Einteilung.
        $this->assertSame(5, $duty->open);

        $review = MissionYear::for($this->user, 2026);
        $this->assertSame('HLF', $review->value($inherits, 'vehicle'));
        $this->assertSame('RTW', $review->value($differs, 'vehicle'));
        $this->assertSame('Maschinist', $review->value($differs, 'role'));
        $this->assertSame(['HLF' => 1, 'RTW' => 1, 'DLK' => 1], $review->frequency('vehicle'));
        $this->assertSame(['Maschinist' => 3], $review->frequency('role'));
        $this->assertSame(1, $review->incomplete());

        // Die Vorgabe wird nur gelesen: Am Einsatz selbst steht weiter nichts.
        $this->assertNull($inherits->refresh()->vehicle);
        $this->assertFalse($inherits->hasOwnEntries());

        $this->get('/rueckblick?jahr=2026')
            ->assertOk()
            ->assertSee('Wachen')
            ->assertSee('Fahrzeuge im Dienst')
            ->assertSee('1 unter PA')
            ->assertSee('HLF · Maschinist · wie im Dienst')
            ->assertSee('Bei 5 Diensten bis heute fehlt sie noch', false);
    }
}
