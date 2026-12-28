@extends('layouts.app')

@section('title', 'Betriebsvereinbarung')

@php
    $t = fn (string $key) => $rules->text($key);
    $credit = $t('shift_credit_hours');
    $holidayShift = rtrim(rtrim(number_format($rules->number('holiday_credit_hours') + $rules->number('shift_credit_hours'), 2, ',', '.'), '0'), ',');
    // Ein Drittel von 24 Stunden.
    $third = '8';

    /*
     | Jeder Abschnitt: Anker, Titel, Kurzfassung, Punkte, „In der App" und die Fundstelle
     | in der Betriebsvereinbarung. Zahlen kommen aus den Regelwerten.
     */
    $sections = [
        ['jahr', 'Jahresarbeitszeit', "Du schuldest im Jahr {$t('annual_target_hours')} Stunden Arbeitszeit. Das sind {$t('shifts_per_year')} Schichten.", [
            "Im Dienst bist du rund {$t('annual_presence_hours')} Stunden im Jahr. Ein Drittel davon ist volle Arbeit und zählt ganz, ein Drittel Bereitschaft und ein Drittel Ruhezeit an der Wache zählen je zur Hälfte.",
            "So werden aus 24 Stunden Dienst {$credit} Stunden Arbeitszeit.",
            'Alles, was du auf Weisung oder im Einvernehmen leistest, wird auf das Jahresarbeitszeitkonto gebucht, bis das Soll erfüllt ist.',
            'In Teilzeit sinken Soll und Bezugsgrößen im gleichen Verhältnis.',
        ], 'Das Stundenkonto zeigt Soll, Gebuchtes, Geplantes und was bis Jahresende noch offen ist. Der Livemonitor rechnet dazu hoch, wo du zum Jahresende landest: Monate ohne Dienstplan schätzt er mit deinem eigenen Schnitt der letzten Monate, ohne genug Daten mit dem Wert aus den Regeln.', '4.1, 5.2'],

        ['ampel', 'Ampelmodell', 'Die Ampel zeigt, ob du mit deinen Stunden auf Kurs zum Jahressoll bist.', [
            "Gerechnet wird mit dem, was gebucht und im Monatsplan vorgesehen ist. Dann die Frage: Welchen Schnitt brauchst du in jedem verbleibenden Monat, um das Soll zu erreichen? Urlaubsschichten und Feiertage zählen dabei mit.",
            "Grün: Es reichen bis zu {$t('ampel_green_hours')} Stunden je Monat (10 Schichten). Das Konto ist im Soll, du wirst regulär verplant.",
            "Gelb: Es reichen bis zu {$t('ampel_yellow_hours')} Stunden je Monat (10,5 Schichten). Geringes Minus. Der Dienstplaner weist dich darauf hin und berät mit dir, wie du zurück in Grün kommst.",
            "Rot: Du brauchst mehr als {$t('ampel_yellow_hours')} Stunden je Monat. Die Dienstplaner greifen in deine Freizeitplanung ein und hören dich dazu möglichst an. Tauschen geht nur noch eins zu eins (Dienst gegen Dienst, frei gegen frei). Du wirst vorrangig eingeplant, bis zu zwölfmal im Monat im 24-Stunden-Dienst.",
            'Freiwilligendienste und Gleitzeit spielen für die Ampel keine Rolle.',
        ], 'Das Stundenkonto zeigt deine Phase und den Schnitt, den du noch brauchst. Monate, in denen schon Dienste eingetragen sind, gelten als geplant.', '5.2, 6.3'],

        ['jahresende', 'Konten und Jahresende', 'Es gibt vier Konten. Abgerechnet wird nach dem Jahresende.', [
            'Jahresarbeitszeitkonto: alles, was aufs Jahressoll zählt.',
            "Freiwilligendienst-Konto: je Freiwilligendienst der Dienst plus 2 Stunden. Es beeinflusst weder Ampel noch Dienstplanung. Unterm Jahr gibt es weder Abbau noch Auszahlung.",
            'Nach dem Jahresende werden Jahreskonto und Freiwilligendienst-Konto miteinander verrechnet.',
            "Bleibt ein Plus, gehen {$t('overtime_transfer_percent')} Prozent ins Überstundenkonto. Der Rest ist dein Einstieg ins Ranking der Dienstplaner fürs Folgejahr. Ein fälliger Überstundenzuschlag kommt einmalig mit der nächsten Abrechnung.",
            "Bleibt ein Minus, das du selbst verursacht hast, wird es vom Entgelt einbehalten. Bis zu {$t('carry_over_shifts')} Schichten kannst du auf Wunsch ins Folgejahr mitnehmen und bis 31. März ausgleichen. Den Wunsch schickst du in Textform bis 30. November an deinen Wachabteilungsleiter.",
            "Überstundenkonto: Auf Antrag Freizeit, Auszahlung oder Übertrag ins Lebensarbeitszeitkonto. Abbau bis 31. Dezember des Folgejahres, sonst wird ausgezahlt. Auch hier dürfen bis zu {$t('carry_over_shifts')} Schichten bis 31. März mit, wenn du es bis 30. November meldest.",
            'Musst du wegen eines Eilfalls länger bleiben als bis zum Dienstende, geht diese Zeit ins Überstundenkonto. Dafür stellst du sofort einen Antrag auf Mehrarbeit.',
            'Gleitzeitkonto: siehe Gleitzeit.',
        ], 'Das Stundenkonto rechnet vor, wie die Saldierung am Jahresende nach heutigem Stand ausgeht. Ein Überstundenkonto über mehrere Jahre führt die App noch nicht.', '5.1 bis 5.4'],

        ['dienstarten', 'Dienstarten und was sie zählen', "Ein 24-Stunden-Dienst zählt {$credit} Stunden, ein Tagesdienst pauschal {$t('day_duty_hours')}.", [
            "24-Stunden-Dienst: {$credit} Stunden ({$third} Stunden Vollarbeit ganz, {$third} Stunden Bereitschaft und {$third} Stunden Ruhezeit je zur Hälfte).",
            "Tagesdienst: pauschal {$t('day_duty_hours')} Stunden auf dem Jahreskonto. Die echte Stempelzeit läuft über das Gleitzeitkonto.",
            "Lehrgang, Seminar, Dienstreise: wie ein Tagesdienst, also {$t('day_duty_hours')} Stunden je tatsächlichem Lehrgangstag.",
            'Verfügerdienst: Du hältst dich von 6:30 bis 8:30 Uhr bereit. Die Wache kann dich auch schon am Vortag bis 20 Uhr abrufen. Wirst du nicht gebraucht, hast du frei und bekommst 2 Stunden. Wirst du gebraucht, trittst du den Dienst an und bekommst den Dienst plus 1 Stunde.',
            'Freiwilligendienst: kommt vor dem Verfüger zum Zug. Du trittst so schnell wie möglich an, spätestens nach Fahrzeit plus 90 Minuten. Gutgeschrieben wird der Dienst plus 2 Stunden, und zwar auf dem Freiwilligendienst-Konto, nicht auf dem Jahreskonto. Ob daraus Überstunden werden, zeigt sich erst am Jahresende.',
            'Splittdienst: Zwei teilen sich eine 24-Stunden-Schicht. Vollarbeit zählt ganz, Bereitschaft und Ruhe je zur Hälfte. Maßgeblich ist der Rahmendienstplan der Hausordnung.',
        ], 'Jede Dienstart bringt ihre Stunden mit. Beim Splittdienst trägst du die bewertete Zeit je Dienst selbst ein. Freiwilligendienste laufen auf ein eigenes Konto.', '4.2'],

        ['urlaub', 'Urlaub', "Du hast {$t('vacation_shifts')} Urlaubsschichten im Jahr. Jede zählt {$credit} Stunden.", [
            'Du beantragst einen Zeitraum nach dem Kalender. Abgezogen werden nur die Schichten, die du in dieser Zeit nach dem Jahresdienstplan hättest.',
            "Urlaub gibt es nur in Blöcken ab {$t('vacation_block_min_shifts')} Schichten. Ein Block im Jahr muss mindestens 14 Tage am Stück lang sein.",
            'Am Tag vor dem ersten Urlaubstag gibt es keinen 24-Stunden-Dienst, damit du nicht in den Urlaub hineinarbeitest. Tagesdienst, Dienstreise oder der erste Teil eines Splittdienstes sind möglich.',
            'Den Jahresurlaub beantragst du vom 1. September bis 15. Oktober des Vorjahres in Textform mit dem Vordruck. Wer das versäumt, kann von den Dienstplanern frei verplant werden.',
            'Feiertage sind nicht automatisch dienstfrei. Willst du an einem Feiertag frei haben, an dem du Dienst hättest, brauchst du dafür eine Urlaubsschicht.',
            'Der Jahresurlaub wird komplett verplant. Verbindlich ist der Plan erst mit Zustimmung des Betriebsrats, danach bekommst du ihn in Textform.',
            'Wer zuerst zum Zug kommt, wenn sich Wünsche überschneiden: erst zählt die Zahl der eingebrachten Urlaubsschichten, dann die der BU-Tage, dann die Absprache untereinander.',
        ], 'Bei einem Urlaub zählt die App die Schichten deiner Rotationsregel (dein Jahresplan) im Zeitraum und bucht sie aufs Konto. Stimmt die Zahl nicht, trägst du sie selbst ein. Die App warnt bei zu kleinen Blöcken, bei einem Dienst am Vortag und wenn der Urlaub aufgebraucht ist. Der Urlaubsplaner sucht die Fenster, in denen deine Schichten die meisten freien Tage bringen.', '4.3, 6.2, Anlage Urlaub'],

        ['herausholen', 'Das Beste herausholen', 'Wie du aus Urlaub, BU-Tagen und Wünschen möglichst viel freie Zeit machst.', [
            "Beantrage den Urlaub immer über die ganze freie Strecke: vom zweiten Tag nach deinem letzten Plandienst bis zum Tag vor dem nächsten. Gezahlt werden nur die Planschichten dazwischen, aber nur im beantragten Zeitraum bist du sicher nicht verplanbar.",
            'Nimm ganze Dienstpaare. Im Schema Dienst, Ruhe, Dienst, drei Tage Ruhe bringen vier Schichten (zwei Paare) 14 Urlaubstage, drei Schichten 10.',
            "Der Pflichtblock von {$t('vacation_long_block_days')} Tagen kostet so nur vier Schichten.",
            'Ein BU-Tag lohnt sich auf einer Planschicht direkt vor oder nach dem Urlaub: Er hält die Tage bis zum nächsten Plandienst mit frei. BU-Tage auf Tagen, die ohnehin frei sind, sichern diese Tage nur ab.',
            'Jede Planschicht, die auf einen BU-Tag fällt, kostet einen Freiwunsch 1 in dem Monat und bringt keine Stunden. Die leistest du an anderen Tagen.',
            'Reicht der Urlaub über einen Monatswechsel, gehen BU-Tage davor und danach.',
            'Bei Überschneidungen zählt zuerst die Zahl der eingebrachten Urlaubsschichten, dann die der BU-Tage. Für begehrte Zeiten wie Ferien also den großen Block mit BU-Tagen einreichen.',
            'Sperrtage kosten keinen Freiwunsch. Gib sie schon mit der Jahresplanung an und nimm den einen, der auf einen Feiertagsblock darf, für den wichtigsten Tag.',
            'Freiwünsche zählen nur schriftlich und nur bis zur Frist. Ein freies Wochenende gibt es nur auf Wunsch.',
            'Ein gut gefülltes Jahreskonto hilft doppelt: In der Grün-Phase darfst du eine Schicht einseitig abgeben, und bei zu vielen Wünschen für Weihnachten, Silvester oder Karneval entscheidet der Kontostand.',
            'Bis 30. November in Textform melden, wenn Plus oder Minus bis zu drei Schichten ins Folgejahr mit sollen.',
        ], 'Der Urlaubsplaner rechnet die Fenster aus deinem Jahresplan und trägt sie als geplant ein. Unter Freiwünsche planst du die Monate vor und siehst deine Quote.', '4.3, 6.2, 6.3, 6.5, Anlagen Urlaub und Freiwünsche'],

        ['bu', 'BU-Tage (Blockierungstage)', "Bis zu {$t('bu_days')} Kalendertage im Jahr, an denen du rund um deinen Urlaub nicht verplant wirst.", [
            'BU-Tage hängen immer direkt an einem Urlaub.',
            "Je Kalendermonat höchstens {$t('bu_days_in_row')} Tage am Stück, vor oder nach dem Urlaub. Geht der Urlaub über mehrere Monate, auch davor und danach.",
            'BU-Tage bringen keine Stunden. Schichten, die dadurch ausfallen, werden mit den Freiwünschen 1 verrechnet. Die Beispiele der Vereinbarung: zwei BU-Tage in Folge kosten einen Freiwunsch 1, drei kosten zwei.',
            'Du gibst sie einmal im Jahr zusammen mit der Urlaubsplanung ab. Eine Garantie gibt es nicht.',
        ], 'Der Urlaubsplaner schlägt BU-Tage passend zum Urlaub vor und zeigt, wie viele Planschichten darauf fallen. Das Stundenkonto zählt mit und meldet, wenn einer nicht an einem Urlaub hängt oder es zu viele werden.', 'Anlage Urlaub'],

        ['feiertage', 'Feiertage', "Für jeden Feiertag bekommst du {$t('holiday_credit_hours')} Stunden gutgeschrieben, egal ob du Dienst hast.", [
            match ($rules->int('holiday_last_weekday')) {
                5 => 'Gesetzliche Feiertage zählen in deinen Regelwerten von Montag bis Freitag.',
                6 => 'Gesetzliche Feiertage zählen in deinen Regelwerten von Montag bis Samstag.',
                default => 'Gesetzliche Feiertage zählen an jedem Wochentag, auch am Sonntag.',
            },
            'Das gilt auch für Heiligabend, Silvester und Rosenmontag.',
            $rules->number('holiday_worked_extra_hours') > 0
                ? "Hast du an so einem Tag Dienst, zählt der Dienst zusätzlich ganz normal, und für eine 24-Stunden-Schicht kommen noch einmal {$t('holiday_worked_extra_hours')} Stunden dazu."
                : "Hast du an so einem Tag einen 24-Stunden-Dienst, zählt er zusätzlich ganz normal. Zusammen sind das {$holidayShift} Stunden: {$t('holiday_credit_hours')} für den Feiertag, {$credit} für den Dienst.",
        ], 'Die Feiertage stehen im Kalender und werden im Stundenkonto automatisch gutgeschrieben.', '4.3'],

        ['krank', 'Krankheit', 'Krank zählt so, wie du im Dienstplan eingeteilt warst.', [
            'Maßgeblich ist der genehmigte Dienstplan zu Beginn der Krankheit. Dauert sie länger, als der Monatsplan reicht, gilt der langfristige Plan.',
            'Freischichten, die im Plan standen (Ruhetage, Sperrtage, genehmigte Freiwünsche), gelten als gewährt. Sie werden nicht nachgeholt.',
        ], 'Bei „Krank" zählt die App die Schichten deines Dienstrhythmus im Zeitraum. Stimmt die Zahl nicht, trägst du sie selbst ein.', '4.4'],

        ['sperrtage', 'Sperrtage und Freiwünsche', "Du hast {$t('lock_days')} Sperrtage im Jahr: freie Tage, die du fest einplanst.", [
            'Ein Sperrtag wird berücksichtigt, wenn kein zwingender betrieblicher Grund dagegen spricht. Er ist für dich bindend: Wirst du krank oder kannst ihn nicht nehmen, gibt es keinen Ersatz.',
            'Nur einer deiner Sperrtage darf auf einen dieser Tage fallen: Silvester und Neujahr, Heiligabend und die Weihnachtstage, Karneval (Weiberfastnacht bis Aschermittwoch), Christi Himmelfahrt, 30. April und 1. Mai, Pfingsten (Samstag bis Montag), Ostern (Karfreitag bis Ostermontag).',
            "Freiwunsch 1: bis zu {$t('free_wish_1_shifts')} Schichten. Freiwunsch 2: im Schnitt {$t('free_wish_2_shifts')} Schichten, abhängig von der Ampel. Für andere Gruppen und Führungsdienste gelten andere Mengen.",
            'Möchtest du im nächsten Monat ein freies Wochenende, musst du es rechtzeitig als Freiwunsch abgeben. Sonst gilt: kein Wunsch.',
        ], 'Sperrtage trägst du als Abwesenheit ein, das Stundenkonto zählt sie. Freiwünsche planst du je Monat vor, mit Frist, Stand und Auswertung. Die Mengen stellst du in den Regelwerten ein.', 'Anlage Freiwünsche'],

        ['planung', 'Dienstplanung', "Geplant werden {$t('month_min_shifts')} bis {$t('month_max_shifts')} Schichten im Monat, mit Zustimmung des Betriebsrats bis {$t('month_max_shifts_council')}.", [
            'Geplant wird in drei Stufen: langfristig (Jahr), mittelfristig (Monat) und kurzfristig (Tag).',
            'Der Jahresplan folgt dem Schema Dienst, Ruhe, Dienst, Ruhe, Ruhe, Ruhe. Jede Gruppe hat einen eigenen Aufsetzpunkt. Er ist die Grundlage für den Urlaub, der Monatsplan weicht davon ab.',
            "Übers Jahr müssen es {$t('shifts_per_year')} Schichten werden. Am Jahresende darf planerisch keine übrig sein.",
            "Weniger als {$t('month_min_shifts')} Schichten im Monat (24-Stunden- und Tagesdienste, ohne Verfüger) gibt es nur auf deinen eigenen, schriftlichen Wunsch. Nachgeholt wird das nicht automatisch.",
            'Der Monatsplan kommt bis zum 15. des Vormonats in Textform. Wünsche gibst du bis zum 1. des Vormonats ab, per Formular oder E-Mail. Mündliche Wünsche zählen nicht, einen Anspruch gibt es nicht.',
            'Bevorzugt eingeplant wird, wer nach der Bringschichtprognose noch am meisten Stunden leisten muss und die nötige Qualifikation hat. Wochenenden und Feiertage sollen gleichmäßig verteilt werden.',
            'Spätestens nach 10 Schichten in Folge muss eine Freischicht geplant werden, auch über den Monatswechsel.',
            'Gibt es für Silvester, Neujahr, Weihnachten oder Karneval zu viele Freiwünsche, entscheidet der Stand des Jahreskontos.',
            'Nach dem Monatsplan wird nur noch aus wichtigem Grund geändert, etwa bei Krankheit, oder aus privaten Gründen wie einem Tausch. Den Tagesdienstplan macht der Wachabteilungsleiter am Tag der Schicht davor.',
            'Lehrgänge fließen in den Monatsplan ein, wenn sie bis zum Ersten des Vormonats gemeldet sind.',
            'Bei Streit entscheidet zuerst der Wachabteilungsleiter. Auf deinen Wunsch kommt der Betriebsrat dazu.',
        ], 'Das Stundenkonto zeigt je Monat deine Schichten und markiert Monate außerhalb der Spanne.', '6.1 bis 6.4'],

        ['tausch', 'Diensttausch', 'Tauschen geht im Planungsmonat, auch über Wachabteilungen hinweg.', [
            'Voraussetzungen: Ihr erfüllt beide die nötige Funktion, die gesetzlichen Ruhezeiten passen und der Wachabteilungsleiter stimmt zu. Der Antrag läuft über einen elektronischen Beleg.',
            'Gibst du eine Schicht nur ab, ohne eine zurückzunehmen, musst du nach dem Ampelmodell in der Grün-Phase sein.',
        ], 'Für getauschte Dienste gibt es die Dienstart „Tauschdienst".', '6.5'],

        ['gleitzeit', 'Gleitzeit und Zeitnachweis', "Bei 24-Stunden-Diensten kannst du bis zu {$t('flex_minutes')} Minuten Gleitzeit aufbauen.", [
            'Das gilt für Zeit, die du beim Dienstwechsel über die 24 Stunden hinaus bleibst, im Fenster von 7:00 bis 7:30 Uhr.',
            'Für Tagesdienste gilt die eigene Regelung zur gleitenden Arbeitszeit.',
            'Zeitnachweise sind erst verbindlich, wenn die tarifliche Ausschlussfrist abgelaufen ist. Bis dahin sind Korrekturen möglich. Salden stehen täglich in Stunden und am Monatsende auch in Schichten.',
        ], 'Die App führt bisher kein Gleitzeitkonto.', '5.5, 5.6'],
    ];
