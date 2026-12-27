<?php

namespace Tests\Feature;

use App\Account\YearAccount;
use App\Actions\SetUpNewUser;
use App\Models\Absence;
use App\Models\User;
use App\Planning\VacationPlanner;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VacationPlannerTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        // Jahresplan wie im Beispiel der Betriebsvereinbarung: Dienste am 2., 6., 8., 12., 14., 18. und 20. März 2026.
        config(['workbuddy.defaults.rotation_pattern' => ['24h', null, '24h', null, null, null]]);

        $this->user = User::factory()->create();
        (new SetUpNewUser)($this->user, CarbonImmutable::parse('2026-01-05'));
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    private function planner(): VacationPlanner
    {
        return VacationPlanner::for($this->user->fresh());
    }

    public function test_plan_matches_the_example(): void
    {
        $dates = array_map(fn ($date) => $date->day, $this->planner()->planDates($this->day('2026-03-01'), $this->day('2026-03-20')));

        $this->assertSame([2, 6, 8, 12, 14, 18, 20], $dates);
    }

    public function test_four_shifts_make_fourteen_days(): void
    {
        $option = $this->planner()->options($this->day('2026-03-06'), $this->day('2026-03-06'), 4, false)[0];

        // Urlaub vom 4. bis 17., wie im Beispiel. Der 3. geht nicht: Am 2. ist Dienst.
        $this->assertSame('2026-03-04', $option->from->format('Y-m-d'));
        $this->assertSame('2026-03-17', $option->to->format('Y-m-d'));
        $this->assertSame(14, $option->vacationDays());
        $this->assertSame(15, $option->freeDays());
        $this->assertSame(4, $option->shiftCount());
        $this->assertSame(0, $option->buDays());
    }

    public function test_three_shifts_make_ten_days(): void
    {
        $planner = $this->planner();

        $late = $planner->options($this->day('2026-03-08'), $this->day('2026-03-08'), 3, false)[0];
        $this->assertSame(['2026-03-08', '2026-03-17', 10], [$late->from->format('Y-m-d'), $late->to->format('Y-m-d'), $late->vacationDays()]);

        $early = $planner->options($this->day('2026-03-06'), $this->day('2026-03-06'), 3, false)[0];
        $this->assertSame(['2026-03-04', '2026-03-13', 10], [$early->from->format('Y-m-d'), $early->to->format('Y-m-d'), $early->vacationDays()]);
    }

    public function test_bu_days_extend_the_free_time_and_cost_wishes(): void
    {
        $planner = $this->planner();

        // Drei BU-Tage nach dem Urlaub decken die Schichten am 18. und 20.
        $after = $planner->option($this->day('2026-03-06'), 4, 0, 3);
        $this->assertSame(['2026-03-18', '2026-03-20'], array_map(fn ($date) => $date->format('Y-m-d'), $after->buAfter));
        $this->assertSame('2026-03-23', $after->freeTo->format('Y-m-d'));
        $this->assertSame(21, $after->freeDays());
        $this->assertCount(2, $after->dropped);

        // Ein BU-Tag auf der Schicht am 6. spart eine Urlaubsschicht bei gleicher freier Zeit.
        $before = $planner->option($this->day('2026-03-08'), 3, 1, 0);
        $this->assertSame('2026-03-07', $before->from->format('Y-m-d'));
        $this->assertSame('2026-03-03', $before->freeFrom->format('Y-m-d'));
        $this->assertSame(15, $before->freeDays());
        $this->assertCount(1, $before->dropped);
    }

    public function test_bu_before_and_after_needs_a_change_of_month(): void
    {
        $planner = $this->planner();

        $this->assertNull($planner->option($this->day('2026-03-06'), 4, 1, 1));

        // Plan Ende März: 24., 26., 30., dann 1., 5., 7., 11. April. Urlaub über den Monatswechsel.
        $option = $planner->option($this->day('2026-03-30'), 3, 1, 1);
        $this->assertNotNull($option);
        $this->assertFalse($option->from->isSameMonth($option->to));
    }

    public function test_cover_finds_the_cheapest_ways(): void
    {
        $options = $this->planner()->cover($this->day('2026-03-05'), $this->day('2026-03-16'));
        $costs = array_map(fn ($option) => [$option->shiftCount(), $option->buDays()], $options);

        $this->assertSame([[3, 1], [4, 0]], $costs);

        $plain = $this->planner()->cover($this->day('2026-03-05'), $this->day('2026-03-16'), false);
        $this->assertSame([[4, 0]], array_map(fn ($option) => [$option->shiftCount(), $option->buDays()], $plain));
    }

    public function test_option_is_stored_as_planned_and_counts(): void
    {
        $this->actingAs($this->user)
            ->post('/urlaub', ['first' => '2026-03-06', 'shifts' => 4, 'bu_before' => 0, 'bu_after' => 3])
            ->assertRedirect(route('vacation.index', ['jahr' => 2026]));

        $vacation = $this->user->absences()->where('type', 'urlaub')->sole();
        $bu = $this->user->absences()->where('type', 'bu')->sole();

        $this->assertSame(Absence::STATUS_PLANNED, $vacation->status);
        $this->assertSame(['2026-03-04', '2026-03-17'], [$vacation->starts_on->format('Y-m-d'), $vacation->ends_on->format('Y-m-d')]);
        $this->assertSame(['2026-03-18', '2026-03-20'], [$bu->starts_on->format('Y-m-d'), $bu->ends_on->format('Y-m-d')]);

        $account = YearAccount::for($this->user->fresh(), 2026, $this->day('2026-01-10'));
        $this->assertSame(4, $account->vacationUsed());
        $this->assertSame(3, $account->buDaysUsed());

        $planner = $this->planner();
        $this->assertCount(2, $planner->shiftsBlockedByBu($this->day('2026-03-01')));

        $block = $planner->blocks(2026)[0];
        $this->assertSame([4, 14, 21, 3], [$block['shifts'], $block['days'], $block['freeDays'], $block['bu']]);
        $this->assertSame([], $block['hints']);

        // Was schon belegt ist, wird nicht noch einmal vorgeschlagen.
        $this->assertNull($planner->option($this->day('2026-03-12'), 3, 0, 0));
    }

    public function test_planner_forgets_remembered_proposals_after_one_is_stored(): void
    {
        // Der Planer merkt sich gebaute Vorschläge, damit die Seite schnell bleibt.
        // Nach dem Eintragen darf er denselben Zeitraum nicht noch einmal anbieten.
        $planner = $this->planner();
        $option = $planner->option($this->day('2026-03-06'), 4, 0, 0);
        $this->assertNotNull($option);

        $planner->apply($option);

        $this->assertNull($planner->option($this->day('2026-03-06'), 4, 0, 0));
        $this->assertSame([], $planner->options($this->day('2026-03-06'), $this->day('2026-03-06'), 4, false));
    }

    public function test_the_year_table_gives_the_same_answer_when_asked_twice(): void
    {
        $planner = $this->planner();
        $numbers = fn (array $table) => array_map(fn (array $row) => [$row['plain']?->freeDays(), $row['bu']?->freeDays(), $row['bu']?->buDays()], $table);

        $first = $numbers($planner->bestBySize(2026));

        $this->assertSame($first, $numbers($planner->bestBySize(2026)));
        $this->assertSame($first, $numbers($this->planner()->bestBySize(2026)));
        $this->assertSame(15, $first[4][0]);
    }

    public function test_rejected_vacation_does_not_count(): void
    {
        $this->user->absences()->create(['type' => 'urlaub', 'status' => Absence::STATUS_REJECTED, 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17']);

        $account = YearAccount::for($this->user->fresh(), 2026, $this->day('2026-01-10'));
        $this->assertSame(0, $account->vacationUsed());
        $this->assertNotNull($this->planner()->option($this->day('2026-03-06'), 4, 0, 0));

        $this->actingAs($this->user)->get('/abwesenheiten')->assertOk()->assertSee('Abgelehnt');
    }

    public function test_short_vacation_gets_a_hint_to_extend(): void
    {
        $this->user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-06', 'ends_on' => '2026-03-14']);

        $planner = $this->planner();
        $hints = implode(' ', $planner->blocks(2026)[0]['hints']);

        $this->assertStringContainsString('schon ab Mi, 4.3.', $hints);
        $this->assertStringContainsString('bis Di, 17.3.', $hints);
        $this->assertStringContainsString('mindestens 14 Tagen', implode(' ', $planner->yearHints(2026)));
    }

    public function test_page_shows_results_and_the_table(): void
    {
        $this->actingAs($this->user)
            ->get('/urlaub?jahr=2026&von=2026-03-05&bis=2026-03-16')
            ->assertOk()
            ->assertSee('Frei vom 5.3. bis 16.3.2026')
            ->assertSee('Als geplant eintragen')
            ->assertSee('Was ein Block bringt');

        $this->actingAs($this->user)->get('/urlaub?jahr=2026&monat=3&schichten=4')->assertOk()->assertSee('4 Urlaubsschichten im März 2026');
        $this->actingAs($this->user)->get('/urlaub')->assertOk();
    }
}
