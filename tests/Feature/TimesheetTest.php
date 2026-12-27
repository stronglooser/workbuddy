<?php

namespace Tests\Feature;

use App\Account\CommuteLog;
use App\Actions\SetUpNewUser;
use App\Models\Absence;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use App\Schedule\WallClock;
use App\Timesheet\Adoption;
use App\Timesheet\Check;
use App\Timesheet\Finding;
use App\Timesheet\Reader;
use App\Timesheet\Statement;
use App\Timesheet\UnreadableTimesheet;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TimesheetPdf;
use Tests\TestCase;

class TimesheetTest extends TestCase
{
    use RefreshDatabase;

    private const ACCOUNTS = ['Jahresarbeitszeitkonto', 'Schichten Über-/Unterdeckung', 'Gleitzeit', 'Urlaubsschicht (Rest)'];

    private function user(): User
    {
        $user = User::factory()->create();
        // Rhythmus beginnt weit nach den Testtagen: Es zählen nur die eingetragenen Dienste.
        (new SetUpNewUser)($user, CarbonImmutable::parse('2030-01-01'));

        return $user;
    }

    /** Erfundener Nachweis für März 2026: 2 Dienste, 1 Verfüger, Urlaub mit BU-Tag, Krankheit, Freiwunsch. */
    private function march(array $change = [], array $sums = [], array $current = []): string
    {
        $rows = [
            ['day' => 1, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 2, 'text' => 'anwesend', 'from' => '07:10', 'to' => '07:15', 'actual' => 16.08, 'flex' => 0.08, 'credit' => 16.0, 'night' => 4.5, 'plan' => 'W24'],
            ['text' => 'EINSATZ', 'from' => '23:35', 'to' => '00:03'],
            ['text' => 'EINSATZ', 'from' => '01:20', 'to' => '01:41'],
            ['day' => 3, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 4, 'text' => 'Vfü pass.', 'credit' => 2.0, 'plan' => 'WVPA'],
            ['day' => 5, 'text' => 'AF Freiwunsch 2', 'plan' => 'RUH2'],
            ['day' => 6, 'text' => 'anwesend', 'from' => '06:53', 'to' => '07:25', 'actual' => 16.42, 'flex' => 0.25, 'credit' => 16.0, 'night' => 4.5, 'plan' => 'W24'],
            ['day' => 7, 'text' => 'Ruhe an Urlaub', 'plan' => 'BU'],
            ['day' => 8, 'text' => 'Urlaub', 'from' => '15:30', 'to' => '07:30', 'actual' => 16.0, 'credit' => 16.0, 'vacation' => 1.0, 'plan' => 'W24'],
            ['day' => 9, 'text' => 'Urlaub', 'from' => '00:00', 'to' => '00:00', 'plan' => 'RUHE'],
            ['day' => 10, 'text' => 'Urlaub', 'from' => '15:30', 'to' => '07:30', 'actual' => 16.0, 'credit' => 16.0, 'vacation' => 1.0, 'plan' => 'W24'],
            ['day' => 11, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 12, 'text' => 'Krank mit Attest', 'from' => '07:30', 'to' => '16:15', 'actual' => 8.0, 'credit' => 8.0, 'plan' => 'WTAG'],
            ['day' => 13, 'text' => 'Krank mit Attest', 'from' => '07:30', 'to' => '16:15', 'actual' => 8.0, 'credit' => 8.0, 'plan' => 'WTAG'],
            ['day' => 14, 'text' => 'anwesend', 'from' => '07:05', 'to' => '15:18', 'actual' => 6.97, 'flex' => 0.25, 'credit' => 6.55, 'plan' => 'WS24'],
        ];

        foreach ($change as $index => $values) {
            $rows[$index] = $values + $rows[$index];
        }

        return TimesheetPdf::make(
            '2026-03-01',
            '2026-03-14',
            $rows,
            $sums + ['flex' => 0.58, 'credit' => 88.55, 'vacation' => 2.0, 'night' => 9.0],
            ['Gleitzeit' => 10.0, 'Urlaubsschicht (Rest)' => 14.0],
            $current + ['Jahresarbeitszeitkonto' => 1500.0, 'Schichten Über-/Unterdeckung' => 93.75, 'Gleitzeit' => 10.58, 'Urlaubsschicht (Rest)' => 12.0],
        );
    }

    private function statement(?string $pdf = null): Statement
    {
        return (new Reader)->read($pdf ?? $this->march());
    }

    private function upload(User $user, string $pdf, string $name = 'Nachweis.pdf')
    {
        return $this->actingAs($user)->post('/nachweise', ['files' => [UploadedFile::fake()->createWithContent($name, $pdf)]]);
    }

    private function titles(array $findings): array
    {
        $levels = [];

        foreach ($findings as $finding) {
            $levels[$finding->title] = $finding->level;
        }

        return $levels;
    }

