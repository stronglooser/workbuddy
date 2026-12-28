<?php

namespace Tests\Feature;

use App\Account\Forecast;
use App\Account\YearAccount;
use App\Actions\SetUpNewUser;
use App\Models\Shift;
use App\Models\User;
use App\Regulations\Rulebook;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ForecastTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse('2025-01-01'));

        return $user;
    }

    /** Legt in einem Monat so viele 24-Stunden-Dienste an, jeden zweiten Tag ab dem 1. */
    private function shifts(User $user, string $month, int $count): void
    {
        $type = $user->shiftTypes()->where('key', '24h')->firstOrFail();

        for ($i = 0; $i < $count; $i++) {
            $date = CarbonImmutable::parse($month.'-01')->addDays($i * 2);
            [$start, $end] = WallClock::span($date, $type->starts_at, $type->duration_minutes);

            $user->shifts()->create([
                'shift_type_id' => $type->id,
                'date' => $date->format('Y-m-d'),
                'starts_at' => $start,
                'ends_at' => $end,
                'credited_minutes' => $type->credited_minutes,
                'origin' => Shift::ORIGIN_MANUAL,
            ]);
        }
    }

    private function forecast(User $user, string $today, int $year = 2026): Forecast
    {
        return YearAccount::for($user->fresh(), $year, CarbonImmutable::parse($today))->forecast();
    }

    public function test_without_data_the_rules_lead_exactly_to_the_annual_target(): void
    {
        $forecast = $this->forecast($this->user(), '2025-12-01');

        $this->assertSame(Forecast::BASIS_RULE, $forecast->basis);
        $this->assertNull($forecast->dataAverage);
        $this->assertSame(12, $forecast->openMonths());
        $this->assertSame(14, $forecast->openVacation);
        // Jahressoll ohne Urlaub und Feiertage auf zwölf Monate, dazu Urlaub und Feiertage: Punktlandung.
        $this->assertSame(0, $forecast->balance());
        $this->assertSame($forecast->ruleAverage, $forecast->neededPerMonth());
    }

    public function test_own_average_of_past_months_fills_the_months_without_a_plan(): void
    {
        $user = $this->user();
        $this->shifts($user, '2026-01', 9);
        $this->shifts($user, '2026-02', 8);
        $this->shifts($user, '2026-03', 10);
        // Der Juni ist schon eingetragen und wird nicht geschätzt.
        $this->shifts($user, '2026-06', 7);

        $account = YearAccount::for($user->fresh(), 2026, CarbonImmutable::parse('2026-04-15'));
        $forecast = $account->forecast();

        $this->assertSame(Forecast::BASIS_DATA, $forecast->basis);
        $this->assertSame(3, $forecast->dataMonths);
        $this->assertSame(9 * 16 * 60, $forecast->dataAverage);
        $this->assertSame([5, 7, 8, 9, 10, 11, 12], $forecast->openMonthNumbers());
        $this->assertSame(Forecast::STATUS_BOOKED, $forecast->months[3]['status']);
        $this->assertSame(Forecast::STATUS_RUNNING, $forecast->months[4]['status']);
        $this->assertSame(Forecast::STATUS_PLANNED, $forecast->months[6]['status']);
        $this->assertSame(0, $forecast->months[6]['estimate']);

        // Sieben offene Monate mit dem Schnitt, dazu 14 Urlaubsschichten, die noch nicht eingetragen sind.
        $this->assertSame((7 * 9 + 14) * 16 * 60, $forecast->estimated());
        $this->assertSame($account->done() + $account->planned() + $forecast->estimated() - $account->target(), $forecast->balance());
        $this->assertSame($account->yearEndBalance() + $forecast->estimated(), $forecast->yearEndBalance());

        // Die Spanne der Regeln: 8 bis 11 Schichten in jedem offenen Monat.
        $this->assertSame((11 - 8) * 7 * 16 * 60, $forecast->highBalance() - $forecast->lowBalance());
    }

    public function test_entries_turn_estimates_into_fixed_values(): void
    {
        $user = $this->user();
        $this->shifts($user, '2026-01', 9);
        $this->shifts($user, '2026-02', 9);
        $this->shifts($user, '2026-03', 9);

        $before = $this->forecast($user, '2026-04-15');

        // Urlaub im August: Die Schichten zählen fest, der offene Urlaub wird kleiner,
        // und im August bleibt nur Platz bis zur höchsten Schichtzahl des Monats.
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31', 'units' => 6]);
        $after = $this->forecast($user, '2026-04-15');

        $this->assertSame(14, $before->openVacation);
        $this->assertSame(8, $after->openVacation);
        $this->assertSame(9 * 16 * 60, $before->months[8]['estimate']);
        $this->assertSame((11 - 6) * 16 * 60, $after->months[8]['estimate']);

        // Ein eingetragener Dienstplan ersetzt die Schätzung des Monats.
        $this->shifts($user, '2026-05', 10);
        $planned = $this->forecast($user, '2026-04-15');
        $this->assertSame(Forecast::STATUS_PLANNED, $planned->months[5]['status']);
        $this->assertSame($after->balance() + (10 - 9) * 16 * 60, $planned->balance());
    }

    public function test_few_months_of_data_fall_back_to_the_rules_and_the_month_limit_caps_the_estimate(): void
    {
        $user = $this->user();
        $this->shifts($user, '2026-03', 12);

        $forecast = $this->forecast($user, '2026-04-15');
        $this->assertSame(Forecast::BASIS_RULE, $forecast->basis);
        $this->assertSame(1, $forecast->dataMonths);
        $this->assertSame($forecast->ruleAverage, $forecast->months[5]['estimate']);

        Rulebook::store($user, ['month_max_shifts' => 2]);
        $this->assertSame(2 * 16 * 60, $this->forecast($user, '2026-04-15')->months[5]['estimate']);
    }

    public function test_the_average_reaches_back_into_the_previous_year(): void
    {
        $user = $this->user();
        $this->shifts($user, '2026-09', 10);
        $this->shifts($user, '2026-11', 8);

        $forecast = $this->forecast($user, '2027-01-10', 2027);

        // September bis Dezember: vier Monate, auch die ohne Dienst zählen mit.
        $this->assertSame(4, $forecast->dataMonths);
        $this->assertSame((int) round(18 * 16 * 60 / 4), $forecast->dataAverage);
        $this->assertSame(Forecast::BASIS_DATA, $forecast->basis);
        $this->assertSame(11, $forecast->openMonths());
    }

    public function test_a_finished_year_has_nothing_to_estimate(): void
    {
        $user = $this->user();
        $this->shifts($user, '2026-03', 9);
        $account = YearAccount::for($user->fresh(), 2026, CarbonImmutable::parse('2027-02-01'));

        $this->assertFalse($account->forecast()->hasEstimate());
        $this->assertSame(0, $account->forecast()->estimated());
        $this->assertSame(-$account->remaining(), $account->forecast()->balance());
    }

    public function test_account_and_start_page_show_the_live_monitor(): void
    {
        $user = $this->user();
        $this->actingAs($user);
        $year = CarbonImmutable::today()->year + 1;

        $this->get('/konto?jahr='.$year)->assertOk()->assertSee('Livemonitor')->assertSee('Punktlandung')->assertSee('Hochgerechnet')->assertSee('geschätzt');
        $this->get('/konto?jahr='.($year - 3))->assertOk()->assertDontSee('Livemonitor')->assertSee('Jahresende, wenn alles so kommt');
        $this->get('/')->assertOk()->assertDontSee('Plusstunden');

        // Über dem Soll stehen die Plusstunden auf der Startseite in Stunden.
        Rulebook::store($user, ['annual_target_hours' => 100, 'state' => null, 'holiday_credit_hours' => 0]);
        $this->shifts($user, CarbonImmutable::today()->format('Y-m'), 7);
        $this->get('/')->assertOk()->assertSee('Plusstunden')->assertSee("+12\u{a0}h");
    }
}
