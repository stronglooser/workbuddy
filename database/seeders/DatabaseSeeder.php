<?php

namespace Database\Seeders;

use App\Actions\SetUpNewUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Erfundenes Beispielkonto für die lokale Entwicklung. Keine echten Daten.
     */
    public function run(): void
    {
        $user = User::factory()->create([
            'name' => 'Alex Beispiel',
            'email' => 'demo@example.com',
            'password' => 'beispiel-passwort-1',
        ]);

        (new SetUpNewUser)($user, CarbonImmutable::today()->startOfMonth());
    }
}
