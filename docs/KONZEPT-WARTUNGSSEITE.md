# Konzept: Wartungsseite bei Update, Wartung und Ausfall

Stand: 2026-12-25 · Status: **BESCHLOSSEN** (Entscheide E1–E7 in Abschnitt 4); umgesetzt ist erst der Teil im
Betriebs-Repo (MarKusSX-Operation#227).

> Seit dem 20.12.2026 gibt es im Betriebs-Repo eine gemeinsame Wartungsseite mit Schalter. Wo die Abschnitte 2 und 3 noch
> den Vorschlag vom 05.12.2026 beschreiben, gelten die Entscheide in Abschnitt 4.

Ein Konzept ist eine Entscheidungsgrundlage, keine Freigabe: umgesetzt wird erst, was als Issue mit `_1 bereit`
freigegeben ist.

| Stufe           | Bedeutung                                         |
| --------------- | ------------------------------------------------- |
| **BESCHLOSSEN** | Vorgabe von Projektverantwortliche:r (mit Datum)  |
| **EMPFOHLEN**   | Vorschlag, noch nicht bestätigt                   |
| **OFFEN**       | muss vor der Umsetzung entschieden werden         |
| **ZU PRÜFEN**   | technische Machbarkeit, Lizenz oder Kosten klären |

## 1. Ziel

Auftrag im Chat vom 04.12.2026: Ist das Glossary (später jedes EduKSX-Modul) nicht erreichbar, weil ein Update läuft,
das Wartungsfenster offen ist oder der Dienst ausgefallen ist, sehen Besucher:innen eine ruhige, verständliche Seite
im EduKSX-Auftritt – statt einer leeren Antwort, «502 Bad Gateway» oder der Standardseite des Proxys.

Heute:

- Läuft die Anwendung, zeigt sie bei Wartung bereits die eigene Seite «503 Wartung» (`errors/503.blade.php`, #586).
- Ist der Container gestoppt, startet neu oder migriert die Datenbank, antwortet Caddy (test/prod) bzw. Traefik
  (dev, Schulen) mit einer eigenen Fehlerantwort – ohne Text, ohne Auftritt.
- Ist der ganze Server weg, kommt im Browser nur «Seite nicht erreichbar».

**Nichtziele:**

- Keine öffentliche Statusseite (Plattform-Konzept E5 bleibt: Status-Dashboard nur fürs IT-Team über VPN).
- Kein Umbau auf unterbrechungsfreie Updates (blau/grün, KONZEPT-UPDATES U17) – das Konzept deckt die Zeit ab, die es
  heute noch gibt.
- Keine Inhalte aus dem Glossary auf der Wartungsseite (kein Notbetrieb, keine Begriffe).

## 2. Ablauf

### 2.1 Fälle

| Fall                                                         | Was passiert                                                 | Wer antwortet                                         | Dauer typisch      | Stufe     |
| ------------------------------------------------------------ | ------------------------------------------------------------ | ----------------------------------------------------- | ------------------ | --------- |
| **A – Kurzer Neustart** (Update ohne Migration)              | Container wird ersetzt                                       | Proxy hält die Anfrage kurz zurück, dann Anwendung    | 2–15 s             | EMPFOHLEN |
| **B – Update mit Migration**                                 | Entrypoint sichert und migriert, Webserver noch nicht bereit | Proxy: Wartungsseite «Aktualisierung»                 | 15 s – wenige Min. | EMPFOHLEN |
| **C – Geplante Wartung** (So 03:00–05:00, Wiederherstellung) | Bewusst eingeschaltet                                        | Proxy (Schalter) oder Anwendung (`artisan down`)      | bis Fensterende    | EMPFOHLEN |
| **D – Störung** (Container abgestürzt, Datenbank weg)        | Ungeplant                                                    | Proxy: Wartungsseite «Störung»; Uptime Kuma alarmiert | offen              | EMPFOHLEN |
| **E – Server offline** (prod-01 aus, Netz weg)               | Proxy selbst nicht erreichbar                                | nur eine Stelle ausserhalb des Servers                | offen              | E4        |

### 2.2 Was Besucher:innen sehen

Eine Seite, drei Texte – je nach Fall:

| Fall | Kennzeichen        | Überschrift                    | Text                                                                                                                |
| ---- | ------------------ | ------------------------------ | ------------------------------------------------------------------------------------------------------------------- |
| B    | ⟳ Aktualisierung   | Gleich wieder da               | Das Glossary wird gerade aktualisiert. Die Seite lädt in einer Minute von selbst neu.                               |
| C    | 🛠 Geplante Wartung | Wartung bis 05:00 Uhr          | Das Glossary wird gewartet und ist ab Sonntag, 05:00 Uhr wieder erreichbar.                                         |
| D    | ⚠ Störung          | Vorübergehend nicht erreichbar | Das Glossary ist im Moment nicht erreichbar. Wir sind informiert und arbeiten daran. Bitte später erneut versuchen. |

Gemeinsam für alle Fälle (EMPFOHLEN):

- HTTP-Status **503** mit `Retry-After` (B: 60 s, C: bis Fensterende, D: 300 s), `Cache-Control: no-store`,
  `X-Robots-Tag: noindex` – Suchmaschinen merken sich die Wartungsseite nicht.
- Automatisch neu laden nach `Retry-After` (Meta-Refresh, ohne JavaScript).
- Keine technischen Angaben (Server, Proxy, Version), keine Fehlermeldung des Proxys.
- Keine Fehlernummer: Die gemeinsame Vorlage (E5, E7) ist für Proxy und Anwendung dieselbe Datei. In der Anwendung steht
  sie weiter in der Kopfzeile `X-Request-Id`.
- Für die **API** und Programme (`Accept: application/json`, Pfad `/api/…`, `/mcp`): statt HTML eine Antwort
  `application/problem+json` mit `status: 503` und `Retry-After`. Die Anwendung nennt den Code `service_unavailable` aus
  `eduksx/core` (geprüft mit #908); der Proxy antwortet mit einfachem JSON.
- **Browser-Erweiterung und Einbindung** zeigen nichts an: sie nutzen den gespeicherten Index weiter (bereits so,
  24 Stunden). Ein 503 leert den Speicher nicht (Test mit #908).

### 2.3 Ankündigung vor der Wartung (optional)

Vor einer geplanten Wartung zeigt die Anwendung oben einen **Banner** (Baustein «Banner» aus EduKSX-UI, Info):
«Am Sonntag von 03:00 bis 05:00 Uhr ist das Glossary wegen Wartung nicht erreichbar.» Quelle: Einstellung im
Admin-Bereich oder Komodo-Variable, ab Ankündigung (Fr 12:00) bis Fensterende. – Beschlossen ist die
Einstellung im Admin-Bereich, von Hand eingeschaltet (E6).

## 3. Umsetzung (Vorschlag)

### 3.1 Drei Ebenen

```
Browser ──► Proxy (Caddy / Traefik) ──► Glossary (Laravel)
              │                            │
              │ Ebene 1: Fallback           │ Ebene 2: artisan down
              │ 502/503/504 → Wartungsseite │ eigene 503-Seite (schon da)
              │ Schalter «Wartung aktiv»    │
              ▼
          Ebene 3: ausserhalb des Servers (nur Fall E, E4)
```

**Ebene 1 – Proxy-Fallback (Kern, EMPFOHLEN).** Die Wartungsseite liegt als **statische Datei** beim Proxy, damit
sie auch erscheint, wenn die Anwendung nicht läuft.

- _Caddy (test-01, prod-01, MarKusSX-Operation):_
    - `reverse_proxy glossary:80 { lb_try_duration 15s; lb_try_interval 1s }` – Fall A wird unsichtbar: Caddy wartet
      bis 15 s, bis der neue Container antwortet.
    - `handle_errors 502 503 504 { … }` liefert `wartung/index.html` mit Status 503 (über `templates` für Fall und
      Fehlernummer `{http.request.uuid}`).
    - Schalter für Fall C: Datei `wartung/AKTIV` (Inhalt: Ende der Wartung). Ist sie da, antwortet Caddy für alle
      Anfragen mit der Wartungsseite, ausser für das VPN (Tailscale-Adressen) – so kann das IT-Team während der Wartung
      prüfen. Komodo-Aktionen «Wartung: Produktion» setzen und entfernen die Datei.
- _Traefik (dev auf Hostinger, Schulen mit `compose.traefik.yaml`):_ Middleware `errors` (Status 502–504) auf einen
  kleinen Dienst «wartungsseite» (statischer Webserver mit derselben Datei). **ZU PRÜFEN:** Mit dem Docker-Anbieter
  verschwindet der Router, wenn der Container gestoppt ist; dann braucht es zusätzlich einen Router mit niedriger
  Priorität für denselben Hostnamen, der direkt auf «wartungsseite» zeigt.
- _Ohne Proxy_ (Port direkt, Kleininstallation): keine Wartungsseite, bewusst (Nichtziel).

**Ebene 2 – Anwendung (EMPFOHLEN).** Für Fall C, wenn der Container läuft:

- `php artisan down --render="errors::503" --retry=… --refresh=…` bei Wiederherstellung (heute schon) und für lange
  Migrationen. Die Seite wird vorab gerendert, braucht also keine Datenbank.
- `errors/503.blade.php` und die Proxy-Seite sehen **gleich** aus und kommen aus derselben Vorlage (3.3).
- API: Die Anwendung antwortet im Wartungsmodus mit Problem-JSON (prüfen, ob eduksx/core das schon macht – ZU PRÜFEN).

**Ebene 3 – ausserhalb des Servers (Fall E, E4).** Nur eine Stelle, die nicht auf prod-01 läuft, kann
antworten, wenn prod-01 weg ist. Möglichkeiten: DNS-Failover beim DNS-Anbieter auf eine statische Seite (z. B. auf
waechter-01 oder GitHub Pages), ein vorgeschaltetes CDN mit «immer online»-Seite, oder bewusst nichts (der Ausfall
wird über Uptime Kuma gemeldet, Besucher:innen sehen die Browser-Fehlerseite). Kosten, Datenschutz (Vorschalten eines
CDN sieht alle Anfragen) und Aufwand sind zu klären.

### 3.2 Wo es liegt

| Teil                                                            | Repo                                            | Stufe     |
| --------------------------------------------------------------- | ----------------------------------------------- | --------- |
| Vorlage der Seite (HTML, aus den Tokens erzeugt), Texte je Fall | EduKSX-UI (für alle Module)                     | EMPFOHLEN |
| Caddy-Fallback, Schalter, Komodo-Aktionen                       | MarKusSX-Operation (`stacks/*/caddy/wartung/`)  | EMPFOHLEN |
| Traefik-Fallback und Dienst «wartungsseite» für Schulen         | EduKSX-Glossary (`docker/compose.traefik.yaml`) | EMPFOHLEN |
| `errors/503.blade.php` aus der gemeinsamen Vorlage, Banner      | EduKSX-Glossary                                 | EMPFOHLEN |

### 3.3 Aussehen – Vorschlag nach dem Prototyp GUI-EX

Grundlage: `EduKSX-Prototyp/prototypen/gui-ex` (0.6.0), `docs/KONZEPT-OBERFLAECHE.md` und die Farbwerte aus
`assets/eduksx.css`. Die Wartungsseite ist statisch und kennt keine Person – deshalb gelten nur die Einstellungen, die
der Browser von selbst meldet:

| Ebene aus GUI-EX | Auf der Wartungsseite                                                                        | Stufe     |
| ---------------- | -------------------------------------------------------------------------------------------- | --------- |
| Stil             | fest **Standard** (Grundstil) – ruhig, hell, sachlich                                        | EMPFOHLEN |
| Farbmodus        | Hell/Dunkel nach System (`prefers-color-scheme`)                                             | EMPFOHLEN |
| Barrierefreiheit | **Hoher Kontrast** bei `prefers-contrast: more`, ohne Animation bei `prefers-reduced-motion` | EMPFOHLEN |
| Dichte           | Komfortabel (viel Weissraum, grosse Schrift)                                                 | EMPFOHLEN |
| Akzent           | EduKSX-Orange; Schulfarbe erst, wenn E5 der Oberfläche entschieden ist                       | EMPFOHLEN |

Aufbau (eine Karte in der Mitte, auf dem Handy volle Breite):

```
┌──────────────────────────────────────────────┐
│ ▬▬▬▬▬▬▬▬▬▬▬▬ (4 px Orange-Leiste oben) ▬▬▬▬▬▬ │
│                                              │
│   EduKSX  Glossary          (Wortmarke)      │
│                                              │
│   [🛠 Geplante Wartung]    (Kennzeichen)      │
│                                              │
│   Wartung bis 05:00 Uhr     (h1, 1.75rem)    │
│   Das Glossary wird gewartet und ist ab      │
│   Sonntag, 05:00 Uhr wieder erreichbar.      │
│                                              │
│   Die Seite lädt von selbst neu.  ◌          │
│                                              │
│   ─────────────────────────────────────────  │
│   Fehlernummer 7f3a…  ·  glossary.eduksx.ch  │
└──────────────────────────────────────────────┘
```

Farbwerte (Tokens aus GUI-EX, Standard):

| Element                    | Hell                                                                                 | Dunkel                 |
| -------------------------- | ------------------------------------------------------------------------------------ | ---------------------- |
| Hintergrund Seite          | `--muted` #f4f6f8                                                                    | `--background` #151b24 |
| Karte                      | `--card` #ffffff, Rahmen `--border` #e2e8f0, `--shadow`, Rundung `--radius` 0.625rem | `--card` #1b2330       |
| Text / Nebentext           | `--foreground` #222222 / `--muted-foreground` #5a6678                                | #f2f5f8 / #aab6c7      |
| Leiste oben                | `--primary` #ff8a00 (nur Fläche, nie Schrift)                                        | #ff8a00                |
| Kennzeichen Aktualisierung | `--info-soft` #e8f4fb, Text `--info` #0272ad                                         | #12324a / #32b8f2      |
| Kennzeichen Wartung        | `--warning-soft` #fff4e0, Text `--warning` #a35a00                                   | #3a2a10 / #ffb95c      |
| Kennzeichen Störung        | `--destructive-soft` #fdecea, Text `--destructive` #c62828                           | #3a1614 / #ff8a80      |
| Wortmarke                  | E violett · du · K orange · SX blau (wie EduKSX-UI)                                  | Dunkelvarianten        |

Regeln (aus GUI-EX übernommen): Status immer **Symbol + Text**, Orange nie als Schrift, Schrift `--font-sans`
(Inter/Aptos/System) ohne Nachladen, Wortmarke und Symbole als Inline-SVG aus EduKSX-UI, **keine externen Dateien**
(eine einzige HTML-Datei mit Inline-CSS, damit sie auch ohne Anwendung vollständig erscheint), strenge CSP
(`default-src 'none'; style-src 'unsafe-inline'; img-src data:`), `lang="de-CH"`, Kontrast ≥ 4.5:1 in allen drei
Darstellungen (geprüft mit der Kontrastprüfung aus EduKSX-UI). Der kleine Kreis «◌» zeigt das automatische Neuladen
an; bei reduzierter Bewegung steht nur der Text.

## 4. Entscheide

| Nr. | Frage                                                    | Entscheid                                                                                                                                                                                                                                   | Status      |
| --- | -------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------- |
| E1  | Proxy hält Anfragen bei kurzem Neustart zurück?          | **Ja, bis 15 s**, danach die Wartungsseite (test und prod; 25.12.2026)                                                                                                                                                                      | BESCHLOSSEN |
| E2  | Geplante Wartung: Schalter im Proxy oder `artisan down`? | **Proxy.** Schalter im Caddy für test und prod vorhanden (`scripts/wartung.py`, MarKusSX-Operation#227)                                                                                                                                     | Umgesetzt   |
| E3  | Zugang fürs IT-Team während der Wartung                  | **Keiner**, die Seite gilt für alle (25.12.2026)                                                                                                                                                                                            | BESCHLOSSEN |
| E4  | Fall «Server offline» abdecken?                          | test: Umschalten auf Cloudflare, umgesetzt (MarKusSX-Operation#227); prod: offen in MarKusSX-Operation#241                                                                                                                                  | Teilweise   |
| E5  | Vorlage gemeinsam für alle Module in EduKSX-UI?          | **Ja**, EduKSX-UI erzeugt die Seite aus den Tokens (25.12.2026)                                                                                                                                                                             | BESCHLOSSEN |
| E6  | Banner zur Ankündigung in der Anwendung?                 | **Ja, von Hand einschaltbar** mit Text, Beginn und Ende; nichts erscheint automatisch (25.12.2026)                                                                                                                                          | BESCHLOSSEN |
| E7  | Aussehen                                                 | **EduKSX-Auftritt** nach 3.3 (Wortmarke, Leiste in Orange, Hell/Dunkel und hoher Kontrast nach System), Deutsch und Englisch, lädt jede Minute neu. **Eine Seite mit einem Text für alle Fälle**, statt der drei Texte aus 2.2 (25.12.2026) | BESCHLOSSEN |

## 5. Tests (EMPFOHLEN)

- Automatisch: Vorlage auf Kontrast (hell, dunkel, hoher Kontrast) und auf fehlende externe Verweise prüfen;
  `errors/503` und Proxy-Seite stimmen überein; API liefert im Wartungsmodus Problem-JSON mit `Retry-After`.
- Von Hand auf test-01: Container stoppen → Wartungsseite «Störung» mit 503; Schalter setzen → «Wartung» für alle,
  auch über VPN; Update mit Migration → «Aktualisierung», danach automatisch zurück; Erweiterung zeigt
  weiter Markierungen.

## 6. Issues

Alle starten mit `triage`; umgesetzt wird nach der Freigabe.

| Issue                  | Inhalt                                                            | Status  |
| ---------------------- | ----------------------------------------------------------------- | ------- |
| EduKSX-UI#324          | Vorlage der Wartungsseite aus den Tokens (E5, E7)                 | Im Test |
| MarKusSX-Operation#374 | Caddy wartet bis 15 s und zeigt danach die Wartungsseite (E1, E3) | Im Test |
| #907                   | Banner zur Ankündigung (E6)                                       | Im Test |
| #908                   | `errors/503` aus der gemeinsamen Vorlage, API im Wartungsmodus    | Im Test |

Noch ohne Issue: Traefik (dev auf Hostinger, Schulen mit `compose.traefik.yaml`). dev ist vorerst ausgenommen
(MarKusSX-Operation, Entscheid 19.12.2026).

## 7. Verlauf

- 2026-12-05: Konzept als Entwurf angelegt (Auftrag im Chat 04.12.2026, «noch nichts ausführen»).
- 2026-12-25: Mit der bestehenden Wartungsseite im Betriebs-Repo abgeglichen, E1, E3 und E5 bis E7 entschieden, Issues angelegt.
- 2026-12-25: #907, EduKSX-UI#324 und MarKusSX-Operation#374 (nur test) gemergt, #908 umgesetzt.
