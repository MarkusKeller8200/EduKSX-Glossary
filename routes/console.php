<?php

use Illuminate\Support\Facades\Schedule;

// Geplante Aufgaben; im Betrieb ausgeführt vom Dienst «scheduler» (docker/compose.prod.yaml)

// Löschfristen (#41, #42): täglich nachts
Schedule::command('glossary:loeschfristen')->dailyAt('03:15')->withoutOverlapping();

// Fehlgeschlagene Mail-Aufträge nach 30 Tagen entfernen (Löschkonzept)
Schedule::command('queue:prune-failed', ['--hours' => 720])->dailyAt('03:30');

// Kopie der Datenbank für die Sicherung ausser Haus (#197): täglich vor dem Dienst «backup» (02:30)
Schedule::command('glossary:sicherung')->dailyAt('02:15')->withoutOverlapping();

// Automatische Updates nach Richtlinie (#178): stündlich prüfen, ausgeführt nur im eingestellten Zeitfenster
Schedule::command('glossary:updates-pruefen')->hourlyAt(5)->withoutOverlapping();
// Abgleich mit dem Master (#180, A10): stündlich; ohne Einschalten passiert nichts
Schedule::command('glossary:abgleich')->hourlyAt(25)->withoutOverlapping();

// Einsammeln Stufe 4 (#438): Quellen täglich beobachten, Paten am 1. des Monats auf Fälliges hinweisen
Schedule::command('glossary:quellen-beobachten')->dailyAt('04:40')->withoutOverlapping();
Schedule::command('glossary:paten-hinweis')->monthlyOn(1, '07:10')->withoutOverlapping();
// KI-Recherche für Kandidaten (#605): wöchentlich, nur wenn eingerichtet
Schedule::command('glossary:ki-recherche')->weeklyOn(1, '03:50')->withoutOverlapping();

// Brücke (#760): eduksx/core übergibt Schalter als `['--expire' => true]`. Laravel macht daraus `--expire='1'`, und der
// Befehl bricht ab, weil der Schalter keinen Wert annimmt. Betroffen sind alle Aufräumbefehle des Core im Zeitplan. Ein
// Wert '1' in Anführungszeichen entsteht nur aus `true` (Zahlen stehen ohne), darum hier wieder der blosse Schalter.
// Entfällt mit EduKSX-Core #401, sobald eduksx/core die Schalter ohne Wert übergibt; ZeitplanTest prüft alle Aufrufe.
foreach (Schedule::events() as $event) {
    if (is_string($event->command) && str_contains($event->command, ' eduksx:')) {
        $event->command = (string) preg_replace('/(\s--[a-z][a-z-]*)=(["\'])1\2(?=\s|$)/', '$1', $event->command);
    }
}
