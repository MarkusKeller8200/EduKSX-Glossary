# Konzept: Anleitung, Neuigkeiten und Release-Notes automatisch nachführen (#671)

Stand: 2026-12-14 (nach 0.22.0) · Status: **IN ARBEIT**

Ein Konzept ist eine Entscheidungsgrundlage, keine Freigabe: umgesetzt wird erst, was als Issue mit `_1 bereit`
freigegeben ist. Pilot für alle EduKSX-Module; was sich bewährt, geht danach in den GitHub-Blueprint.

## 1. Ziel

Auftrag Projektverantwortliche:r im Chat (14.12.2026): Zu jeder Version sollen ohne Handarbeit entstehen:

1. **Neuigkeiten für Benutzer:innen** – was sich geändert hat, in einfacher Sprache. Die Anwendung zeigt sie selbst
   an, ohne Umweg über GitHub; zusätzlich als Webseite.
2. **Anleitung für Benutzer:innen** – vollständig, mit allen Funktionen und aktuellen Bildschirmfotos, mit Suche und
   mit Sprungmarken: Die Hilfe-Schaltfläche einer Seite öffnet das Kapitel, das genau diese Seite erklärt.
   In der Anwendung und als Webseite.
3. **Release-Note für Entwickler:innen** – technisch, mit Links zu Issues, Pull Requests und Tag. Bleibt auf GitHub.
4. **Übersicht über den KI-Verbrauch** – Tokens je Lauf und Stand der Läufe, nur für Projektverantwortliche:r.

Heute ist das Handarbeit und hinkt nach (Beispiel: README «Funktionen (Stand 0.17.0)» bei Version 0.22.0).

**Nichtziele:** Veröffentlichung durch KI ohne Prüfung (alles kommt als Pull Request); Anleitung für Entwickler:innen
oder Selbst-Hostende (bleibt in `docs/`); Übersetzungen; Beiträge für soziale Medien (spätere Stufe).

## 2. Ablauf

1. Projektverantwortliche:r legt wie bisher den PR «Version X.Y.Z» an (`release.py set X.Y.Z --commit`).
2. Der Workflow **«Doku vorbereiten»** startet für diesen PR (oder von Hand):
    - fotografiert mit Playwright alle Seiten der Anwendung, öffentliche Seiten auf **prod**, Seiten mit Anmeldung auf
      **test** (E6), je Desktop und Mobil;
    - lässt Claude aus dem CHANGELOG-Abschnitt der Version die **Neuigkeiten** in einfacher Sprache schreiben;
    - lässt Claude die betroffenen **Kapitel der Anleitung** nachführen (Grundlage: CHANGELOG, Code-Änderungen seit der
      letzten Version, neue Bildschirmfotos);
    - lässt Claude die **Entwickler-Release-Note** schreiben (Zusammenfassung oben, darunter Issues und PRs mit Links);
    - committet alles in denselben PR und schreibt die Token-Zahlen als Artefakt des Laufs.
3. Projektverantwortliche:r prüft im PR Texte und Bilder, korrigiert bei Bedarf und mergt – das ist die einzige
   Freigabe. Danach wie bisher: `release.yml` legt Tag und Release an, der Deploy bringt die Version mit der neuen
   Anleitung auf test und prod, `pages.yml` die Webseite.

Für Benutzer:innen:

- **In der Anwendung:** `/hilfe` bekommt den Reiter «Anleitung» (neben der bestehenden Feldhilfe), `/versionen` zeigt
  über dem technischen Changelog die Neuigkeiten in einfacher Sprache. Jede Seite hat eine Hilfe-Schaltfläche, die
  `/hilfe/anleitung#<kapitel>` öffnet.
- **Als Webseite:** `markuskeller8200.github.io/EduKSX-Glossary/anleitung/` und `…/neuigkeiten/`, mit Volltextsuche.

## 3. Entscheide

