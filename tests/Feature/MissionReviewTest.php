<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\Mission;
use App\Models\User;
use App\Review\MissionYear;
use App\Timesheet\Check;
use App\Timesheet\Finding;
use App\Timesheet\MissionLog;
use App\Timesheet\MissionTimes;
use App\Timesheet\Reader;
use App\Timesheet\Statement;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TimesheetPdf;
use Tests\TestCase;

class MissionReviewTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse('2030-01-01'));

        return $user;
    }

    /**
     * Erfundener Nachweis für Mai 2026 mit drei Diensten.
     *
     * @param  list<array<string, mixed>>  $second  Unterzeilen des Dienstes am 3. Mai
     */
    private function may(array $second = [], string $secondOut = '07:15', ?string $provisionalFrom = null, ?float $overtime = null): string
    {
        return TimesheetPdf::make('2026-05-01', '2026-05-06', [
            ['day' => 1, 'text' => 'anwesend', 'from' => '07:10', 'to' => '07:15', 'actual' => 16.08, 'flex' => 0.08, 'credit' => 16.0, 'plan' => 'W24'],
            ['text' => 'EINSATZ', 'from' => '09:10', 'to' => '10:40'],
            ['text' => 'EINSATZ', 'from' => '23:50', 'to' => '00:00'],
            ['text' => 'EINSATZ', 'from' => '00:00', 'to' => '00:40'],
            ['text' => 'NACHBESPR', 'from' => '00:40', 'to' => '01:00'],
            ['text' => 'EINSATZ', 'from' => '03:05', 'to' => '03:35'],
            ['day' => 2, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 3, 'text' => 'anwesend', 'from' => '07:10', 'to' => $secondOut, 'actual' => 16.08, 'flex' => 0.08, 'credit' => 16.0, 'overtime' => $overtime, 'plan' => 'W24'],
            ...$second,
            ['day' => 4, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 5, 'text' => 'anwesend', 'from' => '07:30', 'to' => '16:15', 'actual' => 8.0, 'credit' => 8.0, 'plan' => 'WTAG'],
            ['text' => 'EINSATZ', 'from' => '10:00', 'to' => '10:45'],
            ['day' => 6, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
        ], ['credit' => 40.0], [], [], $provisionalFrom);
    }

    private function statement(string $pdf): Statement
    {
        return (new Reader)->read($pdf);
    }

    private function upload(User $user, string $pdf)
    {
        return $this->actingAs($user)->post('/nachweise', ['files' => [UploadedFile::fake()->createWithContent('Nachweis.pdf', $pdf)]]);
    }

    /** @return list<string> */
    private function spans(User $user, string $kind = Mission::KIND_MISSION): array
    {
        return $user->missions()->where('kind', $kind)->orderBy('starts_at')->get()
            ->map(fn (Mission $mission) => $mission->date->format('d.').' '.$mission->starts_at->format('d. H:i').' bis '.$mission->ends_at->format('d. H:i'))
            ->all();
    }

    public function test_missions_get_real_times_also_across_midnight(): void
    {
        $user = $this->user();
        MissionLog::sync($user, $this->statement($this->may()));

        // Alles gehört zum Dienst, der am 1. begann; nach Mitternacht liegt es am 2.
        $this->assertSame([
            '01. 01. 09:10 bis 01. 10:40',
            '01. 01. 23:50 bis 02. 00:40',
            '01. 02. 03:05 bis 02. 03:35',
            '05. 05. 10:00 bis 05. 10:45',
        ], $this->spans($user));
        $this->assertSame(['01. 02. 00:40 bis 02. 01:00'], $this->spans($user, Mission::KIND_DEBRIEF));
    }

    public function test_the_review_counts_missions_duration_and_nights_per_month_and_year(): void
    {
        $user = $this->user();
        MissionLog::sync($user, $this->statement($this->may()));

        $review = MissionYear::for($user, 2026);

        $this->assertSame(4, $review->count());
        $this->assertSame(90 + 50 + 30 + 45, $review->minutes());
        // Nachts: Beginn 23:50 und 03:05.
        $this->assertSame(2, $review->nightCount());
        $this->assertSame(2, $review->shiftsWithMissions());
        $this->assertSame(90, $review->longest()->minutes());
        $this->assertSame(1, $review->debriefs->count());

        $months = $review->months();
        $this->assertSame([4, 215, 2], [$months[5]['count'], $months[5]['minutes'], $months[5]['night']]);
        $this->assertSame(0, $months[4]['count']);
        $this->assertSame(0, MissionYear::for($user, 2025)->count());
    }

    public function test_uploading_fills_the_review_and_a_second_upload_keeps_own_entries(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $this->upload($user, $this->may());
        $this->assertSame(5, $user->missions()->count());

        $night = $user->missions()->whereDate('starts_at', '2026-05-02')->where('kind', Mission::KIND_MISSION)->orderBy('starts_at')->firstOrFail();

        $this->put("/rueckblick/einsaetze/{$night->id}", ['vehicle' => 'HLF 1', 'role' => 'Maschinist', 'note' => 'Brandmeldeanlage'])
            ->assertRedirect("/rueckblick?jahr=2026#einsatz-{$night->id}");

        // Derselbe Monat noch einmal: nichts doppelt, Einträge bleiben.
        $this->upload($user, $this->may());
        $this->assertSame(5, $user->missions()->count());
        $this->assertSame(['HLF 1', 'Maschinist', 'Brandmeldeanlage'], [$night->fresh()->vehicle, $night->fresh()->role, $night->fresh()->note]);

        $this->get('/rueckblick?jahr=2026')
            ->assertOk()
            ->assertSee('Einsätze 2026')
            ->assertSee('HLF 1')
            ->assertSee('Maschinist')
            ->assertSee('Brandmeldeanlage')
            ->assertSee('Nachbesprechung')
            ->assertSee('2 nachts');

        $this->assertSame(['HLF 1' => 1], MissionYear::for($user, 2026)->frequency('vehicle'));
        $this->assertSame(3, MissionYear::for($user, 2026)->incomplete());
    }

    public function test_a_corrected_statement_moves_times_and_drops_only_untouched_missions(): void
    {
        $user = $this->user();
        MissionLog::sync($user, $this->statement($this->may([
            ['text' => 'EINSATZ', 'from' => '12:00', 'to' => '12:30'],
            ['text' => 'EINSATZ', 'from' => '15:00', 'to' => '15:30'],
        ])));

        $noon = $user->missions()->whereDate('date', '2026-05-03')->orderBy('starts_at')->firstOrFail();
        $noon->update(['vehicle' => 'DLK']);

        // Die Zeitwirtschaft korrigiert: nur noch ein Einsatz, zu anderer Zeit.
        MissionLog::sync($user, $this->statement($this->may([['text' => 'EINSATZ', 'from' => '12:10', 'to' => '12:45']])));

        $left = $user->missions()->whereDate('date', '2026-05-03')->get();
        $this->assertCount(1, $left);
        $this->assertSame([$noon->id, 'DLK', '12:10', '12:45'], [$left[0]->id, $left[0]->vehicle, $left[0]->starts_at->format('H:i'), $left[0]->ends_at->format('H:i')]);

        // Fällt der Einsatz ganz weg, bleibt er wegen des Eintrags trotzdem stehen.
        MissionLog::sync($user, $this->statement($this->may()));
        $this->assertSame(1, $user->missions()->whereDate('date', '2026-05-03')->count());
    }

    public function test_provisional_days_are_left_out(): void
    {
        $user = $this->user();
        MissionLog::sync($user, $this->statement($this->may(provisionalFrom: '2026-05-04')));

        $this->assertSame(0, $user->missions()->whereDate('date', '2026-05-05')->count());
        $this->assertSame(4, $user->missions()->count());
    }

    public function test_a_shift_ending_late_because_of_a_mission_gets_a_hint(): void
    {
        $user = $this->user();
        // Einsatz am Morgen nach dem Dienst bis 07:55, ausgestempelt 08:02; der Dienstwechsel ist 07:30.
        $statement = $this->statement($this->may([['text' => 'EINSATZ', 'from' => '07:20', 'to' => '07:55']], '08:02'));
        $day = $statement->days['2026-05-03'];

        $late = MissionTimes::lateEnd($day, MissionTimes::shiftChange($user));
        $this->assertSame(['2026-05-04 07:30', '2026-05-04 08:02', 32, null], [$late['regular']->format('Y-m-d H:i'), $late['until']->format('Y-m-d H:i'), $late['minutes'], $late['overtime']]);

        // Zwischen Dienstbeginn und spätem Ende ist die Uhrzeit nicht eindeutig: Sie gilt für den Folgetag.
        MissionLog::sync($user, $statement);
        $this->assertSame('2026-05-04 07:20', $user->missions()->whereDate('date', '2026-05-03')->firstOrFail()->starts_at->format('Y-m-d H:i'));

        $check = Check::run($user, $statement);
        $notes = array_values(array_filter($check->days['2026-05-03']->issues, fn (Finding $finding) => $finding->level === Finding::NOTE));
        $this->assertCount(1, $notes);
        $this->assertStringContainsString('erst um 08:02 Uhr statt um 07:30 Uhr, also 32 Minuten später', $notes[0]->text);
        $this->assertStringContainsString('Mehrarbeit beantragen', $notes[0]->text);
        $this->assertStringContainsString('keine Überstunden', $notes[0]->text);

        // Ein Dienst mit Einsätzen, der pünktlich endet, bekommt keinen Hinweis.
        $this->assertNull(MissionTimes::lateEnd($statement->days['2026-05-01'], '07:30'));
        $this->assertSame([], array_filter($check->days['2026-05-01']->issues, fn (Finding $finding) => $finding->level === Finding::NOTE));
    }

    public function test_the_hint_names_overtime_the_statement_already_shows_and_appears_in_the_review(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $this->upload($user, $this->may([['text' => 'EINSATZ', 'from' => '06:50', 'to' => '07:45'], ['text' => 'NACHBESPR', 'from' => '07:45', 'to' => '08:10']], '08:12', overtime: 0.7));

        $review = MissionYear::for($user, 2026);
        $this->assertCount(1, $review->lateEnds);
        $this->assertSame(42, $review->lateEnds[0]['minutes']);
        $this->assertStringContainsString('0,70', $review->lateEnds[0]['text']);

        $this->get('/rueckblick?jahr=2026')->assertOk()->assertSee('Verspätetes Dienstende')->assertSee('Mehrarbeit beantragen');
        $this->get('/nachweise/'.$user->timesheets()->firstOrFail()->id)->assertOk()->assertSee('Mehrarbeit beantragen');
    }

    public function test_late_stamping_without_a_mission_is_no_late_end(): void
    {
        $statement = $this->statement($this->may([['text' => 'EINSATZ', 'from' => '14:00', 'to' => '14:30']], '07:50'));

        $this->assertNull(MissionTimes::lateEnd($statement->days['2026-05-03'], '07:30'));
    }

    public function test_missions_belong_to_their_user(): void
    {
        $user = $this->user();
        $other = $this->user();
        MissionLog::sync($user, $this->statement($this->may()));
        $mission = $user->missions()->firstOrFail();

        $this->actingAs($other)->put("/rueckblick/einsaetze/{$mission->id}", ['vehicle' => 'fremd'])->assertNotFound();
        $this->assertNull($mission->fresh()->vehicle);
        $this->actingAs($other)->get('/rueckblick?jahr=2026')->assertOk()->assertSee('Noch nichts auszuwerten');

        $this->actingAs($user)->put("/rueckblick/einsaetze/{$mission->id}", ['vehicle' => str_repeat('x', 61)])->assertSessionHasErrors('vehicle');
    }
}
