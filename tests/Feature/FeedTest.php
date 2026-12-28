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

    private function familyUser(): User
    {
        $user = $this->user();
        $this->actingAs($user)->post('/einstellungen/familien-link')->assertRedirect();
        auth()->logout();

        return $user->fresh();
    }

    public function test_family_link_hides_sickness_and_keeps_the_planned_shift(): void
    {
        $user = $this->familyUser();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-13', 'ends_on' => '2026-03-13', 'note' => 'Grippe']);
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-15', 'ends_on' => '2026-03-15', 'note' => 'Berge']);

        $family = $this->get("/kalender/{$user->family_token}.ics")->assertOk()->getContent();

        $this->assertStringNotContainsString('Krank', $family);
        $this->assertStringNotContainsString('Grippe', $family);
        $this->assertStringNotContainsString('abwesenheit-'.$user->id.'-1@', $family);
        $this->assertStringContainsString('DTSTART;TZID=Europe/Berlin:20260313T073000', $family);
        // Urlaub ist geplant: Er bleibt, sein Dienst entfällt, die Notiz bleibt weg.
        $this->assertStringContainsString('SUMMARY:Urlaub', $family);
        $this->assertStringNotContainsString('20260315T073000', $family);
        $this->assertStringNotContainsString('DESCRIPTION', $family);

        $own = $this->get("/kalender/{$user->calendar_token}.ics")->getContent();

        $this->assertStringContainsString('SUMMARY:Krank', $own);
        $this->assertStringContainsString('DESCRIPTION:Grippe', $own);
        $this->assertStringNotContainsString('20260313T073000', $own);
    }

    public function test_family_link_keeps_cancelled_shifts_hidden_on_sick_days(): void
    {
        $user = $this->familyUser();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-13', 'ends_on' => '2026-03-13']);
        $user->shifts()->create([
            'shift_type_id' => $user->shiftTypes()->first()->id,
            'date' => '2026-03-13',
            'starts_at' => '2026-03-13 07:30:00',
            'ends_at' => '2026-03-14 07:30:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_RULE,
            'status' => Shift::STATUS_CANCELLED,
        ]);

        $family = $this->get("/kalender/{$user->family_token}.ics")->getContent();

        $this->assertStringNotContainsString('20260313T073000', $family);
    }

    public function test_family_link_shows_everything_when_the_option_is_off(): void
    {
        $user = $this->familyUser();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-13', 'ends_on' => '2026-03-13', 'note' => 'Grippe']);

        $this->actingAs($user)->put('/einstellungen/familien-link', [])->assertRedirect();
        auth()->logout();

        $family = $this->get("/kalender/{$user->family_token}.ics")->getContent();

        $this->assertStringContainsString('SUMMARY:Krank', $family);
        $this->assertStringContainsString('DESCRIPTION:Grippe', $family);
    }

    public function test_family_link_can_be_replaced_and_removed_without_touching_the_own_link(): void
    {
        $user = $this->familyUser();
        $own = $user->calendar_token;
        $first = $user->family_token;

        $this->actingAs($user)->post('/einstellungen/familien-link')->assertRedirect();
        $second = $user->fresh()->family_token;
        $this->assertNotSame($first, $second);

        $this->actingAs($user)->delete('/einstellungen/familien-link')->assertRedirect();
        auth()->logout();

        $this->assertNull($user->fresh()->family_token);
        $this->get("/kalender/{$first}.ics")->assertNotFound();
        $this->get("/kalender/{$second}.ics")->assertNotFound();
        $this->get("/kalender/{$own}.ics")->assertOk();
    }

    public function test_settings_offer_the_family_link(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/einstellungen')->assertOk()->assertSee('Link erstellen');

        $this->post('/einstellungen/familien-link');

        $this->get('/einstellungen')->assertOk()
            ->assertSee($user->fresh()->family_token)
            ->assertSee('Nur zeigen, was geplant ist');
    }
}
