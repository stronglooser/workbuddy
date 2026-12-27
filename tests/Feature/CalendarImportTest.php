<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Import\CalendarImport;
use App\Import\IcsReader;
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
