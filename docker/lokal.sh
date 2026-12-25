#!/usr/bin/env bash
# EduKSX-Glossary lokal in Docker testen: Repository auschecken, Image neu bauen, Container «eduksx-glossary» ersetzen.
# Unter Windows über docker-lokal.bat (Git Bash), unter macOS und Linux direkt:
#
#   docker/lokal.sh                neuesten Stand des aktuellen Branches holen, bauen, Container ersetzen
#   docker/lokal.sh BRANCH         zuerst diesen Branch auschecken (zurück mit: docker/lokal.sh main)
#   docker/lokal.sh --ohne-pull    nichts von GitHub holen, den ausgecheckten Stand bauen (auch nicht Committetes)
#   docker/lokal.sh --nur-bauen    nur das Image aus dem ausgecheckten Stand bauen, der laufende Container bleibt
#
# Vertrag für Werkzeuge, die alle Module gleich bedienen (GitHub-Blueprint, docs/GITHUB-ABLAUF.md §6 «Lokal in Docker»):
# keine Rückfrage, keine Tests, Rückgabewert 0 nur bei Erfolg, letzte Zeile dann «Bereit: <Adresse> (Stand <Commit>)»
# bzw. bei --nur-bauen «Gebaut: Stand <Commit>».
#
# Daten (Datenbank, Schlüssel, Sicherungen) liegen in Docker-Volumes und bleiben erhalten. Schlägt das Bauen fehl, läuft
# der bisherige Container weiter. Nur für den eigenen Rechner, nicht für dev, test und prod.
set -euo pipefail

CONTAINER=eduksx-glossary
IMAGE=eduksx-glossary:lokal
# Git Bash soll Pfade in Docker-Befehlen nicht in Windows-Pfade umschreiben
export MSYS_NO_PATHCONV=1

fehler() {
    echo >&2
    echo "[Fehler] $*" >&2
    exit 1
}

auschecken() { # [branch]
    echo "Neuesten Stand von GitHub holen …"
    git fetch --prune origin || fehler "GitHub nicht erreichbar oder kein Zugriff."
    # npm schreibt package-lock.json je nach Version um: zurücksetzen, solange package.json unverändert ist
    if git diff --quiet HEAD -- package.json; then
        git checkout HEAD -- package-lock.json
    fi
    if ! git diff --quiet HEAD; then
        git status --short --untracked-files=no
        fehler "Lokale Änderungen sind noch nicht committet. Committen, mit «git stash» beiseitelegen oder mit --ohne-pull bauen."
    fi
    if [ -n "$1" ]; then
        git checkout "$1" -- || fehler "Branch «$1» lässt sich nicht auschecken."
    fi
    git pull --ff-only || fehler "Der Branch lässt sich nicht vorwärtsspulen (lokal anders als auf GitHub oder dort gelöscht)."
}

main() {
    cd "$(dirname "${BASH_SOURCE[0]}")/.."

    local nur_bauen=nein
    case "${1:-}" in
        --ohne-pull | "") ;;
        --nur-bauen) nur_bauen=ja ;;
        -*) fehler "Unbekannte Option: $1 (erlaubt: BRANCH, --ohne-pull oder --nur-bauen)" ;;
    esac
    command -v git > /dev/null || fehler "Git fehlt: https://git-scm.com"
    command -v docker > /dev/null || fehler "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    docker info > /dev/null 2>&1 || fehler "Docker läuft nicht. Bitte Docker Desktop starten und nochmals versuchen."

    if [ "${1:-}" != "--ohne-pull" ] && [ "$nur_bauen" = nein ]; then
        auschecken "${1:-}"
        [ -f docker/lokal.sh ] || fehler "Dieser Branch enthält docker/lokal.sh noch nicht. Zurück mit: git checkout main"
        # mit dem Skript des ausgecheckten Standes weiter
        exec bash docker/lokal.sh --ohne-pull
    fi

    local stand
    stand="$(git rev-parse --short HEAD)"
    echo "Stand: $(git branch --show-current) $(git log -1 --format='%h %s')"

    # Ein gleichnamiger Container von anderswo könnte Daten enthalten: nie selbst entfernen
    local projekt alt abgeloest neu port
    if [ "$nur_bauen" = nein ] \
        && projekt="$(docker container inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$CONTAINER" 2> /dev/null)" \
        && [ "$projekt" != "$CONTAINER" ]; then
        fehler "Es gibt schon einen Container «$CONTAINER», den dieses Skript nicht angelegt hat. Zuerst umbenennen: docker rename $CONTAINER $CONTAINER-alt (und anhalten: docker stop $CONTAINER-alt)"
    fi

    # compose.yaml verlangt eine Adresse; lokal gilt APP_URL aus compose.lokal.yaml
    export GLOSSARY_HOST=localhost
    LOKAL_BUILD="$(git rev-parse HEAD)"
    LOKAL_BUILD_DATE="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    LOKAL_BUILD_DESCRIBE="$(git describe --tags --long --match 'v[0-9]*' --exclude 'v*-*' 2> /dev/null || true)"
    export LOKAL_BUILD LOKAL_BUILD_DATE LOKAL_BUILD_DESCRIBE
    local compose=(docker compose -f docker/compose.yaml -f docker/compose.lokal.yaml)

    echo "Image bauen (beim ersten Mal einige Minuten) …"
    alt="$(docker image inspect -f '{{.Id}}' "$IMAGE" 2> /dev/null || true)"
    "${compose[@]}" build app || fehler "Bauen fehlgeschlagen. Ein bisheriger Container bleibt unverändert."
    neu="$(docker image inspect -f '{{.Id}}' "$IMAGE")"

    # nach --nur-bauen läuft der Container noch mit einem älteren Image als dem zuletzt gebauten
    abgeloest="$(docker container inspect -f '{{.Image}}' "$CONTAINER" 2> /dev/null || true)"
    if [ "$nur_bauen" = ja ]; then
        # Das Image des laufenden Containers nie selbst entfernen: je nach Speicherart lässt Docker das zu
        if [ -n "$alt" ] && [ "$alt" != "$neu" ] && [ "$alt" != "$abgeloest" ]; then
            docker image rm "$alt" > /dev/null 2>&1 || true
        fi
        echo "Gebaut: Stand $stand"
        return 0
    fi

    echo "Container ersetzen …"
    if ! "${compose[@]}" up -d --no-build --force-recreate --remove-orphans --wait --wait-timeout 300; then
        "${compose[@]}" logs --tail=40 app >&2 || true
        fehler "Start fehlgeschlagen, Protokoll oben. Ist der Port belegt: in docker/.env GLOSSARY_PORT=8091 setzen."
    fi

    # nur die eigenen, abgelösten Images entfernen
    local image
    for image in "$alt" "$abgeloest"; do
        if [ -n "$image" ] && [ "$image" != "$neu" ]; then
            docker image rm "$image" > /dev/null 2>&1 || true
        fi
    done

    port="$(docker port "$CONTAINER" 80/tcp | head -n 1)"
    echo
    echo "Container «$CONTAINER» läuft, Administration unter /admin"
    echo "Ersten Admin anlegen:  docker exec -it $CONTAINER php artisan glossary:admin"
    echo "Protokoll:             docker logs -f $CONTAINER"
    echo "Anhalten:              docker stop $CONTAINER $CONTAINER-worker $CONTAINER-scheduler"
    echo "Bereit: http://localhost:${port##*:} (Stand $stand)"
}

# Alles in einer Funktion: beim Auschecken kann sich diese Datei ändern, während sie läuft
main "$@"
exit
