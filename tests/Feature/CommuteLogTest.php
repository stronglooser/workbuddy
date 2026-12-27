<?php

namespace Tests\Feature;

use App\Account\CommuteLog;
use App\Actions\SetUpNewUser;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\WallClock;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommuteLogTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create();
        // Rhythmus beginnt weit nach den Testtagen: Es zählen nur die eingetragenen Dienste.
        (new SetUpNewUser)($user, CarbonImmutable::parse('2030-01-01'));

        return $user;
    }

    private function shift(User $user, string $date, string $key = '24h', string $status = Shift::STATUS_PLANNED): void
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
            'status' => $status,
        ]);
    }

    private function log(User $user, int $year = 2026, string $today = '2027-02-01'): CommuteLog
    {
        return CommuteLog::for($user->fresh(), $year, CarbonImmutable::parse($today));
    }

    public function test_a_24_hour_shift_is_one_trip_and_a_day_shift_too(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-03-02');
        $this->shift($user, '2026-03-10', 'tag');

        $log = $this->log($user);

        $this->assertSame(2.0, $log->trips());
        $this->assertSame(['2026-03-02', '2026-03-10'], array_keys($log->waysOut));
        $this->assertSame(['2026-03-03', '2026-03-10'], array_keys($log->waysBack));
        $this->assertSame(1.0, $log->months()[3] - 1.0);
        $this->assertSame(['24 h Dienst' => 1, 'Tagesdienst' => 1], $log->byType);
    }

    public function test_standby_at_home_cancelled_and_possible_shifts_do_not_count(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-04-01', 'verfueger_frei');
        $this->shift($user, '2026-04-03', 'verfueger');
        $this->shift($user, '2026-04-07', '24h', Shift::STATUS_CANCELLED);

        // Möglicher Dienst nach Rhythmus, nicht bestätigt.
        $user->rotationRules()->update(['reference_date' => '2026-04-20', 'valid_from' => '2026-04-20']);

        $log = $this->log($user);

        $this->assertSame(1.0, $log->trips());
        $this->assertSame(['2026-04-03'], array_keys($log->waysOut));
    }

    public function test_a_shift_over_new_year_gives_half_a_trip_to_each_year(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-12-31');

        $this->assertSame(0.5, $this->log($user, 2026)->trips());
        $this->assertSame(0.5, $this->log($user, 2027)->trips());
        $this->assertSame(['2027-01-01'], array_keys($this->log($user, 2027)->waysBack));
        $this->assertSame([], $this->log($user, 2027)->byType);
    }

    public function test_back_to_back_shifts_are_one_trip(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-05-04');
        $this->shift($user, '2026-05-05', 'zusatz');

        $log = $this->log($user);

        $this->assertSame(1.0, $log->trips());
        $this->assertSame(['2026-05-06'], array_keys($log->waysBack));
        $this->assertSame(2, array_sum($log->byType));
    }

    public function test_only_what_happened_until_today_counts(): void
    {
        $user = $this->user();
        $this->shift($user, '2026-06-01');
        $this->shift($user, '2026-06-15');
        $this->shift($user, '2026-06-20');

        $log = $this->log($user, 2026, '2026-06-15');

        // Der Dienst vom 15. läuft noch: Hinweg gefahren, Rückweg nicht.
        $this->assertSame(1.5, $log->trips());
        $this->assertTrue($log->isRunning());
    }

    public function test_course_days_are_listed_separately(): void
    {
        $user = $this->user();
        $user->absences()->create(['type' => 'fortbildung', 'starts_on' => '2026-11-16', 'ends_on' => '2026-11-17']);
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-14']);

        $log = $this->log($user);

        $this->assertSame(0.0, $log->trips());
        $this->assertSame(2, $log->courseDays());
        $this->assertCount(1, $log->courses);
    }

    public function test_page_shows_the_count_and_only_own_shifts(): void
    {
        $user = $this->user();
        $other = $this->user();
        $this->shift($user, '2026-03-02');
        $this->shift($other, '2026-03-05');
        $this->shift($other, '2026-03-09');

        $this->get('/fahrten')->assertRedirect('/anmelden');

        $this->actingAs($user)->get('/fahrten?jahr=2026')
            ->assertOk()
            ->assertSee('Arbeitsfahrten')
            ->assertSeeInOrder(['Fahrten zur Arbeit', '1', 'Fahrt mit Hin- und Rückweg']);
    }

    public function test_shift_type_can_be_set_to_no_commute(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->where('key', 'tag')->firstOrFail();
        $this->assertTrue($type->commute);
        $this->assertFalse($user->shiftTypes()->where('key', 'verfueger_frei')->firstOrFail()->commute);

        $this->actingAs($user)->put("/einstellungen/dienstarten/{$type->id}", [
            'name' => $type->name, 'short' => $type->short, 'starts_at' => $type->starts_at,
            'duration_hours' => 8, 'credited_hours' => 8,
        ])->assertRedirect();

        $this->assertFalse($type->fresh()->commute);
    }
}
