<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Livewire\ShiftCalendar;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Vorgabe für neue Konten: Der Rhythmus nennt nur mögliche Diensttage,
 * ein Dienst zählt erst nach der Bestätigung.
 */
class PossibleShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));

        $this->user = User::factory()->create();
        (new SetUpNewUser)($this->user, CarbonImmutable::parse('2026-03-01'));
        $this->actingAs($this->user);
    }

    public function test_rhythm_days_are_possible_but_not_counted(): void
    {
        $schedule = Schedule::for($this->user);
        $day = $schedule->day(CarbonImmutable::parse('2026-03-11'));

        $this->assertTrue($day->isPossible());
        $this->assertFalse($day->hasActiveShift());
        $this->assertSame([], $schedule->activeShifts(CarbonImmutable::parse('2026-03-01'), CarbonImmutable::parse('2026-03-31')));
        $this->assertSame([], $schedule->upcoming(CarbonImmutable::now()));
        $this->assertFalse($schedule->day(CarbonImmutable::parse('2026-03-12'))->isPossible());
    }

    public function test_possible_days_do_not_appear_in_the_calendar_feed(): void
    {
        $ics = $this->get("/kalender/{$this->user->calendar_token}.ics")->assertOk()->getContent();

        $this->assertStringNotContainsString('BEGIN:VEVENT', $ics);
    }

    public function test_confirming_a_possible_day_makes_it_a_shift(): void
    {
        Livewire::test(ShiftCalendar::class)
            ->assertSee('0 Dienste')
            ->call('selectDay', '2026-03-11')
            ->assertSee('Dienst bestätigen')
            ->call('confirmShift', 'r2026-03-11')
            ->assertSee('1 Dienst')
            ->assertSee("16\u{a0}h");

        $record = $this->user->shifts()->sole();
        $this->assertSame(Shift::ORIGIN_RULE, $record->origin);
        $this->assertSame(Shift::STATUS_PLANNED, $record->status);
        $this->assertSame(960, $record->credited_minutes);

        $ics = $this->get("/kalender/{$this->user->calendar_token}.ics")->getContent();
        $this->assertSame(1, substr_count($ics, 'BEGIN:VEVENT'));
        $this->assertStringContainsString('DTSTART;TZID=Europe/Berlin:20260311T070000', $ics);
    }

    public function test_dropping_a_confirmed_shift_makes_the_day_possible_again(): void
    {
        $calendar = Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-11')
            ->call('confirmShift', 'r2026-03-11');

        $calendar->call('cancelShift', 's'.$this->user->shifts()->sole()->id);

        $this->assertSame(0, $this->user->shifts()->count());
        $this->assertTrue(Schedule::for($this->user)->day(CarbonImmutable::parse('2026-03-11'))->isPossible());
    }

    public function test_confirming_twice_does_not_create_a_second_shift(): void
    {
        Livewire::test(ShiftCalendar::class)
            ->call('selectDay', '2026-03-11')
            ->call('confirmShift', 'r2026-03-11')
            ->call('confirmShift', 'r2026-03-11');

        $this->assertSame(1, $this->user->shifts()->count());
    }
}
