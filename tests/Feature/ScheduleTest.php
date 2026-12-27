<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScheduleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workbuddy.defaults.rotation_confirm' => false]);
    }

    private function user(string $firstShift = '2026-03-01'): User
    {
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse($firstShift));

        return $user;
    }

    private function activeDates(User $user, string $from, string $to): array
    {
        return array_map(
            fn ($shift) => $shift->date->format('Y-m-d'),
            Schedule::for($user)->activeShifts(CarbonImmutable::parse($from), CarbonImmutable::parse($to)),
        );
    }

    public function test_rotation_fills_every_second_day_from_the_reference_date(): void
    {
        $user = $this->user();

        $this->assertSame(
            ['2026-03-01', '2026-03-03', '2026-03-05', '2026-03-07'],
            $this->activeDates($user, '2026-03-01', '2026-03-07'),
        );
    }

    public function test_rule_does_not_apply_before_its_valid_from_date(): void
    {
        $user = $this->user();

        $this->assertSame([], $this->activeDates($user, '2026-02-20', '2026-02-28'));
    }

    public function test_reference_date_may_lie_after_the_shown_days(): void
    {
        $user = $this->user();
        $user->rotationRules()->first()->update(['valid_from' => '2026-01-01']);

        // Rückwärts gerechnet bleibt der Rhythmus erhalten.
        $this->assertSame(['2026-02-25', '2026-02-27'], $this->activeDates($user, '2026-02-25', '2026-02-28'));
    }

    public function test_newer_rule_replaces_the_older_one_from_its_start(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->first();

        $user->rotationRules()->create([
            'name' => 'Andere Wachabteilung',
            'pattern' => [$type->id, null, null],
            'reference_date' => '2026-03-10',
            'valid_from' => '2026-03-10',
            'confirm_required' => false,
        ]);

        $this->assertSame(
            ['2026-03-07', '2026-03-09', '2026-03-10', '2026-03-13', '2026-03-16'],
            $this->activeDates($user, '2026-03-07', '2026-03-16'),
        );
    }

    public function test_twenty_four_hour_shift_ends_at_the_same_wall_clock_time_on_dst_change(): void
    {
        // In der Nacht zum 29.03.2026 wird die Uhr vorgestellt.
        $user = $this->user('2026-03-28');
        $shift = Schedule::for($user)->day(CarbonImmutable::parse('2026-03-28'))->shifts[0];

        $this->assertSame('2026-03-28 07:30', $shift->startsAt->format('Y-m-d H:i'));
        $this->assertSame('2026-03-29 07:30', $shift->endsAt->format('Y-m-d H:i'));
        $this->assertSame(1440, $shift->minutes());
        $this->assertSame(960, $shift->credited());
    }

    public function test_cancelled_rule_day_is_not_an_active_shift(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->first();

        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => '2026-03-03',
            'starts_at' => '2026-03-03 07:00:00',
            'ends_at' => '2026-03-04 07:00:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_RULE,
            'status' => Shift::STATUS_CANCELLED,
        ]);

        $this->assertSame(['2026-03-01', '2026-03-05'], $this->activeDates($user, '2026-03-01', '2026-03-05'));
    }

    public function test_manual_shift_is_added_next_to_the_rotation(): void
    {
        $user = $this->user();
        $split = $user->shiftTypes()->where('name', 'Splitdienst')->first();

        $user->shifts()->create([
            'shift_type_id' => $split->id,
            'date' => '2026-03-02',
            'starts_at' => '2026-03-02 07:00:00',
            'ends_at' => '2026-03-02 19:00:00',
            'credited_minutes' => 690,
            'origin' => Shift::ORIGIN_MANUAL,
        ]);

        $day = Schedule::for($user)->day(CarbonImmutable::parse('2026-03-02'));

        $this->assertCount(1, $day->activeShifts());
        $this->assertTrue($day->hasManualShift());
        $this->assertSame(720, $day->shifts[0]->minutes());
        $this->assertSame(690, $day->shifts[0]->credited());
    }

    public function test_absence_covers_rule_shifts_but_keeps_manual_ones(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->first();

        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-03', 'ends_on' => '2026-03-06']);
        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => '2026-03-04',
            'starts_at' => '2026-03-04 07:00:00',
            'ends_at' => '2026-03-05 07:00:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_MANUAL,
        ]);

        $this->assertSame(['2026-03-01', '2026-03-04', '2026-03-07'], $this->activeDates($user, '2026-03-01', '2026-03-07'));
    }

    public function test_upcoming_includes_a_shift_that_started_yesterday_and_still_runs(): void
    {
        $user = $this->user();

        $upcoming = Schedule::for($user)->upcoming(CarbonImmutable::parse('2026-03-02 05:00'), 2);

        $this->assertSame(['2026-03-01', '2026-03-03'], array_map(fn ($s) => $s->date->format('Y-m-d'), $upcoming));
    }

    public function test_schedules_of_two_users_stay_separate(): void
    {
        $first = $this->user('2026-03-01');
        $second = $this->user('2026-03-02');

        $this->assertSame(['2026-03-01', '2026-03-03'], $this->activeDates($first, '2026-03-01', '2026-03-03'));
        $this->assertSame(['2026-03-02'], $this->activeDates($second, '2026-03-01', '2026-03-03'));
    }
}
