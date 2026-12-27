<?php

namespace Tests\Feature;

use App\Actions\SetUpNewUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $user = User::factory()->create();
        (new SetUpNewUser)($user, CarbonImmutable::today());

        return $user;
    }

    public function test_pages_require_a_login(): void
    {
        foreach (['/', '/dienste', '/abwesenheiten', '/einstellungen', '/einstellungen/dienstarten', '/einstellungen/rotation'] as $path) {
            $this->get($path)->assertRedirect('/anmelden');
        }
    }

    public function test_pages_stay_out_of_the_browser_cache(): void
    {
        // Sonst legt Safari die Seite beim Zurückwischen aus dem Seitenspeicher hin,
        // und die installierte App reagiert auf dem iPhone nicht mehr auf Antippen.
        $user = $this->user();

        $this->get('/einstellungen')->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($user)->get('/einstellungen')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('event.persisted', false);

        // Das Kalender-Abo ist eine Datei und bleibt, wie es ist.
        $feed = $this->get("/kalender/{$user->calendar_token}.ics")->assertOk();
        $this->assertStringNotContainsString('no-store', (string) $feed->headers->get('Cache-Control'));
    }

    public function test_there_is_no_self_registration(): void
    {
        $this->get('/register')->assertNotFound();
        $this->get('/registrieren')->assertNotFound();
    }

    public function test_user_can_log_in_and_sees_all_pages(): void
    {
        $user = $this->user();

        $this->post('/anmelden', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/');

        foreach (['/', '/dienste', '/abwesenheiten', '/einstellungen', '/einstellungen/dienstarten', '/einstellungen/rotation'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        $user = $this->user();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/anmelden', ['email' => $user->email, 'password' => 'falsch'])->assertSessionHasErrors('email');
        }

        $this->post('/anmelden', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_cannot_touch_data_of_another_user(): void
    {
        $owner = $this->user();
        $other = $this->user();

        $absence = $owner->absences()->create(['type' => 'urlaub', 'starts_on' => '2026-05-01', 'ends_on' => '2026-05-03']);
        $type = $owner->shiftTypes()->first();
        $rule = $owner->rotationRules()->first();

        $this->actingAs($other);
        $this->delete("/abwesenheiten/{$absence->id}")->assertNotFound();
        $this->put("/abwesenheiten/{$absence->id}", ['type' => 'krank', 'starts_on' => '2026-05-01', 'ends_on' => '2026-05-03'])->assertNotFound();
        $this->put("/einstellungen/dienstarten/{$type->id}", ['name' => 'X', 'short' => 'X', 'starts_at' => '08:00', 'duration_hours' => 8, 'credited_hours' => 8])->assertNotFound();
        $this->post("/einstellungen/dienstarten/{$type->id}/archiv")->assertNotFound();
        $this->delete("/einstellungen/rotation/{$rule->id}")->assertNotFound();

        $this->assertSame('urlaub', $absence->fresh()->type);
        $this->assertNotNull($rule->fresh());
    }

    public function test_absence_and_shift_type_can_be_saved(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $this->post('/abwesenheiten', ['type' => 'bu', 'starts_on' => '2026-05-04', 'ends_on' => '2026-05-04'])->assertRedirect('/abwesenheiten');
        $this->post('/abwesenheiten', ['type' => 'urlaub', 'starts_on' => '2026-05-10', 'ends_on' => '2026-05-08'])->assertSessionHasErrors('ends_on');
        $this->assertSame(1, $user->absences()->count());

        $this->post('/abwesenheiten', ['type' => 'fortbildung', 'starts_on' => '2026-06-01', 'ends_on' => '2026-06-02', 'overnight' => '1']);
        $this->post('/abwesenheiten', ['type' => 'urlaub', 'starts_on' => '2026-07-01', 'ends_on' => '2026-07-02', 'overnight' => '1']);
        $this->assertSame('Lehrgang mit Übernachtung', $user->absences()->where('type', 'fortbildung')->first()->label());
        $this->assertSame('Urlaub', $user->absences()->where('type', 'urlaub')->first()->label());

        $this->post('/einstellungen/dienstarten', ['name' => 'Nachtdienst', 'short' => 'N', 'starts_at' => '19:00', 'duration_hours' => '12', 'credited_hours' => '10.5'])
            ->assertRedirect('/einstellungen/dienstarten');
        $type = $user->shiftTypes()->where('name', 'Nachtdienst')->first();
        $this->assertSame(720, $type->duration_minutes);
        $this->assertSame(630, $type->credited_minutes);
    }

    public function test_design_can_be_chosen_and_is_applied(): void
    {
        $user = $this->user();
        $this->actingAs($user);

        $this->put('/einstellungen/design', ['theme' => 'sand', 'appearance' => 'dunkel'])->assertRedirect();
        $this->get('/')->assertSee('data-theme="sand" data-mode="dunkel"', false);
        $this->put('/einstellungen/design', ['theme' => 'lila', 'appearance' => 'hell'])->assertSessionHasErrors('theme');
    }
}
