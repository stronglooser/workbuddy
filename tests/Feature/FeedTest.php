<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FeedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workbuddy.defaults.rotation_confirm' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));
    }

    private function user(): User
    {
        $user = User::factory()->create(['name' => 'Alex Beispiel']);
        (new SetUpNewUser)($user, CarbonImmutable::parse('2026-03-01'));

        return $user;
    }

    public function test_feed_lists_shifts_with_local_times(): void
    {
        $user = $this->user();

        $response = $this->get("/kalender/{$user->calendar_token}.ics")->assertOk();

        $this->assertStringStartsWith('text/calendar', $response->headers->get('Content-Type'));
        $ics = $response->getContent();
        $this->assertStringContainsString("BEGIN:VCALENDAR\r\n", $ics);
        $this->assertStringContainsString('X-WR-CALNAME:Dienste Alex', $ics);
        $this->assertStringContainsString('DTSTART;TZID=Europe/Berlin:20260311T073000', $ics);
        $this->assertStringContainsString('DTEND;TZID=Europe/Berlin:20260312T073000', $ics);
        $this->assertStringContainsString('SUMMARY:24 h Dienst', $ics);
        $this->assertStringNotContainsString('DTSTART;TZID=Europe/Berlin:20260312T', $ics);
    }

    public function test_feed_shows_absences_as_all_day_events_and_drops_covered_and_cancelled_shifts(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->first();

        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-12', 'ends_on' => '2026-03-14', 'note' => 'Berge; Hütte, Schnee']);
        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => '2026-03-17',
            'starts_at' => '2026-03-17 07:00:00',
            'ends_at' => '2026-03-18 07:00:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_RULE,
            'status' => Shift::STATUS_CANCELLED,
        ]);

        $ics = $this->get("/kalender/{$user->calendar_token}.ics")->getContent();

        $this->assertStringContainsString('DTSTART;VALUE=DATE:20260312', $ics);
        $this->assertStringContainsString('DTEND;VALUE=DATE:20260315', $ics);
        $this->assertStringContainsString('SUMMARY:Urlaub', $ics);
        $this->assertStringContainsString('DESCRIPTION:Berge\; Hütte\, Schnee', $ics);
        $this->assertStringNotContainsString('20260313T073000', $ics);
        $this->assertStringNotContainsString('20260317T070000', $ics);
        $this->assertStringContainsString('20260315T073000', $ics);
    }

    public function test_long_lines_are_folded_to_75_bytes(): void
    {
        $user = $this->user();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-12', 'ends_on' => '2026-03-12', 'note' => str_repeat('Rücken ', 40)]);

        $ics = $this->get("/kalender/{$user->calendar_token}.ics")->getContent();

        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
    }

    public function test_unknown_token_is_not_found(): void
    {
        $this->user();

        $this->get('/kalender/'.str_repeat('a', 48).'.ics')->assertNotFound();
    }

    public function test_old_link_stops_working_after_a_new_one_is_created(): void
    {
        $user = $this->user();
        $old = $user->calendar_token;

        $this->actingAs($user)->post('/einstellungen/abo-link')->assertRedirect();

        $this->assertNotSame($old, $user->fresh()->calendar_token);
        $this->get("/kalender/{$old}.ics")->assertNotFound();
    }
}
