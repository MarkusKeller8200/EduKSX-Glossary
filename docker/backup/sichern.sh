#!/bin/sh
# Sicherung ausser Haus (#197, DEC-028 D6): täglich um ${SICHERUNG_UHRZEIT} die neueste Sicherung des Core mit
# Manifest (storage/app/eduksx/sicherungen, verschlüsselt, erzeugt von glossary:sicherung, #741); im Übergang ohne
# EDUKSX_BACKUP_PUBLIC_KEY die Datenbank-Kopie
# (storage/app/backups/taeglich.sqlite bzw. auf PostgreSQL der Dump taeglich.zip, #357; erzeugt von glossary:sicherung)
# und den Schlüssel (storage/app/.app_key) mit
# restic verschlüsselt sichern. Ziel: S3-kompatibel (Infomaniak Object Storage, Swiss Backup S3, MinIO, NAS) oder ein
# Ordner (z. B. eingebundenes NAS). Aufbewahrung ${SICHERUNG_TAGE} Tage (Löschkonzept: 30). Am 1. des Monats
# Wiederherstellungstest: letzte Sicherung zurückholen und prüfen. Ergebnis in storage/app/backups/sicherung.json.
# Löschregister (#741, P11 Auflage 63, Entscheid 18.12.2026): eigenes Volume, getrennt gesichert mit Tag
# «loeschregister» und länger aufbewahrt (30 tägliche, 13 monatliche Stände); im Stand «glossary» fehlt es, damit eine
# Rückspielung nie ein älteres Register mitbringt. Gleich das Ruheregister (#820), Tag «ruheregister».
set -eu

DATA=/data
REGISTER=/loeschregister
STAND="$DATA/app/backups/sicherung.json"
UHRZEIT="${SICHERUNG_UHRZEIT:-02:30}"
TAGE="${SICHERUNG_TAGE:-30}"

: "${RESTIC_REPOSITORY:?RESTIC_REPOSITORY fehlt (Ziel der Sicherung)}"
if [ -z "${RESTIC_PASSWORD:-}" ] && [ -z "${RESTIC_PASSWORD_FILE:-}" ]; then
    echo "[backup] RESTIC_PASSWORD bzw. RESTIC_PASSWORD_FILE fehlt" >&2
    exit 1
fi

melden() { # ergebnis meldung [test]
    printf '{"am":"%s","ergebnis":"%s","meldung":"%s","test":"%s","ziel":"%s"}\n' \
        "$(date -u +%Y-%m-%dT%H:%M:%SZ)" "$1" "$2" "${3:-}" "$(echo "$RESTIC_REPOSITORY" | sed 's#//[^@]*@#//***@#')" > "$STAND.tmp"
    mv "$STAND.tmp" "$STAND"
    chmod 644 "$STAND"
}

sichern() {
    restic snapshots > /dev/null 2>&1 || restic init
    dateien=""
    # Sicherungen des Core (#741): nur die neueste mit ihrem Manifest (P11 Auflage 62; Kennungen sind UUIDv7, also
    # zeitlich sortierbar). Ältere stehen in früheren Ständen von restic, bis «forget» sie nach ${TAGE} Tagen entfernt.
    # Dann nicht mehr die Kopie des Übergangs.
    CORE="$DATA/app/eduksx/sicherungen"
    neueste="$(find "$CORE" -maxdepth 1 -name '*.eduksx-backup' 2> /dev/null | sort | tail -n 1)"
    if [ -n "$neueste" ]; then
        dateien="$neueste"
        manifest="${neueste%.eduksx-backup}.manifest.json"
        if [ -f "$manifest" ]; then dateien="$dateien $manifest"; fi
    else
        for f in taeglich.sqlite taeglich.zip; do
            if [ -f "$DATA/app/backups/$f" ]; then dateien="$dateien $DATA/app/backups/$f"; fi
        done
    fi
    [ -n "$dateien" ] || { melden fehler "Keine Sicherung der Datenbank (glossary:sicherung läuft im Dienst scheduler)"; return 1; }
    # shellcheck disable=SC2086
    restic backup --tag glossary --host glossary $dateien "$DATA/app/.app_key"
    restic forget --tag glossary --keep-within "${TAGE}d" --prune
    # Löschregister getrennt (eigenes Volume; ohne dieses der Ordner im storage-Volume, Übergang)
    register="$REGISTER"
    if [ -z "$(ls -A "$register" 2> /dev/null)" ]; then register="$DATA/app/eduksx/loeschregister"; fi
    if [ -n "$(ls -A "$register" 2> /dev/null)" ]; then
        restic backup --tag loeschregister --host glossary "$register"
        restic forget --tag loeschregister --keep-daily 30 --keep-monthly 13 --prune
    fi
    # Ruheregister (Rollen neben EduKSX-Ident, #820), leer ohne Einrichtung
    if [ -n "$(ls -A /ruheregister 2> /dev/null)" ]; then
        restic backup --tag ruheregister --host glossary /ruheregister
        restic forget --tag ruheregister --keep-daily 30 --keep-monthly 13 --prune
    fi
    test=""
    if [ "$(date +%d)" = "01" ] || [ "${SICHERUNG_TEST:-}" = "jetzt" ]; then
        rm -rf /tmp/wiederherstellung
        restic restore latest --tag glossary --target /tmp/wiederherstellung
        datei="$(find /tmp/wiederherstellung -name taeglich.sqlite | head -n 1)"
        dump="$(find /tmp/wiederherstellung -name taeglich.zip | head -n 1)"
        # Core: neueste Sicherung, Prüfsumme gegen das Manifest (oberste Ebene, 4 Leerzeichen; nicht die der Migrationen)
        core="$(find /tmp/wiederherstellung -name '*.eduksx-backup' | sort | tail -n 1)"
        core_ok=""
        if [ -n "$core" ] && [ -f "${core%.eduksx-backup}.manifest.json" ]; then
            soll="$(sed -n 's/^    "sha256": *"\([0-9a-f]\{64\}\)".*/\1/p' "${core%.eduksx-backup}.manifest.json" | head -n 1)"
            ist="$(sha256sum "$core" | cut -d ' ' -f 1)"
            if [ -n "$soll" ] && [ "$soll" = "$ist" ]; then core_ok="ja"; fi
        fi
        if [ -n "$core_ok" ] \
            || { [ -n "$datei" ] && head -c 15 "$datei" | grep -q 'SQLite format 3'; } \
            || { [ -n "$dump" ] && unzip -l "$dump" 2> /dev/null | grep -q 'manifest.json'; }; then
            restic check --read-data-subset=5%
            test="ok"
        else
            test="fehler"
        fi
        rm -rf /tmp/wiederherstellung
    fi
    if [ "$test" = "fehler" ]; then
        melden fehler "Wiederherstellungstest fehlgeschlagen" "$test"
        return 1
    fi
    melden ok "Sicherung erstellt, Aufbewahrung ${TAGE} Tage" "$test"
}

echo "[backup] täglich um $UHRZEIT nach $(echo "$RESTIC_REPOSITORY" | sed 's#//[^@]*@#//***@#')"
if [ "${1:-}" = "jetzt" ]; then
    sichern
    exit $?
fi
while true; do
    if [ "$(date +%H:%M)" = "$UHRZEIT" ]; then
        sichern || echo "[backup] Sicherung fehlgeschlagen" >&2
        sleep 61
    fi
    sleep 30
done
