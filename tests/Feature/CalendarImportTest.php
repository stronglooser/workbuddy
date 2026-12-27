<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Import\CalendarImport;
use App\Import\IcsReader;
use App\Import\SupershiftPdfReader;
use App\Livewire\ImportPreview;
use App\Models\Shift;
use App\Models\User;
use App\Schedule\Schedule;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CalendarImportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));
    }

    /** Rhythmus ab 1.3.2026: ungerade Tage sind mögliche Dienste. */
    private function user(): User
    {
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::parse('2026-03-01'));

        return $user;
    }

    /** Erfundener Kalender, wie ihn Apple Kalender exportiert. */
    private function ics(): string
    {
        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Beispiel//Kalender//DE',
            'BEGIN:VEVENT',
            'UID:a1@example.test',
            'DTSTART;TZID=Europe/Berlin:20260203T070000',
            'DTEND;TZID=Europe/Berlin:20260204T070000',
            'SUMMARY:24h Dienst',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:Erinnerung',
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:a2@example.test',
            // UTC: 06:00 Uhr Weltzeit ist im Februar 07:00 Uhr Ortszeit.
            'DTSTART:20260207T060000Z',
            'DTEND:20260208T060000Z',
            'SUMMARY:24h Dienst',
            'DESCRIPTION:Drehleiter\, Maschinist',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:a3@example.test',
            'DTSTART;TZID=Europe/Berlin:20260216T070000',
            'DTEND;TZID=Europe/Berlin:20260217T070000',
            'SUMMARY:24h Dienst',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:u1@example.test',
            'DTSTART;VALUE=DATE:20260220',
            'DTEND;VALUE=DATE:20260221',
            'SUMMARY:Urlaub',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:u2@example.test',
            'DTSTART;VALUE=DATE:20260221',
            'DTEND;VALUE=DATE:20260223',
            'SUMMARY:Urlaub',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:p1@example.test',
            'DTSTART;TZID=Europe/Berlin:20260210T180000',
            'DTEND;TZID=Europe/Berlin:20260210T193000',
            'SUMMARY:Zahnarzt und ein sehr langer Titel\, der über die Zeile hinausgeht und d',
            ' eshalb umbrochen wird',
            'END:VEVENT',
            'BEGIN:VEVENT',
            'UID:x1@example.test',
            'STATUS:CANCELLED',
            'DTSTART;TZID=Europe/Berlin:20260212T070000',
            'DTEND;TZID=Europe/Berlin:20260213T070000',
            'SUMMARY:24h Dienst',
            'END:VEVENT',
            'END:VCALENDAR',
        ])."\r\n";
    }

    /**
     * Erfundene Jahresübersicht im Aufbau der Supershift-PDF: zwölf Spalten,
     * Tageszahl und Wochentag am Spaltenanfang, farbiger Kreis mit Symbol daneben.
     *
     * @param  array<string, array{0: string, 1: string}>  $marks  Tag (n-j) => [Symbol, Farbe als "r g b"]
     */
    private function pdf(int $year, array $marks): string
    {
        $s = 'q 1 0 0 -1 0 595 cm BT 0.0069 Tc 38.52 0 0 -38.52 30 57 Tm /TT1 1 Tf [ ('.substr((string) $year, 0, 2).') 3 ('.substr((string) $year, 2).") ] TJ ET Q\n";
        $s .= "q 1 0 0 1 770 535.26 cm BT 7.2 0 0 7.2 0 0 Tm /TT2 1 Tf [ (27) 109 (.) 36 (12) 12 (.) 16 ({$year}) ] TJ ET Q\n";

        for ($month = 1; $month <= 12; $month++) {
            $x = 34.692 + ($month - 1) * 64.5;
            $s .= sprintf("q 1 0 0 -1 %.3F 526.85 cm BT 9.13 0 0 -9.13 0 10.52 Tm /TT3 1 Tf (M%d) Tj ET Q\n", $x - 2.346, $month);

            for ($day = 1; $day <= cal_days_in_month(CAL_GREGORIAN, $month, $year); $day++) {
                $y = 503.4188 - ($day - 1) * 15.2141;
                $s .= sprintf("0 sc q 1 0 0 1 %.3F %.4F cm BT 7.607 0 0 7.607 0 0 Tm /TT4 1 Tf (%d) Tj ET Q\n", $x, $y, $day);
                $s .= sprintf("0.333 sc q 1 0 0 1 %.3F %.4F cm BT 3.8 0 0 3.8 0 0 Tm /TT4 1 Tf (Mo) Tj ET Q\n", $x, $y - 5.3);

                if ($mark = $marks["{$month}-{$day}"] ?? null) {
                    $s .= sprintf("/Cs3 cs %s sc %.3F %.4F m h f /Cs1 cs 1 sc q 1 0 0 1 %.3F %.4F cm BT 4.26 0 0 4.26 0 0 Tm /Tc1 1 Tf (%s) Tj ET Q\n", $mark[1], $x + 17, $y, $x + 13.03, $y - 0.35, $mark[0]);
                }
            }
        }

        $data = gzcompress($s);

        return "%PDF-1.3\n4 0 obj\n<< /Filter /FlateDecode /Length ".strlen($data)." >>\nstream\n".$data."\nendstream\nendobj\n%%EOF\n";
    }

    public function test_pdf_reader_finds_symbols_with_day_and_colour(): void
    {
        $events = (new SupershiftPdfReader)->read($this->pdf(2026, [
            '1-3' => ['p', '0.776 0.157 0.157'],
            '2-28' => ['p', '0.776 0.157 0.157'],
            '9-14' => ['h', '0.988 0.639 0.239'],
            '9-15' => ['h', '0.988 0.639 0.239'],
            '12-31' => ['j', '0.369 0.82 0.353'],
        ]));

        $this->assertSame(
            ['2026-01-03 Symbol rot', '2026-02-28 Symbol rot', '2026-09-14 Symbol orange', '2026-09-15 Symbol orange', '2026-12-31 Symbol grün'],
            array_map(fn ($e) => $e->start->format('Y-m-d').' '.$e->title, $events),
        );
        $this->assertTrue($events[0]->allDay);
        $this->assertSame('#c62828', $events[0]->color);
        $this->assertSame($events[0]->groupKey(), $events[1]->groupKey());
        $this->assertNotSame($events[0]->groupKey(), $events[2]->groupKey());
    }

    public function test_pdf_import_uses_the_usual_times_of_the_chosen_shift_type(): void
    {
        $user = $this->user();
        $pdf = $this->pdf(2026, [
            '2-3' => ['p', '0.776 0.157 0.157'],
            '2-7' => ['p', '0.776 0.157 0.157'],
            '2-16' => ['h', '0.988 0.639 0.239'],
            '2-17' => ['h', '0.988 0.639 0.239'],
            '2-20' => ['j', '0.369 0.82 0.353'],
        ]);

        $this->actingAs($user)
            ->post('/einstellungen/import', ['calendar' => UploadedFile::fake()->createWithContent('2026.pdf', $pdf)])
            ->assertRedirect('/einstellungen/import');

        $this->actingAs($user)->get('/einstellungen/import')->assertOk()->assertSee('Symbol rot')->assertSee('Symbol grün');

        $import = CalendarImport::for($user);
        $this->assertSame([], $import->guess());

        $groups = collect($import->groups())->keyBy('title');
        $full = $user->shiftTypes()->where('key', '24h')->first();
        $standby = $user->shiftTypes()->where('key', 'verfueger_frei')->first();
        $called = $user->shiftTypes()->where('key', 'verfueger')->first();

        Livewire::actingAs($user)->test(ImportPreview::class)
            ->set('mapping.'.$groups['Symbol rot']['key'], "type:{$full->id}")
            ->set('mapping.'.$groups['Symbol orange']['key'], 'absence:fortbildung')
            ->set('mapping.'.$groups['Symbol grün']['key'], "type:{$standby->id}")
            // An diesem Tag wurde der Verfüger zum Dienst gerufen.
            ->set('overrides.'.$groups['Symbol grün']['events'][0]->key(), "type:{$called->id}")
            ->call('import');

        $shifts = $user->shifts()->orderBy('starts_at')->get();
        $this->assertCount(3, $shifts);
        $this->assertSame('2026-02-03 '.$full->starts_at, $shifts[0]->starts_at->format('Y-m-d H:i'));
        $this->assertSame($full->duration_minutes, (int) $shifts[0]->starts_at->diffInMinutes($shifts[0]->ends_at));
        $this->assertSame($full->credited_minutes, $shifts[0]->credited_minutes);
        $this->assertNull($shifts[0]->note);
        $this->assertSame($called->id, $shifts[2]->shift_type_id);
        $this->assertSame($called->credited_minutes, $shifts[2]->credited_minutes);

        $course = $user->absences()->sole();
        $this->assertSame(['fortbildung', '2026-02-16', '2026-02-17'], [$course->type, $course->starts_on->format('Y-m-d'), $course->ends_on->format('Y-m-d')]);
        $this->assertNull($course->note);

        // Dieselbe PDF noch einmal: nichts kommt doppelt.
        CalendarImport::store($user, $pdf);
        $again = CalendarImport::for($user);
        $mapping = [$groups['Symbol rot']['key'] => "type:{$full->id}", $groups['Symbol orange']['key'] => 'absence:fortbildung', $groups['Symbol grün']['key'] => "type:{$standby->id}"];
        $this->assertSame(['shifts' => 0, 'absences' => 0, 'existing' => 5], $again->summary($mapping));
    }

    public function test_pdf_without_year_overview_is_rejected(): void
    {
        $this->actingAs($this->user())
            ->from('/einstellungen/import')
            ->post('/einstellungen/import', ['calendar' => UploadedFile::fake()->createWithContent('leer.pdf', "%PDF-1.3\n1 0 obj\n<< /Length 30 >>\nstream\nBT /TT1 1 Tf (Hallo) Tj ET\nendstream\nendobj\n")])
            ->assertRedirect('/einstellungen/import')
            ->assertSessionHasErrors('calendar');
    }

    public function test_reader_handles_time_zones_all_day_events_folding_and_alarms(): void
    {
        $events = (new IcsReader('Europe/Berlin'))->read($this->ics());

        $this->assertCount(6, $events);

        $this->assertSame('2026-02-03 07:00', $events[0]->start->format('Y-m-d H:i'));
        $this->assertSame(1440, $events[0]->minutes());
        $this->assertSame('24h Dienst', $events[0]->title);

        $utc = $events[1];
        $this->assertSame('2026-02-07 07:00', $utc->start->format('Y-m-d H:i'));
        $this->assertSame('Drehleiter, Maschinist', $utc->description);

        $private = $events[2];
        $this->assertStringEndsWith('deshalb umbrochen wird', $private->title);

        $vacation = $events[5];
        $this->assertTrue($vacation->allDay);
        $this->assertSame('2026-02-21', $vacation->firstDay()->format('Y-m-d'));
        $this->assertSame('2026-02-22', $vacation->lastDay()->format('Y-m-d'));
    }

    public function test_upload_shows_preview_with_guessed_targets_and_saves_nothing(): void
    {
        $user = $this->user();

        $this->actingAs($user)
            ->post('/einstellungen/import', ['calendar' => UploadedFile::fake()->createWithContent('dienste.ics', $this->ics())])
            ->assertRedirect('/einstellungen/import');

        $this->actingAs($user)->get('/einstellungen/import')
            ->assertOk()
            ->assertSee('24h Dienst')
            ->assertSee('Zahnarzt');

        $this->assertSame(0, $user->shifts()->count());

        $import = CalendarImport::for($user);
        $type = $user->shiftTypes()->where('key', '24h')->first();
        $groups = collect($import->groups())->keyBy('title');

        $guess = $import->guess();
        $this->assertSame("type:{$type->id}", $guess[$groups['24h Dienst']['key']]);
        $this->assertSame('absence:urlaub', $guess[$groups['Urlaub']['key']]);
        $this->assertCount(2, $guess);

        $this->assertSame(['shifts' => 3, 'absences' => 1, 'existing' => 0], $import->summary($guess));
    }

    public function test_import_creates_shifts_and_merged_absences_and_removes_the_file(): void
    {
        $user = $this->user();
        CalendarImport::store($user, $this->ics());

        Livewire::actingAs($user)->test(ImportPreview::class)
            ->call('import')
            ->assertRedirect('/einstellungen/import');

        $shifts = $user->shifts()->orderBy('starts_at')->get();
        $this->assertCount(3, $shifts);
        $this->assertSame('2026-02-03 07:00', $shifts[0]->starts_at->format('Y-m-d H:i'));
        $this->assertSame('2026-02-04 07:00', $shifts[0]->ends_at->format('Y-m-d H:i'));
        $this->assertSame(960, $shifts[0]->credited_minutes);
        $this->assertSame(Shift::ORIGIN_IMPORT, $shifts[0]->origin);
        $this->assertNull($shifts[0]->note);
        $this->assertSame('Drehleiter, Maschinist', $shifts[1]->note);

        $absences = $user->absences()->get();
        $this->assertCount(1, $absences);
        $this->assertSame('urlaub', $absences[0]->type);
        $this->assertSame('2026-02-20', $absences[0]->starts_on->format('Y-m-d'));
        $this->assertSame('2026-02-22', $absences[0]->ends_on->format('Y-m-d'));

        $this->assertNull(CalendarImport::for($user));
    }

    public function test_second_import_adds_nothing_even_after_a_shift_was_changed(): void
    {
        $user = $this->user();

        CalendarImport::store($user, $this->ics());
        $import = CalendarImport::for($user);
        $import->apply($import->guess());

        // Nachträglich geänderter Beginn: der Termin bleibt über seine Kennung erkennbar.
        $user->shifts()->orderBy('starts_at')->first()->update(['starts_at' => '2026-02-03 07:15:00']);

        CalendarImport::store($user, $this->ics());
        $import = CalendarImport::for($user);
        $result = $import->apply($import->guess());

        $this->assertSame(['shifts' => 0, 'absences' => 0, 'existing' => 5], $result);
        $this->assertSame(3, $user->shifts()->count());
        $this->assertSame(1, $user->absences()->count());
    }

    public function test_single_events_can_be_skipped_or_become_a_course(): void
    {
        $user = $this->user();
        CalendarImport::store($user, $this->ics());
        $events = CalendarImport::for($user)->events();

        // Der Dienst am 16.2. war in Wahrheit ein zweitägiger Lehrgang, der am 7.2. fiel aus.
        Livewire::actingAs($user)->test(ImportPreview::class)
            ->set('overrides.'.$events[3]->key(), 'absence:fortbildung')
            ->set('overrides.'.$events[1]->key(), 'skip')
            ->call('import');

        $this->assertSame(['2026-02-03'], $user->shifts()->get()->map(fn (Shift $s) => $s->date->format('Y-m-d'))->all());

        $course = $user->absences()->where('type', 'fortbildung')->first();
        $this->assertSame('2026-02-16', $course->starts_on->format('Y-m-d'));
        $this->assertSame('2026-02-17', $course->ends_on->format('Y-m-d'));
        $this->assertSame('24h Dienst', $course->note);
    }

    public function test_import_on_a_rhythm_day_confirms_the_possible_shift_instead_of_adding_one(): void
    {
        $user = $this->user();

        CalendarImport::store($user, str_replace(['20260203T', '20260204T'], ['20260311T', '20260312T'], $this->ics()));
        $import = CalendarImport::for($user);
        $import->apply($import->guess());

        $day = Schedule::for($user)->day(CarbonImmutable::parse('2026-03-11'));

        $this->assertCount(1, $day->shifts);
        $this->assertTrue($day->shifts[0]->isActive());
        $this->assertSame(Shift::ORIGIN_RULE, $day->shifts[0]->record->origin);
    }

    public function test_other_files_are_rejected_and_files_stay_per_user(): void
    {
        $user = $this->user();
        $other = $this->user();

        $this->actingAs($user)
            ->from('/einstellungen/import')
            ->post('/einstellungen/import', ['calendar' => UploadedFile::fake()->createWithContent('liste.csv', "Datum;Dienst\n1.2.2026;24")])
            ->assertRedirect('/einstellungen/import')
            ->assertSessionHasErrors('calendar');

        CalendarImport::store($user, $this->ics());

        $this->assertNull(CalendarImport::for($other));

        $this->actingAs($other)->delete('/einstellungen/import');
        $this->assertNotNull(CalendarImport::for($user));

        $this->actingAs($user)->delete('/einstellungen/import')->assertRedirect('/einstellungen/import');
        $this->assertNull(CalendarImport::for($user));
    }

    public function test_import_page_requires_login(): void
    {
        $this->get('/einstellungen/import')->assertRedirect('/anmelden');
    }
}