    public function test_reader_finds_days_times_sums_and_accounts_but_no_personal_data(): void
    {
        $statement = $this->statement();

        $this->assertSame('2026-03-01', $statement->from->format('Y-m-d'));
        $this->assertSame('2026-03-14', $statement->to->format('Y-m-d'));
        $this->assertSame('2026-03-14', $statement->asOf->format('Y-m-d'));
        $this->assertCount(14, $statement->days);

        $second = $statement->days['2026-03-02'];
        $this->assertSame(['anwesend', '07:10', '07:15', 'W24'], [$second->text, $second->from, $second->to, $second->plan]);
        $this->assertSame(['actual' => 16.08, 'flex' => 0.08, 'credit' => 16.0, 'night' => 4.5], $second->values);
        $this->assertSame([['23:35', '00:03'], ['01:20', '01:41']], $second->missions);

        // Die zweite Seite liegt zuerst in der Datei und gehört trotzdem ans Ende.
        $this->assertSame('WS24', $statement->days['2026-03-14']->plan);
        $this->assertSame(6.55, $statement->days['2026-03-14']->value('credit'));

        $this->assertSame(['flex' => 0.58, 'credit' => 88.55, 'vacation' => 2.0, 'night' => 9.0], $statement->sums);
        $this->assertSame(1500.0, $statement->balance('Jahresarbeitszeitkonto'));
        $this->assertSame(10.0, $statement->previousBalance('Gleitzeit'));
        $this->assertSame(12.0, $statement->balance('Urlaubsschicht (Rest)'));

        $stored = json_encode($statement->toArray(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('Musterfrau', $stored);
        $this->assertStringNotContainsString('00001234', $stored);
    }

    public function test_reader_rejects_other_pdfs(): void
    {
        $this->expectException(UnreadableTimesheet::class);

        (new Reader)->read("%PDF-1.6\n1 0 obj\n<<>>stream\nBT\n/F1 1 Tf\n10 0 0 10 40 500 Tm\n(Rechnung)Tj\nET\nendstream\nendobj\n");
    }

    public function test_a_correct_statement_passes_the_arithmetic_checks(): void
    {
        $check = Check::run($this->user(), $this->statement());
        $levels = $this->titles($check->findings);

        $this->assertSame(Finding::OK, $levels['Summen']);
        $this->assertSame(Finding::OK, $levels['Urlaub']);
        $this->assertSame(Finding::OK, $levels['Gleitzeitkonto']);
        // Ohne Vormonat lässt sich der Kontostand nicht nachrechnen.
        $this->assertSame(Finding::NOTE, $levels['Jahresarbeitszeitkonto']);
        $this->assertArrayNotHasKey('Schichten Über-/Unterdeckung', $levels);

        // Früh gekommen: Vor 07:00 Uhr zählt nicht, die Gleitzeit ist bei 15 Minuten gedeckelt.
        foreach ($check->days['2026-03-06']->issues as $issue) {
            $this->assertStringNotContainsString('Stempelzeiten', $issue->text);
        }
    }

    public function test_wrong_sums_flex_time_and_vacation_count_are_reported(): void
    {
        $pdf = $this->march(
            [1 => ['flex' => 0.5], 9 => ['vacation' => null]],
            ['credit' => 90.0, 'flex' => 1.0, 'vacation' => 1.0],
        );
        $check = Check::run($this->user(), $this->statement($pdf));
        $findings = collect($check->findings)->keyBy('title');

        $this->assertSame(Finding::DEVIATION, $findings['Summen']->level);
        $this->assertStringContainsString('JAZK-Stunden: Summe im Nachweis 90,00, die Tage ergeben 88,55', $findings['Summen']->text);

        // Zwei Urlaubstage mit Schicht, in der Spalte steht nur einer; der Resturlaub sinkt um zwei.
        $this->assertSame(Finding::DEVIATION, $findings['Urlaub']->level);
        $this->assertStringContainsString('An 2 Urlaubstagen', $findings['Urlaub']->text);
        $this->assertStringContainsString('das passt zu 2 Schichten', $findings['Urlaub']->text);

        $texts = array_map(fn (Finding $issue) => $issue->text, $check->days['2026-03-02']->issues);
        $this->assertContains("Gleitzeit im Nachweis 0,50\u{a0}h, aus den Stempelzeiten ergeben sich 0,08\u{a0}h.", $texts);
    }

    public function test_account_balance_is_checked_against_the_previous_month(): void
    {
        $user = $this->user();
        $february = TimesheetPdf::make('2026-02-01', '2026-02-28', [['day' => 1, 'text' => 'Ruhetag', 'plan' => 'RUHE']], [], [], ['Jahresarbeitszeitkonto' => 1588.55]);

        $ok = Check::run($user, $this->statement(), $this->statement($february));
        $this->assertSame(Finding::OK, $this->titles($ok->findings)['Jahresarbeitszeitkonto']);

        $wrong = Check::run($user, $this->statement($this->march([], [], ['Jahresarbeitszeitkonto' => 1484.0, 'Schichten Über-/Unterdeckung' => 90.0])), $this->statement($february));
        $levels = $this->titles($wrong->findings);
        $this->assertSame(Finding::DEVIATION, $levels['Jahresarbeitszeitkonto']);
        $this->assertSame(Finding::DEVIATION, $levels['Schichten Über-/Unterdeckung']);
    }

    public function test_days_are_compared_with_shifts_and_absences_in_the_app(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->where('key', '24h')->firstOrFail();

        // Der Dienst am 2. steht in der App, der am 6. fehlt, am 11. steht einer zu viel.
        foreach (['2026-03-02', '2026-03-11'] as $date) {
            [$start, $end] = WallClock::span(CarbonImmutable::parse($date), $type->starts_at, $type->duration_minutes);
            $user->shifts()->create(['shift_type_id' => $type->id, 'date' => $date, 'starts_at' => $start, 'ends_at' => $end, 'credited_minutes' => 960, 'origin' => Shift::ORIGIN_MANUAL, 'status' => Shift::STATUS_PLANNED]);
        }

        // Urlaub steht richtig in der App, Krankheit gar nicht.
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-08', 'ends_on' => '2026-03-10', 'units' => 2]);

        $check = Check::run($user->fresh(), $this->statement());
        $issues = fn (string $date) => array_map(fn (Finding $issue) => $issue->text, $check->days[$date]->issues);

        $this->assertSame([], $issues('2026-03-02'));
        $this->assertSame('ok', $check->days['2026-03-08']->status());
        $this->assertSame('ok', $check->days['2026-03-10']->status());

        $this->assertContains('Laut Nachweis war Dienst. In der App ist keiner eingetragen.', $issues('2026-03-06'));
        $this->assertContains("Angerechnet laut Nachweis 16,00\u{a0}h, in der App 0,00\u{a0}h.", $issues('2026-03-06'));
        $this->assertContains('In der App steht ein Dienst (24 h Dienst), im Nachweis steht „Ruhetag“.', $issues('2026-03-11'));

        // Tage am Stück werden einmal gemeldet.
        $this->assertContains('Im Nachweis steht Krank bis 13.3., in der App nicht.', $issues('2026-03-12'));
        $this->assertSame([], $issues('2026-03-13'));
        $this->assertContains('Im Nachweis steht BU-Tag, in der App nicht.', $issues('2026-03-07'));

        // Ein fehlender Freiwunsch ist nur ein Hinweis.
        $this->assertSame(Finding::NOTE, $check->days['2026-03-05']->status());
    }

    public function test_adopting_creates_what_is_missing_and_then_everything_matches(): void
    {
        $user = $this->user();
        $statement = $this->statement();
        $adoption = Adoption::for($user, $statement);
        $keys = array_map(fn ($proposal) => $proposal->key, $adoption->proposals());

        $this->assertSame([
            'dienst-2026-03-02', 'dienst-2026-03-04', 'wunsch-2026-03-05', 'dienst-2026-03-06', 'abwesenheit-2026-03-07',
            'abwesenheit-2026-03-08', 'abwesenheit-2026-03-12', 'dienst-2026-03-14',
        ], $keys);

        $this->assertSame(['created' => 8, 'changed' => 0], $adoption->apply($keys));

        $shift = $user->shifts()->whereDate('date', '2026-03-02')->firstOrFail();
        $this->assertSame('2026-03-02 07:10', $shift->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-03-03 07:15', $shift->ends_at->format('Y-m-d H:i'));
        $this->assertSame(960, $shift->credited_minutes);
        $this->assertSame(Shift::STATUS_WORKED, $shift->status);
        $this->assertSame('Einsätze 23:35 bis 00:03, 01:20 bis 01:41', $shift->note);

        $split = $user->shifts()->whereDate('date', '2026-03-14')->firstOrFail();
        $this->assertSame('split', $split->shiftType->key);
        $this->assertSame('15:18', $split->ends_at->format('H:i'));
        $this->assertSame(393, $split->credited_minutes);

        $this->assertSame('verfueger_frei', $user->shifts()->whereDate('date', '2026-03-04')->firstOrFail()->shiftType->key);

        $vacation = $user->absences()->where('type', 'urlaub')->firstOrFail();
        $this->assertSame(['2026-03-08', '2026-03-10', 2], [$vacation->starts_on->format('Y-m-d'), $vacation->ends_on->format('Y-m-d'), $vacation->units]);
        // Zwei Tagesdienste zu 8 Stunden zählen zusammen wie eine Schicht.
        $this->assertSame(1, $user->absences()->where('type', 'krank')->firstOrFail()->units);
        $this->assertSame(1, $user->absences()->where('type', 'bu')->count());

        $wish = $user->freeWishes()->firstOrFail();
        $this->assertSame(['fw2', Absence::STATUS_APPROVED], [$wish->kind, $wish->status]);

        // Zweiter Durchlauf: nichts mehr offen, nichts doppelt, und die Prüfung findet keine Abweichung.
        $this->assertSame([], Adoption::for($user->fresh(), $statement)->proposals());
        $check = Check::run($user->fresh(), $statement);
        $this->assertSame(0, $check->deviationCount());
        $this->assertSame($check->statementMinutes(), $check->appMinutes());
    }

    public function test_existing_shifts_are_only_changed_when_selected(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->where('key', '24h')->firstOrFail();
        [$start, $end] = WallClock::span(CarbonImmutable::parse('2026-03-02'), $type->starts_at, $type->duration_minutes);
        $shift = $user->shifts()->create(['shift_type_id' => $type->id, 'date' => '2026-03-02', 'starts_at' => $start, 'ends_at' => $end, 'credited_minutes' => 960, 'origin' => Shift::ORIGIN_MANUAL, 'status' => Shift::STATUS_PLANNED, 'note' => 'HLF']);

        $adoption = Adoption::for($user, $this->statement());
        $proposal = collect($adoption->proposals())->firstWhere('key', 'dienst-2026-03-02');
        $this->assertTrue($proposal->changes);

        $adoption->apply(['dienst-2026-03-06']);
        $this->assertSame('07:30', $shift->fresh()->starts_at->format('H:i'));

        $this->assertSame(['created' => 0, 'changed' => 1], Adoption::for($user, $this->statement())->apply(['dienst-2026-03-02']));
        $this->assertSame('07:10', $shift->fresh()->starts_at->format('H:i'));
        $this->assertSame('HLF Einsätze 23:35 bis 00:03, 01:20 bis 01:41', $shift->fresh()->note);
        $this->assertSame(1, $user->shifts()->whereDate('date', '2026-03-02')->count());
    }

    public function test_provisional_and_open_days_are_neither_deviations_nor_adopted(): void
    {
        $pdf = TimesheetPdf::make('2026-04-01', '2026-04-03', [
            ['day' => 1, 'text' => 'anwesend', 'from' => '07:00', 'to' => '07:00', 'actual' => 16.0, 'credit' => 16.0, 'plan' => 'W24'],
            ['day' => 2, 'text' => 'Krank mit Attest', 'from' => '15:30', 'to' => '07:30', 'actual' => 16.0, 'credit' => 16.0, 'plan' => 'W24'],
            ['day' => 3, 'text' => 'anwesend', 'from' => '06:55', 'to' => '00:00', 'plan' => 'W24'],
        ], ['credit' => 32.0], [], [], '2026-04-02');

        $user = $this->user();
        $statement = $this->statement($pdf);
        $check = Check::run($user, $statement);

        $this->assertFalse($statement->coversMonth());
        $this->assertSame(Finding::DEVIATION, $check->days['2026-04-01']->status());
        $this->assertSame('vorlaeufig', $check->days['2026-04-02']->status());
        $this->assertSame('Im Nachweis noch nicht gebucht: Das Dienstende fehlt.', $check->days['2026-04-03']->issues[0]->text);
        $this->assertSame(1, $check->deviationCount());

        $this->assertSame(['dienst-2026-04-01'], array_map(fn ($p) => $p->key, Adoption::for($user, $statement)->proposals()));
    }

    public function test_upload_stores_the_pdf_privately_and_shows_the_result(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $this->get('/nachweise')->assertRedirect('/anmelden');

        $response = $this->upload($user, $this->march());
        $timesheet = $user->timesheets()->firstOrFail();
        $response->assertRedirect("/nachweise/{$timesheet->id}");

        $this->assertSame('2026-03-01', $timesheet->month->format('Y-m-d'));
        Storage::disk('local')->assertExists($timesheet->file_path);
        $this->assertStringStartsWith("timesheets/{$user->id}/", $timesheet->file_path);
        $this->assertStringNotContainsString('Musterfrau', json_encode($timesheet->data, JSON_UNESCAPED_UNICODE));

        $this->get("/nachweise/{$timesheet->id}")
            ->assertOk()
            ->assertSee('März 2026')
            ->assertSee('Rechnet der Nachweis richtig?')
            ->assertSee('24 h Dienst eintragen')
            ->assertSee('PDF öffnen');

        $this->get('/nachweise')->assertOk()->assertSee('März 2026')->assertSee('8 zum Übernehmen');

        $file = $this->get("/nachweise/{$timesheet->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('private', $file->headers->get('Cache-Control'));
        $this->assertSame($this->march(), $file->streamedContent());

        // Derselbe Monat noch einmal: ersetzt, nicht verdoppelt.
        $this->upload($user, $this->march([], [], ['Gleitzeit' => 11.0]));
        $this->assertSame(1, $user->timesheets()->count());
        $this->assertSame(11.0, $user->timesheets()->firstOrFail()->statement()->balance('Gleitzeit'));
        $this->assertCount(1, Storage::disk('local')->allFiles("timesheets/{$user->id}"));
    }

    public function test_adopting_through_the_page_and_deleting_the_statement(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $this->upload($user, $this->march());
        $timesheet = $user->timesheets()->firstOrFail();

        $this->post("/nachweise/{$timesheet->id}/uebernehmen", ['keys' => ['dienst-2026-03-02', 'abwesenheit-2026-03-08']])
            ->assertRedirect("/nachweise/{$timesheet->id}")
            ->assertSessionHas('status', '2 Einträge übernommen.');

        $this->assertSame(1, $user->shifts()->count());
        $this->assertSame(1, $user->absences()->count());

        $path = $timesheet->file_path;
        $this->delete("/nachweise/{$timesheet->id}")->assertRedirect('/nachweise');
        Storage::disk('local')->assertMissing($path);
        $this->assertSame(0, $user->timesheets()->count());
        // Übernommenes bleibt.
        $this->assertSame(1, $user->shifts()->count());
    }

    public function test_files_that_are_no_statement_are_rejected_and_other_users_see_nothing(): void
    {
        Storage::fake('local');
        $user = $this->user();

        $this->upload($user, 'kein PDF', 'notiz.pdf')->assertSessionHasErrors('files');
        $this->assertSame(0, $user->timesheets()->count());

        $this->upload($user, $this->march());
        $timesheet = $user->timesheets()->firstOrFail();

        $other = $this->user();
        $this->actingAs($other);
        $this->get("/nachweise/{$timesheet->id}")->assertNotFound();
        $this->get("/nachweise/{$timesheet->id}/pdf")->assertNotFound();
        $this->post("/nachweise/{$timesheet->id}/uebernehmen", ['keys' => ['dienst-2026-03-02']])->assertNotFound();
        $this->delete("/nachweise/{$timesheet->id}")->assertNotFound();
        $this->assertSame(0, $other->shifts()->count());
        $this->assertSame(1, $user->timesheets()->count());
    }

    public function test_a_missing_upload_gets_an_understandable_message(): void
    {
        $user = $this->user();

        // So kommt die Anfrage an, wenn das Gerät die ausgewählte Datei nicht mitschickt.
        $this->actingAs($user)->post('/nachweise', [])
            ->assertSessionHasErrors(['files' => 'Beim Server ist keine Datei angekommen. Liegt die Datei in iCloud, öffne sie zuerst einmal in der App Dateien, damit sie auf dem Gerät geladen ist, und wähle sie dann erneut aus.']);

        $this->post('/einstellungen/import', [])->assertSessionHasErrors('calendar');
        $this->assertStringContainsString('keine Datei angekommen', session('errors')->first('calendar'));
    }

    public function test_the_service_worker_intercepts_no_requests(): void
    {
        // Sonst kommen Uploads vom iPhone ohne Dateien an, und die installierte App öffnet keine Links mehr.
        $this->assertStringNotContainsString("'fetch'", file_get_contents(public_path('sw.js')));
    }

    public function test_a_page_stored_in_several_parts_is_read_completely(): void
    {
        $rows = [];

        foreach (range(1, 14) as $day) {
            $rows[] = ['day' => $day, 'text' => 'Ruhetag', 'plan' => 'RUHE'];
        }

        $rows[4] = ['day' => 5, 'text' => 'anwesend', 'from' => '07:00', 'to' => '07:00', 'actual' => 16.0, 'credit' => 16.0, 'plan' => 'W24'];
        array_splice($rows, 5, 0, [['text' => 'EINSATZ', 'from' => '10:00', 'to' => '10:30']]);

        // Die erste Seite ist nach drei Zeilen geteilt; der Rest liegt ohne Tabellenkopf in der Datei.
        $statement = $this->statement(TimesheetPdf::make('2026-06-01', '2026-06-14', $rows, ['credit' => 16.0], [], [], null, 3));

        $this->assertTrue($statement->isComplete());
        $this->assertCount(14, $statement->days);
        $this->assertSame(16.0, $statement->days['2026-06-05']->value('credit'));
        $this->assertSame([['10:00', '10:30']], $statement->days['2026-06-05']->missions);
    }

    public function test_an_incompletely_read_statement_warns_and_is_not_adopted(): void
    {
        $user = $this->user();
        // Der Zeitraum reicht bis zum 20., die Tabelle endet am 14.
        $pdf = TimesheetPdf::make('2026-03-01', '2026-03-20', [
            ['day' => 13, 'text' => 'anwesend', 'from' => '07:00', 'to' => '07:00', 'actual' => 16.0, 'credit' => 16.0, 'plan' => 'W24'],
            ['day' => 14, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
        ], ['credit' => 16.0]);
        $statement = $this->statement($pdf);

        $this->assertCount(18, $statement->missingDays());
        $finding = collect(Check::run($user, $statement)->findings)->firstWhere('title', 'Unvollständig gelesen');
        $this->assertSame(Finding::DEVIATION, $finding->level);
        $this->assertStringContainsString('18 Tage fehlen, vom 1.3. bis 20.3.', $finding->text);
        $this->assertSame([], Adoption::for($user, $statement)->proposals());
    }

    public function test_stored_statements_are_read_again_after_the_reader_improved(): void
    {
        Storage::fake('local');
        $user = $this->user();
        $this->upload($user, $this->march());
        $timesheet = $user->timesheets()->firstOrFail();
        $this->assertSame(Reader::VERSION, $timesheet->data['reader']);

        // So sieht ein Nachweis aus, den ein älterer Leser nur zum Teil gelesen hat.
        $old = $timesheet->data;
        $old['days'] = array_slice($old['days'], 0, 5);
        unset($old['reader']);
        $timesheet->update(['data' => $old]);

        $this->get("/nachweise/{$timesheet->id}")->assertOk()->assertDontSee('Nicht vollständig gelesen');
        $this->assertCount(14, $timesheet->fresh()->statement()->days);
    }

    /** Ein Wintermonat mit erfundenen Werten: Feiertag mit zweiter Zeile, Rufbereitschaft, Einsatz daraus, Tagesdienst. */
    private function winter(array $change = []): string
    {
        $rows = [
            ['day' => 1, 'text' => 'Neujahrstag', 'credit' => 16.0, 'plan' => 'RUH1'],
            ['day' => 1, 'text' => 'Üstd. Grd.Entg. Einm', 'from' => '00:00', 'to' => '00:00'],
            ['day' => 2, 'text' => 'Rufb. Winterdst. Bez', 'from' => '04:00', 'to' => '18:00', 'plan' => 'RUHE'],
            ['text' => 'AT Rb. pau MoFr Wd', 'plan' => 'RUHE'],
            ['text' => 'Üstd. Grd.Entg Wd16', 'from' => '05:00', 'to' => '05:30'],
            ['text' => 'WD Agent Fläche', 'from' => '05:30', 'to' => '12:00'],
            ['day' => 3, 'text' => 'Rufb. Winterdst. Bez', 'from' => '04:00', 'to' => '18:00', 'plan' => 'RUHE'],
            ['day' => 4, 'text' => 'anwesend', 'from' => '07:00', 'to' => '07:00', 'actual' => 16.0, 'credit' => 16.0, 'plan' => 'W24'],
            ['text' => 'NACHBESPR', 'from' => '23:30', 'to' => '00:00'],
            ['text' => 'NACHBESPR', 'from' => '00:00', 'to' => '00:20'],
            ['day' => 5, 'text' => 'anwesend', 'from' => '06:56', 'to' => '15:45', 'actual' => 8.07, 'flex' => 0.07, 'credit' => 8.0, 'plan' => 'WTAG'],
            ['day' => 6, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
        ];

        foreach ($change as $index => $values) {
            $rows[$index] = $values + $rows[$index];
        }

        return TimesheetPdf::make('2026-01-01', '2026-01-06', $rows, ['actual' => 24.07, 'flex' => 0.07, 'credit' => 40.0], ['Gleitzeit' => 1.0], ['Gleitzeit' => 1.07]);
    }

    public function test_a_day_with_two_rows_keeps_its_credit_and_sub_rows_keep_their_times(): void
    {
        $statement = $this->statement($this->winter());

        $this->assertTrue($statement->isComplete());
        $this->assertSame(16.0, $statement->days['2026-01-01']->value('credit'));
        $this->assertSame('Neujahrstag', $statement->days['2026-01-01']->text);
        $this->assertSame([['Üstd. Grd.Entg Wd16', '05:00', '05:30'], ['WD Agent Fläche', '05:30', '12:00']], $statement->days['2026-01-02']->details);
        // Über Mitternacht steht die Tätigkeit in zwei Zeilen und wird eine.
        $this->assertSame([['NACHBESPR', '23:30', '00:20']], $statement->days['2026-01-04']->details);
        $this->assertSame(40.0, $statement->total('credit'));
    }

    public function test_on_call_days_are_free_and_a_deployment_becomes_its_own_shift(): void
    {
        $user = $this->user();
        $statement = $this->statement($this->winter());

        $this->assertSame('deployment', Check::kindOf($statement->days['2026-01-02']));
        $this->assertSame('oncall', Check::kindOf($statement->days['2026-01-03']));

        $check = Check::run($user, $statement);
        $this->assertSame(Finding::OK, $this->titles($check->findings)['Summen']);
        $this->assertSame('ok', $check->days['2026-01-03']->status());

        $adoption = Adoption::for($user, $statement);
        $proposals = collect($adoption->proposals())->keyBy(fn ($proposal) => $proposal->key);
        // Rufbereitschaft ohne Einsatz wird als eigener Nebendienst angeboten.
        $this->assertSame('Rufbereitschaft eintragen', $proposals['dienst-2026-01-03']->title);
        $adoption->apply($proposals->keys()->all());

        $winter = $user->shifts()->whereDate('starts_at', '2026-01-02')->firstOrFail();
        $this->assertSame('winterdienst', $winter->shiftType->key);
        $this->assertSame('2026-01-02 05:30', $winter->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-01-02 12:00', $winter->ends_at->format('Y-m-d H:i'));
        $this->assertSame(0, $winter->credited_minutes);
        // Zählt als Fahrt zur Arbeit, steht aber nicht in der Auswahl für neue Dienste.
        $this->assertTrue((bool) $winter->shiftType->commute);
        $this->assertNotNull($winter->shiftType->archived_at);

        $onCall = $user->shifts()->whereDate('starts_at', '2026-01-03')->firstOrFail();
        $this->assertSame('rufbereitschaft', $onCall->shiftType->key);
        $this->assertSame('04:00 18:00', $onCall->starts_at->format('H:i').' '.$onCall->ends_at->format('H:i'));
        $this->assertSame(0, $onCall->credited_minutes);
        $this->assertFalse((bool) $onCall->shiftType->commute);
        $this->assertTrue((bool) $onCall->shiftType->side);
        $this->assertTrue((bool) $winter->shiftType->side);

        // Im Kalender abgesetzt und nicht als Dienst gezählt.
        $days = Schedule::for($user->fresh())->days(CarbonImmutable::parse('2026-01-02'), CarbonImmutable::parse('2026-01-04'));
        $this->assertTrue($days['2026-01-02']->hasOnlySideShift());
        $this->assertFalse($days['2026-01-02']->hasOnlyQuietSideShift());
        $this->assertTrue($days['2026-01-03']->hasOnlyQuietSideShift());
        $this->assertTrue($days['2026-01-04']->hasDutyShift());
        $this->actingAs($user)->get('/dienste?monat=2026-01')->assertOk()->assertSee('day-side-quiet')->assertSee('Nebendienst');

        $night = $user->shifts()->whereDate('starts_at', '2026-01-04')->firstOrFail();
        $this->assertStringContainsString('Nachbesprechung 23:30 bis 00:20', $night->note);

        $after = Check::run($user->fresh(), $statement);
        $this->assertSame(0, $after->deviationCount());
        $this->assertSame($after->statementMinutes(), $after->appMinutes());
    }

    public function test_day_duty_hours_follow_the_stamped_times(): void
    {
        $user = $this->user();
        $check = Check::run($user, $this->statement($this->winter([10 => ['actual' => 8.5, 'flex' => 0.5]])));

        $texts = implode(' ', array_map(fn (Finding $finding) => $finding->text, $check->days['2026-01-05']->issues));
        $this->assertStringContainsString('Ist-Stunden im Nachweis 8,50', $texts);
        $this->assertStringContainsString('Gleitzeit im Nachweis 0,50', $texts);
    }

    public function test_a_standby_day_with_presence_becomes_a_called_standby_duty(): void
    {
        $user = $this->user();

        // Einmal mit dem Kürzel des Verfügertags, einmal mit einem Kürzel, das die App nicht kennt.
        foreach (['WVPA', 'WXYZ'] as $index => $plan) {
            $day = 2 + $index;
            $statement = $this->statement(TimesheetPdf::make('2026-02-01', '2026-02-04', [
                ['day' => 1, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
                ['day' => $day, 'text' => 'anwesend', 'from' => '08:38', 'to' => '07:00', 'actual' => 17.0, 'credit' => 17.0, 'plan' => $plan],
                ['day' => $day + 1, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
                ['day' => $index === 0 ? 4 : 2, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ], ['actual' => 17.0, 'credit' => 17.0]));

            $adoption = Adoption::for($user, $statement);
            $key = sprintf('dienst-2026-02-%02d', $day);
            $proposal = collect($adoption->proposals())->first(fn ($proposal) => $proposal->key === $key);
            $this->assertNotNull($proposal, $plan);
            $adoption->apply([$key]);

            $shift = $user->shifts()->whereDate('date', sprintf('2026-02-%02d', $day))->firstOrFail();
            $this->assertSame('verfueger', $shift->shiftType->key, $plan);
            $this->assertSame(1020, $shift->credited_minutes);
            $this->assertSame(sprintf('2026-02-%02d 08:38', $day), $shift->starts_at->format('Y-m-d H:i'));
            $this->assertSame(sprintf('2026-02-%02d 07:00', $day + 1), $shift->ends_at->format('Y-m-d H:i'));
        }
    }

    public function test_business_trips_become_day_duties_and_unknown_labels_let_the_user_choose(): void
    {
        $user = $this->user();
        $statement = $this->statement(TimesheetPdf::make('2026-03-01', '2026-03-04', [
            ['day' => 1, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
            ['day' => 2, 'text' => 'Dienstreise', 'from' => '07:30', 'to' => '16:15', 'actual' => 8.0, 'credit' => 8.0, 'plan' => 'WTAG'],
            ['day' => 3, 'text' => 'Sonderdienst XY', 'from' => '08:00', 'to' => '14:00', 'actual' => 6.0, 'credit' => 6.0, 'plan' => 'RUHE'],
            ['day' => 4, 'text' => 'Ruhetag', 'plan' => 'RUHE'],
        ], ['actual' => 14.0, 'credit' => 14.0]));

        $adoption = Adoption::for($user, $statement);
        $proposals = collect($adoption->proposals())->keyBy(fn ($proposal) => $proposal->key);
        $this->assertSame('Dienstreise eintragen', $proposals['dienst-2026-03-02']->title);
        $this->assertFalse($proposals['dienst-2026-03-02']->choice);
        $this->assertTrue($proposals['dienst-2026-03-03']->choice);

        // Die Seite bietet für den unbekannten Tag die Dienstarten zur Auswahl an.
        $timesheet = $user->timesheets()->create(['month' => '2026-03-01', 'data' => $statement->toArray() + ['reader' => Reader::VERSION]]);
        $this->actingAs($user)->get("/nachweise/{$timesheet->id}")->assertOk()->assertSee('types[dienst-2026-03-03]', false);

        $day = $user->shiftTypes()->where('key', 'tag')->firstOrFail();
        $foreign = User::factory()->create()->shiftTypes()->forceCreate(['user_id' => User::factory()->create()->id, 'key' => 'x', 'name' => 'Fremd', 'short' => 'X', 'starts_at' => '07:00', 'duration_minutes' => 60, 'credited_minutes' => 60, 'sort' => 1]);

        $this->actingAs($user)->post("/nachweise/{$timesheet->id}/uebernehmen", [
            'keys' => ['dienst-2026-03-02', 'dienst-2026-03-03'],
            // Eine fremde Dienstart am Dienstreise-Tag wird nicht angenommen, die Auswahl am unbekannten Tag schon.
            'types' => ['dienst-2026-03-02' => $foreign->id, 'dienst-2026-03-03' => $day->id],
        ])->assertRedirect();

        $trip = $user->shifts()->whereDate('date', '2026-03-02')->firstOrFail();
        $this->assertSame('dienstreise', $trip->shiftType->key);
        $this->assertSame(480, $trip->credited_minutes);
        $this->assertFalse((bool) $trip->shiftType->commute);

        $chosen = $user->shifts()->whereDate('date', '2026-03-03')->firstOrFail();
        $this->assertSame($day->id, $chosen->shift_type_id);
        $this->assertSame(360, $chosen->credited_minutes);
        $this->assertSame('08:00 14:00', $chosen->starts_at->format('H:i').' '.$chosen->ends_at->format('H:i'));

        $after = Check::run($user->fresh(), $statement);
        $this->assertSame(0, $after->deviationCount());
        $this->assertSame([], Adoption::for($user->fresh(), $statement)->proposals());

        // Dienstreisen stehen bei den Arbeitsfahrten getrennt und zählen nicht als Fahrt.
        $log = CommuteLog::for($user->fresh(), 2026, CarbonImmutable::parse('2026-12-31'));
        $this->assertCount(1, $log->businessTrips);
        $this->assertArrayNotHasKey('2026-03-02', $log->waysOut);
        $this->actingAs($user)->get('/fahrten?jahr=2026')->assertOk()->assertSee('Dienstreisen');
    }

    public function test_the_upload_form_shows_that_it_is_working_without_taking_over_the_submit(): void
    {
        $this->actingAs($this->user())->get('/nachweise')->assertOk()
            ->assertSee('data-busy=', false)
            ->assertSee('busy-note', false)
            ->assertSee('Bitte die Seite offen lassen');

        // Das Formular wird weiter vom Browser selbst abgeschickt: kein fetch, kein Abfangen.
        $script = file_get_contents(resource_path('js/app.js'));
        $this->assertStringNotContainsString('fetch(', $script);
        $this->assertStringNotContainsString('XMLHttpRequest', $script);
        $this->assertStringNotContainsString('FormData', $script);
    }
}