@endphp

@section('content')
    @include('partials.page-header', ['title' => 'Betriebsvereinbarung', 'lead' => 'Was in deiner Dienststelle vereinbart ist, einfach erklärt, mit deinen Zahlen.'])

    <main class="flex flex-col gap-3">
        @foreach ($sections as [$id, $title, $short, $points, $inApp, $source])
            <details id="{{ $id }}" class="card group scroll-mt-4 p-0!">
                <summary class="flex cursor-pointer list-none items-start gap-3 p-5 [&::-webkit-details-marker]:hidden">
                    <span class="flex min-w-0 flex-col gap-1">
                        <span class="text-lg font-bold">{{ $title }}</span>
                        <span class="text-[15px] text-muted">{{ $short }}</span>
                    </span>
                    <span class="mt-1 ml-auto flex transition-transform group-open:rotate-90">@include('partials.chevron')</span>
                </summary>
                <div class="flex flex-col gap-3 px-5 pb-5">
                    <ul class="flex flex-col gap-2 text-[15px]">
                        @foreach ($points as $point)
                            <li class="flex gap-2.5"><span class="mt-[9px] size-1.5 flex-none rounded-full bg-fg" aria-hidden="true"></span><span>{{ $point }}</span></li>
                        @endforeach
                    </ul>
                    <p class="rounded-2xl bg-soft px-4 py-3 text-sm"><span class="font-bold">In der App:</span> {{ $inApp }}</p>
                    <p class="text-xs text-muted">Grundlage: Betriebsvereinbarung, {{ $source }}</p>
                </div>
            </details>
        @endforeach

        <section class="card flex flex-col gap-2">
            <h2 class="text-lg">Feiertage {{ now()->year }}</h2>
            <p class="text-[15px] text-muted">
                {{ collect($holidays)->filter(fn ($holiday) => $holiday->credited)->map(fn ($holiday) => $holiday->name.' ('.$holiday->date->isoFormat('D.M.').')')->implode(', ') }}
            </p>
            @if ($rules->state() === null)
                <p class="text-sm text-muted">Bisher nur bundesweite Feiertage. <a class="font-semibold underline" href="{{ route('rules.edit') }}#feiertage">Bundesland einstellen</a></p>
            @endif
        </section>

        <section class="card flex flex-col gap-2">
            <h2 class="text-lg">Noch nicht enthalten</h2>
            <p class="text-[15px] text-muted">Der Rahmendienstplan für die Bewertung von Splittdiensten liegt der App noch nicht vor. Bis dahin trägst du die bewertete Zeit je Splittdienst selbst ein.</p>
        </section>

        <section class="list">
            <a href="{{ route('rules.edit') }}" class="row">
                <span class="text-[15px] font-semibold">Regelwerte ändern</span>
                <span class="ml-auto text-[15px] text-muted">deine Zahlen</span>
                @include('partials.chevron')
            </a>
            <a href="{{ route('account.index') }}" class="row">
                <span class="text-[15px] font-semibold">Stundenkonto</span>
                @include('partials.chevron')
            </a>
        </section>

        <p class="mx-1 text-sm text-muted">Das ist eine Zusammenfassung in eigenen Worten. Im Zweifel gilt der Wortlaut der Betriebsvereinbarung und des Tarifvertrags.</p>
    </main>

    <script>
        // Ein Link mit Anker klappt den passenden Abschnitt auf.
        (() => {
            const open = () => {
                const target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
                if (target && target.tagName === 'DETAILS') { target.open = true; target.scrollIntoView(); }
            };
            addEventListener('hashchange', open);
            open();
        })();
    </script>
@endsection
