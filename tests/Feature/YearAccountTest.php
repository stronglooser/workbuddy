<?php

namespace Tests\Feature;

use App\Account\YearAccount;
use App\Actions\SetUpNewUser;
use App\Livewire\ShiftCalendar;
use App\Models\Shift;
use App\Models\ShiftType;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\Holidays;
use App\Schedule\Schedule;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class YearAccountTest extends TestCase
{
    use RefreshDatabase;

    /** Rhythmus wie im Beispiel der Betriebsvereinbarung: Dienst, drei frei, Dienst, einer frei. */
    private function user(string $firstShift = '2026-03-02'): User
    {
        config(['workbuddy.defaults.rotation_pattern' => ['24h', null, null, null, '24h', null]]);

        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse($firstShift));

        return $user;
    }

    private function shift(User $user, string $date, string $key = '24h'): void
    {
        $type = $user->shiftTypes()->where('key', $key)->firstOrFail();
        [$start, $end] = WallClock::span(CarbonImmutable::parse($date), $type->starts_at, $type->duration_minutes);

        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => $date,
            'starts_at' => $start,
            'ends_at' => $end,
            'credited_minutes' => $type->credited_minutes,
            'origin' => Shift::ORIGIN_MANUAL,
        ]);
    }

    private function account(User $user, string $today = '2026-06-15', int $year = 2026): YearAccount
    {
        return YearAccount::for($user->fresh(), $year, CarbonImmutable::parse($today));
    }

    public function test_holidays_follow_the_state_and_count_on_weekdays_only(): void
    {
        $this->assertSame('2026-04-05', Holidays::easterSunday(2026)->format('Y-m-d'));

        $days = Holidays::forYear(2026, 'NW', ['rosenmontag', 'heiligabend', 'silvester'], 6);

        $this->assertSame('Rosenmontag', $days['2026-02-16']->name);
        $this->assertSame('Fronleichnam', $days['2026-06-04']->name);
        $this->assertArrayHasKey('2026-11-01', $days);
        // Allerheiligen 2026 ist ein Sonntag: zählt nicht, wenn Feiertage nur bis Samstag gelten.
        $this->assertFalse($days['2026-11-01']->credited);
        $this->assertTrue(Holidays::forYear(2026, 'NW', [], 7)['2026-11-01']->credited);
        $this->assertTrue($days['2026-12-24']->credited);
        $this->assertArrayNotHasKey('2026-10-31', $days);

        $this->assertArrayNotHasKey('2026-06-04', Holidays::forYear(2026, null));
        $this->assertArrayHasKey('2026-10-31', Holidays::forYear(2026, 'NI'));
    }

    public function test_possible_rhythm_days_do_not_count_until_confirmed(): void
    {
        $user = $this->user();
        $account = $this->account($user);

        $this->assertSame(1920 * 60, $account->target());
        $this->assertSame([], array_filter($account->entries, fn ($entry) => $entry->kind === 'shift'));
    }

    public function test_shift_types_book_their_hours_on_the_right_account(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-03-10');
        $this->shift($user, '2026-03-11', 'tag');
        $this->shift($user, '2026-03-12', 'verfueger_frei');
        $this->shift($user, '2026-03-13', 'verfueger');
        $this->shift($user, '2026-03-17', 'freiwillig');

        $account = $this->account($user);

        $this->assertSame((16 + 8 + 2 + 17) * 60, $account->byKind()['shift']);
        $this->assertSame(18 * 60, $account->done(ShiftType::ACCOUNT_VOLUNTARY));
        // 24-Stunden-Dienst und Tagesdienst zählen als Schicht, Verfüger nicht.
        $this->assertSame(2, $account->months()[3]['shifts']);
    }

    public function test_shift_on_a_holiday_counts_holiday_plus_shift(): void
    {
        $user = $this->user();
        $free = $this->account($user)->byKind();

        // Karfreitag 2026: 16 h für den Feiertag, 16 h für den Dienst, kein weiterer Zuschlag.
        $this->shift($user, '2026-04-03');
        $worked = $this->account($user)->byKind();

        $this->assertSame($free['holiday'], $worked['holiday']);
        $this->assertSame(16 * 60, $worked['shift']);
        $this->assertArrayNotHasKey('holiday_work', $worked);

        // Ein Zuschlag bleibt einstellbar.
        Rulebook::store($user, ['holiday_worked_extra_hours' => 16]);
        $this->assertSame(16 * 60, $this->account($user)->byKind()['holiday_work']);
    }

    public function test_vacation_counts_the_shifts_of_the_rhythm_in_the_period(): void
    {
        // Dienste am 2., 6., 8., 12., 14., 18. März; Urlaub vom 4. bis 17. trifft vier davon.
        $user = $this->user();
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17']);

        $account = $this->account($user);

        $this->assertSame(4, $account->vacationUsed());
        $this->assertSame(4 * 16 * 60, $account->byKind()['vacation']);
        $this->assertSame([], $account->notes());
    }

    public function test_plan_exceptions_add_and_remove_days_of_the_yearly_plan(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        // Der 10. kommt dazu, der 12. fällt weg: im Urlaub vom 4. bis 17. bleiben vier Schichten, aber andere.
        Livewire::test(ShiftCalendar::class, ['selected' => '2026-03-10'])->call('setPlanDay', true);
        Livewire::test(ShiftCalendar::class, ['selected' => '2026-03-12'])->call('setPlanDay', false);
        $this->assertSame(2, $user->planExceptions()->count());

        $schedule = Schedule::for($user->fresh());
        $this->assertTrue($schedule->day(CarbonImmutable::parse('2026-03-10'))->isPossible());
        $this->assertFalse($schedule->day(CarbonImmutable::parse('2026-03-12'))->isPossible());

        $absence = $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-11']);
        $dates = array_map(fn ($date) => $date->format('m-d'), YearAccount::countedDates($schedule, $absence));
        $this->assertSame(['03-06', '03-08', '03-10'], $dates);

        // Zurück zum Muster löscht die Ausnahme.
        Livewire::test(ShiftCalendar::class, ['selected' => '2026-03-12'])->call('setPlanDay', true);
        $this->assertSame(1, $user->planExceptions()->count());
    }

    public function test_yearly_plan_counts_for_vacation_while_the_calendar_shows_the_other_rule(): void
    {
        // Mögliche Dienste jeden zweiten Tag ab 2. März, Jahresplan im Sechs-Tage-Muster daneben.
        config(['workbuddy.defaults.rotation_pattern' => ['24h', null]]);
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse('2026-03-02'));
        $type = $user->shiftTypes()->where('key', '24h')->value('id');
        $user->rotationRules()->create([
            'name' => 'Jahresplan', 'purpose' => 'plan', 'pattern' => [$type, null, $type, null, null, null],
            'reference_date' => '2026-03-02', 'valid_from' => '2026-03-02',
        ]);
        $this->actingAs($user);

        $schedule = Schedule::for($user->fresh());
        // Der 6. ist nach Jahresplan frei, bleibt aber möglicher Dienst im Kalender.
        $this->assertTrue($schedule->day(CarbonImmutable::parse('2026-03-06'))->isPossible());
        $this->assertNull($schedule->planShiftOn(CarbonImmutable::parse('2026-03-06')));

        $absence = $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-03', 'ends_on' => '2026-03-14']);
        $dates = array_map(fn ($date) => $date->format('m-d'), YearAccount::countedDates($schedule, $absence));
        $this->assertSame(['03-04', '03-08', '03-10', '03-14'], $dates);

        // Eine Ausnahme ändert den Jahresplan, nicht die möglichen Dienste.
        Livewire::test(ShiftCalendar::class, ['selected' => '2026-03-08'])->call('setPlanDay', false);
        $schedule = Schedule::for($user->fresh());
        $this->assertNotNull($schedule->ruleShiftOn(CarbonImmutable::parse('2026-03-08')));
        $this->assertCount(3, YearAccount::countedDates($schedule, $absence));
    }

    public function test_months_after_the_checked_date_are_marked_provisional(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $user->rotationRules()->first()->update(['verified_until' => '2026-04-30']);

        $this->get('/dienste?monat=2026-04')->assertOk()->assertDontSee('Vorläufig');
        $this->get('/dienste?monat=2026-05')->assertOk()->assertSee('Vorläufig');
    }

    public function test_own_count_replaces_the_calculated_shifts(): void
    {
        $user = $this->user();
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17', 'units' => 6]);
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-05-01', 'ends_on' => '2026-05-20', 'units' => 1]);

        $account = $this->account($user);

        $this->assertSame(6, $account->vacationUsed());
        $this->assertSame(16 * 60, $account->byKind()['sick']);
    }

    public function test_course_counts_eight_hours_per_day(): void
    {
        $user = $this->user();
        $user->absences()->create(['type' => 'fortbildung', 'starts_on' => '2026-05-11', 'ends_on' => '2026-05-12']);

        $this->assertSame(2 * 8 * 60, $this->account($user)->byKind()['course']);
    }

    public function test_notes_point_out_entries_that_break_the_rules(): void
    {
        $user = $this->user();
        // Urlaub mit nur zwei Schichten, Dienst am Vortag, BU-Tage ohne Urlaub und zu lang.
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-06', 'ends_on' => '2026-03-09']);
        $this->shift($user, '2026-03-05');
        $user->absences()->create(['type' => 'bu', 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-04']);
        $user->absences()->create(['type' => 'bu', 'starts_on' => '2026-03-10', 'ends_on' => '2026-03-11']);

        $notes = implode("\n", $this->account($user)->notes());

        $this->assertStringContainsString('Urlaub ab 6.3.: nur 2 Schichten', $notes);
        $this->assertStringContainsString('Am Vortag steht ein Dienst', $notes);
        $this->assertStringContainsString('BU-Tage ab 1.7.: 4 Tage am Stück', $notes);
        $this->assertStringContainsString('BU-Tage ab 1.7.: BU-Tage gibt es nur direkt vor oder nach einem Urlaub', $notes);
        $this->assertStringNotContainsString('BU-Tage ab 10.3.', $notes);
        $this->assertSame(6, $this->account($user)->buDaysUsed());
    }

    public function test_ampel_follows_the_average_needed_per_remaining_month(): void
    {
        $user = $this->user();

        // Vor Jahresbeginn: 1.920 h auf zwölf Monate sind genau 160 h.
        $this->assertSame('gruen', $this->account($user, '2025-12-01')->ampel());

        // Ende Juni ohne einen Dienst: die Feiertage allein reichen nicht.
        $empty = $this->account($user, '2026-06-30');
        $this->assertSame(6, $empty->plannedThroughMonth());
        $this->assertSame('rot', $empty->ampel());

        // Nach dem Jahr entscheidet der Saldo.
        $this->assertSame('rot', $this->account($user, '2027-01-05')->ampel());
        Rulebook::store($user, ['annual_target_hours' => 100]);
        $this->assertSame('gruen', $this->account($user, '2027-01-05')->ampel());
    }

    public function test_year_end_balance_adds_the_voluntary_account_and_transfers_95_percent(): void
    {
        $user = $this->user();
        Rulebook::store($user, ['annual_target_hours' => 0, 'state' => null, 'holiday_credit_hours' => 0]);
        $this->shift($user, '2026-03-10');
        $this->shift($user, '2026-03-17', 'freiwillig');

        $account = $this->account($user);

        $this->assertSame((16 + 18) * 60, $account->yearEndBalance());
        $this->assertSame((int) floor(34 * 60 * 0.95), $account->overtimeTransfer());
    }

    public function test_rule_values_can_be_changed_and_only_differences_are_stored(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $values = array_map(fn ($value) => (string) $value, array_intersect_key(Rulebook::defaults(), Rulebook::FIELDS));
        $values['vacation_shifts'] = '15';
        $values['part_time_percent'] = '87,5';

        $this->put('/einstellungen/regelwerte', $values + ['state' => 'BY', 'holiday_last_weekday' => 5])
            ->assertRedirect('/einstellungen/regelwerte');

        $stored = $user->workRule()->first()->values;
        ksort($stored);
        $this->assertSame(['holiday_last_weekday', 'part_time_percent', 'state', 'vacation_shifts'], array_keys($stored));

        $rules = Rulebook::for($user->fresh());
        $this->assertSame(15, $rules->int('vacation_shifts'));
        $this->assertSame('BY', $rules->state());
        $this->assertSame((int) round(1920 * 60 * 0.875), $rules->annualTargetMinutes());
    }

    public function test_pages_show_account_rules_and_absence_count(): void
    {
        $user = $this->user();
        $other = $this->user();
        $other->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17', 'note' => 'fremder Urlaub']);
        $this->actingAs($user);

        $this->get('/konto?jahr=2026')->assertOk()->assertSee('Ampel')->assertSee('0 von 14 Schichten')->assertSee('Fronleichnam');
        $this->get('/regeln')->assertOk()->assertSee('Ampelmodell')->assertSee('14 Urlaubsschichten');
        $this->get('/einstellungen/regelwerte')->assertOk()->assertSee('Nordrhein-Westfalen');
        $this->get('/')->assertOk()->assertSee('Jahreskonto');
        $this->get('/dienste?monat=2026-04&tag=2026-04-03')->assertOk()->assertSee('Karfreitag');

        $this->post('/abwesenheiten', ['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17'])->assertRedirect();
        $this->get('/abwesenheiten')->assertOk()->assertSee('4 Schichten')->assertDontSee('fremder Urlaub');

        // Eine eigene Zahl gilt nur, wo gezählt wird.
        $this->post('/abwesenheiten', ['type' => 'bu', 'starts_on' => '2026-03-18', 'ends_on' => '2026-03-19', 'units' => 5])->assertRedirect();
        $this->assertNull($user->absences()->where('type', 'bu')->first()->units);
    }

    public function test_account_pages_require_a_login(): void
    {
        foreach (['/konto', '/regeln', '/einstellungen/regelwerte'] as $path) {
            $this->get($path)->assertRedirect('/anmelden');
        }
    }
}
