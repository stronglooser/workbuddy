<?php

namespace App\Console\Commands;

use App\Actions\SetUpNewUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateUser extends Command
{
    protected $signature = 'workbuddy:benutzer
        {email? : E-Mail-Adresse für die Anmeldung}
        {--name= : Anzeigename}
        {--erster-dienst= : Tag des ersten Regeldienstes (JJJJ-MM-TT)}
        {--passwort= : Nur für Skripte und Tests; sonst wird das Passwort verdeckt abgefragt}';

    protected $description = 'Legt ein Benutzerkonto an. Eine Selbstregistrierung gibt es nicht.';

    public function handle(SetUpNewUser $setUp): int
    {
        $email = $this->argument('email') ?? text('E-Mail-Adresse', required: true);
        $name = $this->option('name') ?? text('Name', required: true);
        $firstDay = $this->option('erster-dienst') ?? text(
            label: 'Tag eines Regeldienstes (JJJJ-MM-TT)',
            default: now()->format('Y-m-d'),
            hint: 'Ab diesem Tag zählt das Muster: ein Tag Dienst, ein Tag frei. Später in der App änderbar.',
        );
        $password = $this->option('passwort') ?? password('Passwort (mindestens 12 Zeichen)', required: true);

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'erster_dienst' => $firstDay, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'name' => ['required', 'string', 'max:255'],
                'erster_dienst' => ['required', 'date_format:Y-m-d'],
                'password' => ['required', Password::min(12)],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::create(['name' => $name, 'email' => $email, 'password' => $password]);
        $setUp($user, CarbonImmutable::parse($firstDay));

        $this->info("Konto für {$user->email} angelegt.");

        return self::SUCCESS;
    }
}
