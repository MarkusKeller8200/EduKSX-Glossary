<?php

use App\Access\Sso\IdentLinkEffects;
use Illuminate\Support\Facades\Schedule;

// Geplante Aufgaben; im Betrieb ausgeführt vom Dienst «scheduler» (docker/compose.prod.yaml)

// Löschfristen (#41, #42): täglich nachts
Schedule::command('glossary:loeschfristen')->dailyAt('03:15')->withoutOverlapping();

// Organisations-Admins mit Ident-Konto ruhen (#186): auch Konten, die schon vor dem Einschalten verknüpft waren
Schedule::call(fn (): int => IdentLinkEffects::restAll() + IdentLinkEffects::endDormant())->dailyAt('04:12')->name('glossary-ident-admins')->withoutOverlapping();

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
