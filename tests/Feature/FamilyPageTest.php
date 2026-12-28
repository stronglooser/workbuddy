<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\Shift;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FamilyPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['workbuddy.defaults.rotation_confirm' => false]);
        $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00'));
    }

    /** Dienste nach Muster an jedem zweiten Tag: 1., 3., 5. März und so weiter. */
    private function user(): User
    {
        $user = User::factory()->create(['name' => 'Alex Beispiel']);
        (new SetUpNewUser)($user, CarbonImmutable::parse('2026-03-01'));
        $user->forceFill(['family_token' => User::newCalendarToken()])->save();

        return $user->fresh();
    }

    public function test_page_shows_the_next_shifts_without_a_login(): void
    {
        $user = $this->user();

        $this->get("/familie/{$user->family_token}")
            ->assertOk()
            ->assertHeader('Referrer-Policy', 'no-referrer')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Dienste von Alex')
            ->assertDontSee('Beispiel')
            ->assertSee('heute frei')
            ->assertSeeInOrder(['Nächster Dienst', 'in 20 Std.', 'Mi, 11. März', '07:30 – Do 07:30', 'Danach', 'Fr, 13. März', 'So, 15. März', 'Di, 17. März', 'Do, 19. März'])
            // Keine Wege in die App und keine Installation als App.
            ->assertDontSee('manifest.webmanifest')
            ->assertDontSee('/einstellungen');
    }

    public function test_running_shift_is_shown_as_running(): void
    {
        $user = $this->user();
        $this->travelTo(CarbonImmutable::parse('2026-03-10 05:00'));

        $this->get("/familie/{$user->family_token}")
            ->assertSeeInOrder(['heute im Dienst', 'Dienst läuft', 'noch 3 Std.', 'Mo, 9. März']);
    }

    public function test_calendar_can_be_paged_within_limits(): void
    {
        $user = $this->user();
        $base = "/familie/{$user->family_token}";

        $this->get($base)
            ->assertSee('März 2026')
            ->assertSee('?monat=2026-04', false)
            ->assertSee('?monat=2026-02', false);

        $this->get("{$base}?monat=2026-04")
            ->assertSee('April 2026')
            ->assertSee('Donnerstag, 2. April, 24 h Dienst')
            ->assertSee('Zu heute');

        // Außerhalb des Zeitraums und bei Unsinn bleibt die Seite im erlaubten Bereich.
        $this->get("{$base}?monat=2031-01")->assertOk()->assertSee('März 2027')->assertDontSee('Nächster Monat');
        $this->get("{$base}?monat=1999-01")->assertOk()->assertSee('Februar 2026')->assertDontSee('Vorheriger Monat');
        $this->get("{$base}?monat=abc")->assertOk()->assertSee('März 2026');
    }

    public function test_possible_shifts_are_marked_as_possible(): void
    {
        config(['workbuddy.defaults.rotation_confirm' => true]);
        $user = $this->user();
        $type = $user->shiftTypes()->first();
        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => '2026-03-15',
            'starts_at' => '2026-03-15 07:30:00',
            'ends_at' => '2026-03-16 07:30:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_RULE,
            'status' => Shift::STATUS_PLANNED,
        ]);

        $this->get("/familie/{$user->family_token}")
            ->assertSee('Freitag, 13. März, möglicher Dienst')
            ->assertSee('Sonntag, 15. März, 24 h Dienst')
            ->assertSee('Möglich: 24 h Dienst')
            ->assertSee('Mögliche Tage sind noch nicht bestätigt')
            // Nur der bestätigte Dienst steht oben.
            ->assertSeeInOrder(['Nächster Dienst', 'So, 15. März'])
            ->assertDontSee('Danach');
    }

    public function test_planned_only_hides_sickness_notes_and_duty_details(): void
    {
        $user = $this->user();
        $type = $user->shiftTypes()->first();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-13', 'ends_on' => '2026-03-13', 'note' => 'Grippe']);
        $user->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-03-15', 'ends_on' => '2026-03-15', 'note' => 'Berge']);
        $user->shifts()->create([
            'shift_type_id' => $type->id,
            'date' => '2026-03-19',
            'starts_at' => '2026-03-19 07:30:00',
            'ends_at' => '2026-03-20 07:30:00',
            'credited_minutes' => 960,
            'origin' => Shift::ORIGIN_RULE,
            'status' => Shift::STATUS_PLANNED,
            'note' => 'Geheime Notiz',
            'station' => 'Wache Nord',
            'vehicle' => 'HLF 1',
            'remarks' => 'Besonderes',
        ]);

        $this->get("/familie/{$user->family_token}")
            ->assertOk()
            ->assertDontSee('Krank')
            ->assertDontSee('Grippe')
            ->assertDontSee('Berge')
            ->assertDontSee('Geheime Notiz')
            ->assertDontSee('Wache Nord')
            ->assertDontSee('HLF 1')
            ->assertDontSee('Besonderes')
            // Der Dienst am Krankheitstag steht da wie geplant, der Urlaub ersetzt seinen Dienst.
            ->assertSee('Freitag, 13. März, 24 h Dienst')
            ->assertSee('Sonntag, 15. März, Urlaub')
            ->assertSeeInOrder(['Nächster Dienst', 'Mi, 11. März', 'Danach', 'Fr, 13. März', 'Di, 17. März', 'Do, 19. März'])
            ->assertDontSee('So, 15. März');
    }

    public function test_without_planned_only_sickness_is_shown_but_notes_stay_hidden(): void
    {
        $user = $this->user();
        $user->forceFill(['family_planned_only' => false])->save();
        $user->absences()->create(['type' => 'krank', 'starts_on' => '2026-03-13', 'ends_on' => '2026-03-13', 'note' => 'Grippe']);

        $this->get("/familie/{$user->family_token}")
            ->assertSee('Freitag, 13. März, Krank')
            ->assertDontSee('Grippe')
            ->assertSeeInOrder(['Nächster Dienst', 'Mi, 11. März', 'Danach', 'So, 15. März'])
            ->assertDontSee('Fr, 13. März');
    }

    public function test_only_the_family_link_opens_the_page(): void
    {
        $user = $this->user();
        $token = $user->family_token;

        $this->get('/familie/'.str_repeat('a', 48))->assertNotFound();
        // Der eigene Abo-Link zeigt alles und öffnet die Übersicht nicht.
        $this->get("/familie/{$user->calendar_token}")->assertNotFound();

        $this->actingAs($user)->delete('/einstellungen/familien-link')->assertRedirect();
        auth()->logout();

        $this->get("/familie/{$token}")->assertNotFound();
    }

    public function test_settings_offer_the_page_link(): void
    {
        $user = $this->user();

        $this->actingAs($user)->get('/einstellungen')
            ->assertOk()
            ->assertSee(route('family', ['token' => $user->family_token]));
    }

    public function test_page_uses_the_design_of_its_owner(): void
    {
        $user = $this->user();
        $user->forceFill(['theme' => 'rot', 'appearance' => 'dunkel'])->save();

        $this->get("/familie/{$user->family_token}")->assertSee('data-theme="rot" data-mode="dunkel"', false);
    }
}
