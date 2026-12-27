<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\Absence;
use App\Models\FreeWish;
use App\Models\User;
use App\Planning\WishMonth;
use App\Planning\WishStats;
use App\Regulations\Rulebook;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FreeWishTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['workbuddy.defaults.rotation_pattern' => ['24h', null, '24h', null, null, null]]);

        $this->user = User::factory()->create();
        (new SetUpNewUser)($this->user, CarbonImmutable::parse('2026-01-05'));
    }

    private function day(string $date): CarbonImmutable
    {
        return CarbonImmutable::parse($date);
    }

    public function test_planning_month_follows_the_deadline(): void
    {
        $rules = Rulebook::for($this->user);

        // Abgabe zum Ersten des Vormonats: Am 27.12. ist der Februar dran, am 1.1. noch immer.
        $this->assertSame('2027-02', WishMonth::planningMonth($rules, $this->day('2026-12-27'))->format('Y-m'));
        $this->assertSame('2027-02', WishMonth::planningMonth($rules, $this->day('2027-01-01'))->format('Y-m'));
        $this->assertSame('2027-03', WishMonth::planningMonth($rules, $this->day('2027-01-02'))->format('Y-m'));

        $month = WishMonth::for($this->user, $this->day('2027-02-01'), $this->day('2026-12-27'));
        $this->assertSame('2027-01-01', $month->deadline()->format('Y-m-d'));
        $this->assertSame(5, $month->daysLeft());
    }

    public function test_wish_is_created_changed_submitted_and_decided(): void
    {
        $this->actingAs($this->user);

        $this->post('/wuensche', ['date' => '2026-03-06', 'kind' => 'fw1'])->assertRedirect(route('wishes.index', ['monat' => '2026-03']));
        $this->post('/wuensche', ['date' => '2026-03-14', 'kind' => 'fw2', 'note' => 'Geburtstag']);

        // Ein zweiter Wunsch am selben Tag ändert nur die Art.
        $this->post('/wuensche', ['date' => '2026-03-06', 'kind' => 'fw2']);
        $this->assertSame(2, $this->user->freeWishes()->count());
        $this->assertSame('fw2', $this->user->freeWishes()->whereDate('date', '2026-03-06')->sole()->kind);

        $this->post('/wuensche/einreichen', ['month' => '2026-03']);
        $this->assertSame(2, $this->user->freeWishes()->where('status', Absence::STATUS_SUBMITTED)->count());

        $wish = $this->user->freeWishes()->whereDate('date', '2026-03-14')->sole();
        $this->put("/wuensche/{$wish->id}", ['status' => 'abgelehnt']);
        $this->assertSame('abgelehnt', $wish->fresh()->status);
        $this->assertSame('Geburtstag', $wish->fresh()->note);

        $month = WishMonth::for($this->user->fresh(), $this->day('2026-03-01'), $this->day('2026-01-10'));
        // Der abgelehnte Wunsch verbraucht nichts mehr.
        $this->assertSame(1, $month->used('fw2'));
        $this->assertSame(0, $month->used('fw1'));

        $this->delete("/wuensche/{$wish->id}");
        $this->assertSame(1, $this->user->freeWishes()->count());
    }

    public function test_bu_days_on_plan_shifts_reduce_wish_one(): void
    {
        $this->user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-04', 'ends_on' => '2026-03-17']);
        $this->user->absences()->create(['type' => 'bu', 'starts_on' => '2026-03-18', 'ends_on' => '2026-03-20']);

        $month = WishMonth::for($this->user->fresh(), $this->day('2026-03-01'), $this->day('2026-01-10'));

        $this->assertCount(2, $month->blockedByBu);
        $this->assertSame(0, $month->limit('fw1'));
        $this->assertSame(3, $month->limit('fw2'));
    }

    public function test_page_lists_plan_days_and_weekend_hint(): void
    {
        // Im März 2026 liegen der 8. und der 14. am Wochenende.
        $this->actingAs($this->user)
            ->get('/wuensche?monat=2026-03')
            ->assertOk()
            ->assertSee('März 2026')
            ->assertSee('bis So, 1. Februar')
            ->assertSee('laut Jahresplan am Wochenende ohne Wunsch')
            ->assertSee('Freiwunsch 1 am 6. März');

        $this->actingAs($this->user)->get('/wuensche')->assertOk();
    }

    public function test_statistics_count_decided_wishes(): void
    {
        foreach ([['2026-03-06', 'fw1', 'genehmigt'], ['2026-03-08', 'fw1', 'abgelehnt'], ['2026-03-14', 'fw2', 'genehmigt'], ['2026-04-01', 'fw2', 'eingereicht']] as [$date, $kind, $status]) {
            $this->user->freeWishes()->create(['date' => $date, 'kind' => $kind, 'status' => $status]);
        }

        $stats = WishStats::for($this->user, 2026);

        $this->assertSame(['total' => 4, 'approved' => 2, 'rejected' => 1, 'open' => 1, 'rate' => 67], $stats->summary());
        $this->assertSame(50, $stats->byKind()['Freiwunsch 1']['rate']);
        $this->assertSame(100, $stats->byKind()['Freiwunsch 2']['rate']);
        // 8.3. Sonntag abgelehnt, 14.3. Samstag genehmigt.
        $this->assertSame(50, $stats->weekends()['rate']);
        $this->assertSame([3, 4], array_keys($stats->byMonth()));

        $this->actingAs($this->user)->get('/wuensche?monat=2026-03')->assertOk()->assertSee('Auswertung 2026')->assertSee('67 %');
    }

    public function test_wishes_of_other_users_are_out_of_reach(): void
    {
        $other = User::factory()->create();
        $wish = $other->freeWishes()->create(['date' => '2026-03-06', 'kind' => 'fw1']);

        $this->actingAs($this->user)->put("/wuensche/{$wish->id}", ['status' => 'genehmigt'])->assertNotFound();
        $this->actingAs($this->user)->delete("/wuensche/{$wish->id}")->assertNotFound();
        $this->assertSame(Absence::STATUS_PLANNED, FreeWish::find($wish->id)->status);
    }
}