| Nr. | Frage                                                    | Optionen                                                                                                                                                                          | Entscheid                                                                                                                                                              | Status                               |
| --- | -------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------ |
| E1  | Wo liegen Anleitung und Neuigkeiten?                     | A: Markdown im Repo (`hilfe/anleitung/*.md`, `hilfe/neuigkeiten/X.Y.Z.md`, Bilder in `hilfe/bilder/`) · B: Datenbank · C: nur Pages                                               | **A** – versioniert, prüfbar im PR, und jede Installation zeigt die Anleitung ihrer eigenen Version (wichtig für Selbst-Hostende, DEC-027)                             | BESCHLOSSEN (14.12.2026)             |
| E2  | Darstellung                                              | A: in der App und auf Pages aus derselben Quelle · B: nur App · C: nur Pages                                                                                                      | **A** (Auftrag 14.12.2026: «gleich beides»)                                                                                                                            | BESCHLOSSEN (14.12.2026)             |
| E3  | Verhältnis zur bestehenden `/hilfe` (Feldhilfe je Rolle) | A: Anleitung als zusätzlicher Reiter · B: Feldhilfe in der Anleitung aufgehen lassen                                                                                              | **A** – Feldhilfe bleibt Nachschlagewerk, Anleitung erklärt Abläufe                                                                                                    | BESCHLOSSEN (14.12.2026)             |
| E4  | Sprungmarken                                             | feste Kapitel-ID je Seite, Zuordnung Route → Kapitel im Kopf jedes Kapitels (`routen:`)                                                                                           | wie beschrieben; ein Test prüft, dass jede Route ein Kapitel hat                                                                                                       | BESCHLOSSEN (14.12.2026)             |
| E5  | Suche                                                    | A: Pagefind (statischer Index, MIT) auf Pages, in der App Filter über Überschriften · B: eigene Suche                                                                             | **A**; Lizenz geprüft: Pagefind MIT, nur im Workflow                                                                                                                   | BESCHLOSSEN (14.12.2026)             |
| E6  | Bildschirmfotos: Umgebung                                | test · dev · prod                                                                                                                                                                 | Öffentliche Seiten von **prod** (nur veröffentlichte Begriffe, keine Personendaten), Seiten mit Anmeldung von **test** (Testkonten, E7) – test hat noch keine Begriffe | BESCHLOSSEN (14.12.2026)             |
| E7  | Bildschirmfotos: Anmeldung für geschützte Seiten         | A: Testkonten je Rolle auf test, Anmeldung über einen nur auf test eingeschalteten Login-Link (Servicekonto-Token) · B: gespeicherte Sitzung von Hand · C: nur öffentliche Seiten | **C** in Stufe 1, danach **A**; MFA-Pflicht nur auf test und nur für diese Testkonten ausgenommen                                                                      | BESCHLOSSEN (14.12.2026)             |
| E8  | KI-Werkzeug                                              | A: `anthropics/claude-code-action` (bearbeitet Dateien, sieht Bilder) · B: eigenes Skript gegen die Claude API                                                                    | **A**, per SHA gepinnt; Lizenz geprüft: MIT                                                                                                                            | BESCHLOSSEN (14.12.2026)             |
| E9  | Abrechnung                                               | API-Guthaben des Ultra-Abos (200 USD/Monat) über eine verknüpfte Console-Organisation; Secret `ANTHROPIC_API_KEY` nur in diesem Repo; Ausgabenlimit in der Console                | wie beschrieben                                                                                                                                                        | OFFEN (Console noch nicht verknüpft) |
| E10 | Modelle                                                  | Opus für die Anleitung (Qualität), Sonnet für Neuigkeiten und Release-Note                                                                                                        | wie beschrieben                                                                                                                                                        | BESCHLOSSEN (14.12.2026)             |
| E11 | Verbrauchsübersicht                                      | A: Artefakt je Lauf, tägliche Sammlung im privaten Repo `ai-config` (`VERBRAUCH.md`) · B: nur Console                                                                             | **A**, ergänzt durch die Console                                                                                                                                       | BESCHLOSSEN (14.12.2026)             |
| E12 | Ton                                                      | einfache Sprache, Deutsch (Schweiz), ohne Entscheidnummern (AGENTS.md), «kostenlos» statt «gratis»                                                                                | wie beschrieben; Vorgaben als Prompt-Datei im Repo (`hilfe/PROMPTS.md`)                                                                                                | BESCHLOSSEN (14.12.2026)             |

## 4. Umsetzung

In Stufen; jede Stufe ist für sich nützlich.

