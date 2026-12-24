# EduKSX-Glossary selbst hosten

Für Schulen und Gemeinden, die das Glossary auf einem eigenen Server betreiben (#179, DEC-027, DEC-028). Die meisten
Schulen sind im zentralen Glossary als Organisation gut bedient; eine eigene Instanz gibt es auf ausdrücklichen
Wunsch.

## Voraussetzungen

- Linux-Server mit Docker Engine und Compose-Plugin. **Zugesichert:** Ubuntu 24.04/26.04 und Debian 12/13 (amd64).
- 1 vCPU, 1–2 GB RAM, 10 GB Speicher.
- Eine Adresse (z. B. `glossary.schule.ch`), deren DNS-Eintrag auf den Server zeigt.
- Ausgehend: `ghcr.io` (Image), `api.github.com` und `raw.githubusercontent.com` (Installation, Hinweis auf neue
  Versionen), ein SMTP-Dienst für Mails.
- Eingehend nur HTTPS (443) und für das Zertifikat Port 80 – keine weiteren offenen Ports.

## Datenschutz

Betreibt eine Schule oder Gemeinde das Glossary selbst, ist sie für die Personendaten verantwortlich. Als öffentliches Organ des Kantons
Zürich gilt für sie das IDG. Dieser Abschnitt ist eine Arbeitshilfe, keine Rechtsberatung.

- **Eigene Folgenabschätzung:** vor dem Einsatz erstellen, auf dem Formular der Datenschutzbeauftragten. Als Beilage dienen die
  [Kurz-Folgenabschätzung](DATENSCHUTZ-FOLGENABSCHAETZUNG.md) und das [Verzeichnis der Bearbeitungen](DATENSCHUTZ-VERZEICHNIS.md). Ergänzen,
  was nur den eigenen Betrieb betrifft: Hosting, Sicherung und Mailversand.
- **Vorabkontrolle:** Ob sie nötig ist, entscheidet das öffentliche Organ, im Zweifel mit der Datenschutzbeauftragten. Das Projekt schätzt
  sie ohne EduKSX-Ident als nicht nötig ein; das ist ein Vorschlag und durch eine Fachperson zu prüfen
  ([DATENSCHUTZ.md](DATENSCHUTZ.md), Abschnitt 7).
- **Datenschutzerklärung:** Die mitgelieferte nennt den Betreiber des zentralen Glossary. Für den eigenen Betrieb braucht es eine
  mit den eigenen Angaben. Dazu die eigene Markdown-Datei als Volume nur lesend auf `/var/www/html/docs/DATENSCHUTZ-ENTWURF.md` einbinden und `GLOSSARY_PRIVACY_VERSION` setzen; eine im Container geänderte Datei ginge beim nächsten Update verloren.
- **Verträge:** Hosting und Mailversand bearbeiten Personendaten im Auftrag. Dafür braucht es einen Vertrag nach § 6 IDG und § 25 IDV.

## Installieren

```bash
curl -fsSLO https://raw.githubusercontent.com/MarkusKeller8200/EduKSX-Glossary/main/docker/install.sh
less install.sh        # ansehen
sudo sh install.sh
```

Das Skript fragt Ordner (Vorgabe `/opt/glossary`), Adresse, Proxy, Datenbank, Update-Dienst und Sicherung, schreibt `.env`,
startet die Dienste, prüft die Konfiguration (`glossary:pruefen`) und legt den ersten Admin an. Danach:
`https://<adresse>/anmelden` → zweiten Faktor einrichten → Administration → System:

1. **Versand einrichten** (Mail) – «Speichern und testen».
2. **Konfiguration** prüfen – keine Fehler.
3. **Updates** – installierte Version, Update-Dienst «aktiv».

Ein zweiter Lauf des Skripts ändert eine bestehende Installation nicht ungefragt (nur Dateien aktualisieren).

### Datenbank: SQLite oder PostgreSQL (#357)

- **SQLite** (Vorgabe): eine Datei im Volumen, nichts zu installieren – genügt für wenige Benutzer.
- **PostgreSQL im Stack:** Antwort «2» bei «Datenbank». Das Skript ergänzt `compose.postgres.yaml`, legt zwei
  Passwörter in `secrets/` an (Zugang der App, Verwaltung) und startet PostgreSQL (Image `postgres:18`) nur im
  internen Netz. Die App erhält einen Zugang mit Rechten nur auf das Schema `glossary`.
- **Umstellen einer bestehenden Installation:** das Skript nochmals ausführen und «Auf PostgreSQL umstellen?» mit «j»
  beantworten. Beim nächsten Start übernimmt die App die SQLite-Datenbank automatisch: Kopie
  `storage/app/backups/vor-postgres-*.sqlite`, Übernahme mit Zählung je Tabelle, Vermerk
  `storage/app/database/postgres-uebernahme.json`. Stimmt die Zählung nicht, startet die App nicht und PostgreSQL
  bleibt leer; die SQLite-Datei bleibt in jedem Fall unverändert liegen (zurück: `compose.postgres.yaml` aus
  `COMPOSE_FILE` entfernen und neu starten).
- Eine neue Hauptversion von PostgreSQL (z. B. 19) nicht einfach im Image-Tag wechseln: zuerst ein Dump, dann eine
  frische Datenbank und `glossary:wiederherstellen`.

## Bausteine

Alles läuft mit demselben Image; was dazukommt, steht in `COMPOSE_FILE` in `.env`:

| Datei                    | Wofür                                                                    |
| ------------------------ | ------------------------------------------------------------------------ |
| `compose.yaml`           | App, Warteschlange, geplante Aufgaben; App nur auf `127.0.0.1:8080`      |
| `compose.proxy.yaml`     | Caddy mit automatischem HTTPS (Standard)                                 |
| `compose.traefik.yaml`   | hinter einem vorhandenen Traefik                                         |
| `compose.schulnetz.yaml` | ausgehender Proxy, eigene Zertifizierungsstelle (Ordner `ca/`)           |
| `compose.updater.yaml`   | Update-Dienst (Updates aus der Administration, automatische Korrekturen) |
| `compose.backup.yaml`    | Sicherung ausser Haus mit restic (verschlüsselt, S3 oder Ordner)         |
| `compose.postgres.yaml`  | PostgreSQL im Stack statt SQLite (#357), Passwörter in `secrets/`        |

Ohne Proxy-Baustein lauscht die App nur auf `127.0.0.1:8080` – dann leitet ein eigener nginx/Apache dorthin weiter.

## Im Schulnetz

- **Proxy:** `HTTPS_PROXY`/`HTTP_PROXY` in `.env`, Baustein `compose.schulnetz.yaml`.
- **Eigene Zertifizierungsstelle:** Zertifikate (PEM, Endung `.crt`) in den Ordner `ca/` legen, dann
  `docker compose up -d`. Sie gelten zusätzlich zu den üblichen, z. B. für die Anmeldung über den OIDC-Dienst der Schule.
- **Ohne Internet:** Offline-Paket nur auf Wunsch (Entscheid 12.11.2026). Der Hinweis auf neue Versionen ist
  ab Werk aus; nur mit Internet `EDUKSX_UPDATE_CHECK=true` setzen.

## Abgleich mit dem öffentlichen Glossary

Unter Administration › Einstellungen › «Abgleich mit dem Master» einschalten (Rolle «Instanz»). Das Glossary holt dann
stündlich die veröffentlichten Begriffe, Kategorien und Herkünfte von `https://glossary.eduksx.ch`. Neue Begriffe sind
in der Vorgabe zuerst ausgeblendet; unter Administration › Abgleich lassen sie sich ein- und ausblenden. Übernommene
Begriffe sind schreibgeschützt; eigene Begriffe bleiben unberührt. Von Hand: `php artisan glossary:abgleich`
(`--neu` beginnt wieder beim Vollstand). Details: [KONZEPT-ABGLEICH.md](KONZEPT-ABGLEICH.md).

## Updates

- **Hinweis:** Die Administration zeigt neue Versionen (höchstens täglich geprüft, abschaltbar unter Einstellungen →
  Updates).
- **Aus der Administration:** System → Updates → «Jetzt aktualisieren». Nur mit dem Recht `system` (Developer, wird mit
  `php artisan glossary:developer` vergeben) und zweitem Faktor; optional zusätzlich ein Schlüssel
  (`GLOSSARY_UPDATE_KEY` in `.env`).
- **Automatisch:** Einstellungen → Updates: «nur Korrekturen» (Vorgabe), «Korrekturen und neue Funktionen» oder «aus»;
  nie automatisch über eine Hauptversion; im eingestellten Zeitfenster (Vorgabe 03:00).
- **Ablauf:** Image holen → Neustart (die Datenbank wird vorher gesichert) → Prüfung → bei Fehler automatisch zurück auf
  den vorherigen Stand samt Datenbank. Protokoll unter System → Updates.
- **Von Hand:** in `.env` `GLOSSARY_IMAGE=ghcr.io/markuskeller8200/eduksx-glossary:X.Y.Z` setzen, dann
  `docker compose pull && docker compose up -d`.
- **Zurück von Hand:** frühere Version in `GLOSSARY_IMAGE` eintragen und starten. Hat die neue Version die Datenbank
  geändert, die Sicherung `storage/app/backups/vor-update-…sqlite` von unmittelbar davor einspielen (Abschnitt
  Wiederherstellen).

## Sicherung und Wiederherstellung

- Vor jedem Start sichert der Container die Datenbank (`storage/app/backups/vor-update-*.sqlite`, auf PostgreSQL
  `vor-update-*.zip` als Dump; die letzten 10).
- Täglich 02:15 eine Sicherung über den Core (`glossary:sicherung` → `eduksx:sicherung`, #741): verschlüsselt mit dem
  öffentlichen Schlüssel des Betriebs (`EDUKSX_BACKUP_PUBLIC_KEY`) nach `storage/app/eduksx/sicherungen`, 30 Tage. Mit
  `compose.backup.yaml` sichert restic den Ordner um 02:30 ausser Haus, bewahrt ihn 30 Tage auf und prüft am 1. des
  Monats die Prüfsumme der neuesten Sicherung. Den Stand zeigt System → Konfiguration.
- **Übergang:** Ohne `EDUKSX_BACKUP_PUBLIC_KEY` entsteht wie bisher die Kopie `taeglich.sqlite` (PostgreSQL:
  `taeglich.zip`). Nach dem Umstellen die alten Dateien `storage/app/backups/taeglich.*` von Hand entfernen, sonst
  bleiben sie im Volume liegen.
- **Löschregister** (`EDUKSX_ERASURE_KEY`): einmal einrichten mit `php artisan eduksx:loeschregister --einrichten`.
  Jedes endgültig gelöschte Konto steht dort nur mit ID und Grund; ohne Register lehnt der Core das Zurückspielen ab.
  Es liegt auf einem eigenen Volume `eduksx-loeschregister`, eingebunden unter `/var/lib/eduksx/loeschregister`
  (`EDUKSX_ERASURE_PATH`, in `compose.yaml` gesetzt; Ordner 0700, nur die App schreibt). Mit `compose.backup.yaml`
  sichert restic es getrennt mit dem Tag `loeschregister` und bewahrt 30 tägliche und 13 monatliche Stände auf; im
  Stand `glossary` fehlt es. So bringt eine Rückspielung nie ein älteres Register mit (P11 Auflage 63). Beim
  Wiederherstellen das Register nicht zurückspielen, solange das Volume lesbar ist; fehlt es, zuerst
  `restic restore latest --tag loeschregister …` und `php artisan eduksx:loeschregister --pruefen`.
  **Umstellung bestehender Instanzen:** Lag das Register bisher unter `storage/app/eduksx/loeschregister`, den Inhalt
  vor dem ersten Start mit dem neuen Volume dorthin kopieren (`docker compose cp` bzw. über einen Hilfscontainer).
- **Ruheregister** (`EDUKSX_REST_REGISTER_KEY`, nur mit Rollen aus EduKSX-Ident, Ablauf in `DEPLOY.md`): Es hält fest, welche
  lokalen Rollen ruhen, damit eine Sicherung sie nicht wieder weckt. Eigenes Volume `eduksx-ruheregister`; restic sichert es
  getrennt mit dem Tag `ruheregister`. Nur zurückholen, wenn das Volume fehlt, nie zusammen mit der Datenbank.
- Sofort sichern und testen: `docker compose run --rm -e SICHERUNG_TEST=jetzt backup jetzt`.
- **Vollständiger Dump** (#268): Administration › System › «Vollständige Sicherung (Dump)» oder
  `docker compose exec app php artisan glossary:dump --passwort`. ZIP mit exakter Kopie der Datenbank
  (`datenbank/glossary.sqlite`), allen Tabellen als JSON Lines (`tabellen/*.jsonl`, für einen Umzug auf eine andere
  Datenbank) und `manifest.json` (Zeilen je Tabelle, Prüfsummen). Mit Passwort AES-256-verschlüsselt;
  `GLOSSARY_DUMP_REQUIRE_PASSWORD=true` erlaubt nur noch verschlüsselte Dumps. Wiederherstellen wie unten mit
  `datenbank/glossary.sqlite`.
- **Wiederherstellen einer Sicherung des Core:** `docker compose exec app php artisan glossary:wiederherstellen <kennung>
  --trocken`, danach mit `--bestaetigen=<kennung>` (Kennungen: `eduksx:sicherungen`). Das Schlüsselpaar des Betriebs
  wird verdeckt abgefragt oder mit `--schluessel-stdin` übergeben. Der Core legt vorher eine Sicherung an, schaltet den
  Wartungsmodus ein und wendet das Löschregister an; danach gleicht das Glossary Sperren mit dem Sicherheitsprotokoll ab
  und wendet die Löschfristen an.
- **Wiederherstellen eines bisherigen Dumps (PostgreSQL):** `docker compose exec app php artisan glossary:wiederherstellen
  <datei.zip>` (Dump aus `vor-update-*.zip`, `taeglich.zip` oder `glossary:dump`, zuerst mit `--trocken`); das Format
  wird erkannt.
- **Wiederherstellen (SQLite):**

```bash
cd /opt/glossary
docker compose run --rm --entrypoint restic backup restore latest --tag glossary --target /data/app/backups/wiederherstellung
docker compose stop app worker scheduler
# …/wiederherstellung/data/app/backups/taeglich.sqlite als storage/app/database/glossary.sqlite einsetzen
# (ohne die Dateien -wal und -shm; Vorgehen wie in DEPLOY.md beim Übertragen der Datenbank)
docker compose up -d
docker compose exec app php artisan glossary:loeschfristen   # bereits ausgeführte Löschungen erneut anwenden
```

## Prüfen und Betrieb

| Aufgabe               | Befehl (im Ordner der Installation)                                                                                                                       |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Konfiguration prüfen  | `docker compose exec app php artisan glossary:pruefen`                                                                                                    |
| Zustand               | `docker compose ps`                                                                                                                                       |
| Protokoll             | `docker compose logs -f app`                                                                                                                              |
| Metriken (Prometheus) | `GLOSSARY_METRICS_TOKEN` setzen (mindestens 32 Zeichen, z. B. `openssl rand -hex 24`), dann `curl -H "Authorization: Bearer …" https://<adresse>/metrics` |
| Admin, Passwort       | `docker compose exec app php artisan glossary:admin`                                                                                                      |
| Developer (Updates)   | `docker compose exec app php artisan glossary:developer E-MAIL --grund="…"`                                                                               |
