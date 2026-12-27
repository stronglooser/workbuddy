<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Livewire\RotationForm;
use App\Livewire\ShiftCalendar;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ShiftCalendarTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workbuddy.defaults.rotation_confirm' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));

        $this->user = User::factory()->create();
        (new SetUpNewUser)($this->user, CarbonImmutable::parse('2026-03-01'));
        $this->actingAs($this->user);
    }

    public function test_the_dot_marks_shifts_with_a_mission_and_not_manual_shifts(): void
    {
        // Ein von Hand eingetragener Dienst ohne Einsatz bekommt keinen Punkt mehr.
        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-02')
            ->call('startAdd')
            ->call('save')
            ->assertDontSeeHtml('day-mission')
            ->assertDontSee('Einsatz');

        $this->user->missions()->create(['date' => '2026-03-01', 'kind' => 'einsatz', 'starts_at' => '2026-03-01 23:50', 'ends_at' => '2026-03-02 00:40']);
        $this->user->missions()->create(['date' => '2026-03-01', 'kind' => 'einsatz', 'starts_at' => '2026-03-02 03:00', 'ends_at' => '2026-03-02 03:20']);
        // Eine Nachbesprechung allein ist kein Einsatz.
        $this->user->missions()->create(['date' => '2026-03-05', 'kind' => 'nachbesprechung', 'starts_at' => '2026-03-05 10:00', 'ends_at' => '2026-03-05 10:20']);

        $html = Livewire::test(ShiftCalendar::class)
            ->assertSeeHtml('aria-label="Sonntag, 1. März, Dienst, 2 Einsätze"')
            ->assertSee('Einsatz')
            ->call('selectDay', '2026-03-01')
            ->assertSee('2 Einsätze')
            ->assertSee('Im Rückblick')
            ->html();

        $this->assertSame(1, substr_count($html, 'day-mission'));
    }

    public function test_calendar_shows_the_month_and_counts_credited_hours(): void
    {
        Livewire::test(ShiftCalendar::class)
            ->assertSee('März')
            ->assertSee('16 Dienste')
            ->assertSee("256\u{a0}h");
    }

    public function test_rule_shift_can_be_cancelled_and_restored(): void
    {
        $calendar = Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-11')
            ->call('cancelShift', 'r2026-03-11')
            ->assertSee('15 Dienste');

        $record = $this->user->shifts()->sole();
        $this->assertSame(Shift::STATUS_CANCELLED, $record->status);
        $this->assertSame(Shift::ORIGIN_RULE, $record->origin);

        $calendar->call('restoreRule', 's'.$record->id)->assertSee('16 Dienste');
        $this->assertSame(0, $this->user->shifts()->count());
    }

    public function test_manual_shift_can_be_added_with_its_own_credited_hours(): void
    {
        $split = $this->user->shiftTypes()->where('name', 'Splitdienst')->first();

        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-12')
            ->call('startAdd')
            ->set('typeId', $split->id)
            ->assertSet('hours', '12')
            ->set('credited', '11,5')
            ->set('note', 'geteilt')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', null);

        $record = $this->user->shifts()->sole();
        $this->assertSame('2026-03-12 07:30', $record->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-03-12 19:30', $record->ends_at->format('Y-m-d H:i'));
        $this->assertSame(690, $record->credited_minutes);
        $this->assertSame(Shift::ORIGIN_MANUAL, $record->origin);
    }

    public function test_changing_a_rule_shift_replaces_it_for_that_day_only(): void
    {
        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-11')
            ->call('startEdit', 'r2026-03-11')
            ->assertSet('start', '07:30')
            ->set('start', '08:00')
            ->set('hours', '8')
            ->set('credited', '8')
            ->call('save')
            ->assertHasNoErrors();

        $day = Schedule::for($this->user)->day(CarbonImmutable::parse('2026-03-11'));
        $this->assertCount(1, $day->shifts);
        $this->assertSame('08:00 – 16:00', $day->shifts[0]->timeLabel());

        $next = Schedule::for($this->user)->day(CarbonImmutable::parse('2026-03-13'));
        $this->assertSame('07:30 – 07:30', $next->shifts[0]->timeLabel());
    }

    public function test_shift_type_of_another_user_is_rejected(): void
    {
        $other = User::factory()->create();
        (new SetUpNewUser)($other, CarbonImmutable::parse('2026-03-01'));

        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-12')
            ->call('startAdd')
            ->set('typeId', $other->shiftTypes()->first()->id)
            ->set('start', '07:00')->set('hours', '24')->set('credited', '16')
            ->call('save')
            ->assertHasErrors('typeId');

        $this->assertSame(0, Shift::count());
    }

    public function test_rotation_rule_can_be_created_with_a_longer_pattern(): void
    {
        $type = $this->user->shiftTypes()->first();

        Livewire::test(RotationForm::class)
            ->set('name', 'Neue Abteilung')
            ->set('validFrom', '2026-04-01')
            ->set('referenceDate', '2026-04-01')
            ->call('addDay')
            ->set('pattern', [(string) $type->id, '', ''])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('rotation.index'));

        $rule = $this->user->rotationRules()->where('name', 'Neue Abteilung')->sole();
        $this->assertSame([$type->id, null, null], $rule->pattern);
    }
}