| Stufe | Inhalt                                                                                                                                                                                                                                          | KI   |
| ----- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ---- |
| 1     | Ordner `hilfe/` mit Gerüst der Anleitung (ein Kapitel je Seite), Darstellung in der App (`/hilfe` Reiter «Anleitung», `/versionen` Neuigkeiten), Pages-Ausgabe mit Pagefind, Sprungmarken, Playwright-Skript für die öffentlichen Seiten (prod) | nein |
| 2     | Anmeldung für Bildschirmfotos geschützter Seiten (E7)                                                                                                                                                                                           | nein |
| 3     | Workflow «Doku vorbereiten» mit Claude: Neuigkeiten, Anleitung (erstmals vollständig, danach nur betroffene Kapitel), Entwickler-Release-Note, Token-Artefakt                                                                                   | ja   |
| 4     | Übernahme in den Blueprint (Profile «benutzer», «ui-katalog», «technisch»), Sammlung in `ai-config`                                                                                                                                             | –    |

- **Sicherheit:** Der KI-Lauf hat nur `contents: write` und `pull-requests: write` auf diesem Repo, schreibt nur in
  `hilfe/` und `docs/releases/`, legt keine Tags oder Releases an. Issue- und PR-Texte gelten als unvertrauenswürdig
  (AGENTS.md); der Prompt liest nur CHANGELOG, Code und Bilder.
- **Datenschutz:** öffentliche Seiten von prod nur ohne Anmeldung (veröffentlichte Begriffe), alles mit Anmeldung nur
  auf test mit anonymisierten Inhalten; Testkonten mit erfundenen Namen und `.example`-Adressen;
  Bildschirmfotos ohne echte Personendaten (AGENTS.md › Web).
- **Abhängigkeiten:** Playwright (Apache-2.0) und Pagefind (MIT) nur im Workflow bzw. als Dev-Abhängigkeit, nicht in
  der ausgelieferten Anwendung; Eintrag in `docs/third-party.json`.
- **Tests:** Jede Route hat ein Kapitel (E4); Markdown der Anleitung wird beim Bauen gerendert und auf tote Links und
  fehlende Bilder geprüft.

## 5. Issues

| Issue | Inhalt          | Status                             |
| ----- | --------------- | ---------------------------------- |
| #671  | Pilot Stufe 1–3 | `_2 in Arbeit` (Stufe 1 umgesetzt) |

## 6. Verlauf

- 2026-12-14: Konzept angelegt (Auftrag im Chat).
- 2026-12-14: Konzept abgenommen; E1–E8, E10–E12 beschlossen, E9 offen bis zur Verknüpfung der Console.
- 2026-12-14: E6 angepasst: test hat keine Begriffe, öffentliche Seiten deshalb von prod (Entscheid im Chat).
- 2026-12-14: Stufe 1 umgesetzt: `hilfe/` (17 Kapitel, Neuigkeiten 0.22.0, Bilder von prod), `App\Support\Manual`,
  Reiter «Anleitung», Hilfe-Schaltfläche im Kopf, «Das ist neu» unter «Versionen», `scripts/anleitung-export.php` mit
  Pagefind in `pages.yml`, Workflow `doku-bilder`, Test `AnleitungTest`.
- 2026-12-14: Stufe 3 vorbereitet: Workflow `doku-vorbereiten` (von Hand auf dem Branch des Versions-PRs, ohne Secret
  `ANTHROPIC_API_KEY` übersprungen), Vorgaben `hilfe/PROMPTS.md`, Verbrauch als Artefakt `verbrauch-X.Y.Z`
  (`verbrauch.json`) und in der Zusammenfassung des Laufs. Modelle über die Variablen `DOKU_MODELL_ANLEITUNG` und
  `DOKU_MODELL_NEUIGKEITEN`. Test auf tote Links ergänzt.
- 2026-12-15: Stufe 2 umgesetzt (E7 A): `GLOSSARY_DOKU_LOGIN_TOKEN` nur auf test, `php artisan glossary:doku-konten`
  legt Testkonten Benutzer, Moderation und Administration unter `doku.example` an (zufälliges Passwort, zweiter Faktor
  mit unbekanntem Schlüssel, Datenschutz und News beantwortet); `POST /doku/anmelden` mit `X-Doku-Token` meldet sie
  an. Auf dem Master gesperrt (Prüfung «Testkonten Anleitung» meldet Fehler). `hilfe/bilder.json` mit Seiten je Rolle,
  Secret `DOKU_LOGIN_TOKEN` für die Workflows.
