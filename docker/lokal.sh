#!/usr/bin/env bash
# EduKSX-Glossary lokal in Docker testen: Repository auschecken, Image neu bauen, Container «eduksx-glossary» ersetzen.
# Unter Windows über docker-lokal.bat (Git Bash), unter macOS und Linux direkt:
#
#   docker/lokal.sh                neuesten Stand des aktuellen Branches holen, bauen, Container ersetzen
#   docker/lokal.sh BRANCH         zuerst diesen Branch auschecken (zurück mit: docker/lokal.sh main)
#   docker/lokal.sh --ohne-pull    nichts von GitHub holen, den ausgecheckten Stand bauen (auch nicht Committetes)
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

    case "${1:-}" in
        --ohne-pull | "") ;;
        -*) fehler "Unbekannte Option: $1 (erlaubt: BRANCH oder --ohne-pull)" ;;
    esac
    command -v git > /dev/null || fehler "Git fehlt: https://git-scm.com"
    command -v docker > /dev/null || fehler "Docker fehlt: https://www.docker.com/products/docker-desktop/"
    docker info > /dev/null 2>&1 || fehler "Docker läuft nicht. Bitte Docker Desktop starten und nochmals versuchen."

    if [ "${1:-}" != "--ohne-pull" ]; then
        auschecken "${1:-}"
        [ -f docker/lokal.sh ] || fehler "Dieser Branch enthält docker/lokal.sh noch nicht. Zurück mit: git checkout main"
        # mit dem Skript des ausgecheckten Standes weiter
        exec bash docker/lokal.sh --ohne-pull
    fi

    echo "Stand: $(git branch --show-current) $(git log -1 --format='%h %s')"

    # Ein gleichnamiger Container von anderswo könnte Daten enthalten: nie selbst entfernen
    local projekt alt neu port
    if projekt="$(docker container inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$CONTAINER" 2> /dev/null)" \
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

    echo "Container ersetzen …"
    if ! "${compose[@]}" up -d --no-build --force-recreate --remove-orphans --wait --wait-timeout 300; then
        "${compose[@]}" logs --tail=40 app >&2 || true
        fehler "Start fehlgeschlagen, Protokoll oben. Ist der Port belegt: in docker/.env GLOSSARY_PORT=8091 setzen."
    fi

    # nur das eigene, abgelöste Image entfernen
    neu="$(docker image inspect -f '{{.Id}}' "$IMAGE")"
    if [ -n "$alt" ] && [ "$alt" != "$neu" ]; then
        docker image rm "$alt" > /dev/null 2>&1 || true
    fi

    port="$(docker port "$CONTAINER" 80/tcp | head -n 1)"
    echo
    echo "Container «$CONTAINER» läuft: http://localhost:${port##*:}   (Administration: /admin)"
    echo "Ersten Admin anlegen:  docker exec -it $CONTAINER php artisan glossary:admin"
    echo "Protokoll:             docker logs -f $CONTAINER"
    echo "Anhalten:              docker stop $CONTAINER $CONTAINER-worker $CONTAINER-scheduler"
}

# Alles in einer Funktion: beim Auschecken kann sich diese Datei ändern, während sie läuft
main "$@"
exit
