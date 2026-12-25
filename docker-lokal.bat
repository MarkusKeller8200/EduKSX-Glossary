@echo off
rem ---------------------------------------------------------------------------------------------
rem  EduKSX-Glossary lokal in Docker testen (Windows, Docker Desktop)
rem
rem  Doppelklick: neuesten Stand holen, Image neu bauen, Container "eduksx-glossary" ersetzen.
rem  docker-lokal.bat BRANCH        zuerst diesen Branch auschecken
rem  docker-lokal.bat main          zurueck auf main
rem  docker-lokal.bat --ohne-pull   nichts von GitHub holen, ausgecheckten Stand bauen
rem  docker-lokal.bat --nur-bauen   nur das Image bauen, der laufende Container bleibt
rem
rem  Der Ablauf steht in docker\lokal.sh und laeuft in der Git Bash (kommt mit Git fuer Windows).
rem ---------------------------------------------------------------------------------------------
setlocal
chcp 65001 >nul
title EduKSX-Glossary in Docker
cd /d "%~dp0" || goto :fehler

where git >nul 2>nul || (echo  [Fehler] Git fehlt. https://git-scm.com & goto :fehler)

rem Git Bash ueber den Ordner von Git suchen: "bash" allein waere unter Windows oft WSL.
set "GITBASH="
for /f "delims=" %%i in ('git --exec-path') do set "GITBASH=%%~fi\..\..\..\bin\bash.exe"
if not exist "%GITBASH%" echo  [Fehler] Git Bash fehlt. Bitte Git fuer Windows installieren: https://git-scm.com
if not exist "%GITBASH%" goto :fehler

rem Beim Auschecken kann sich diese Datei aendern. Darum steht der Rest auf einer Zeile.
"%GITBASH%" docker/lokal.sh %* && (pause & exit /b 0) || (pause & exit /b 1)

:fehler
pause
exit /b 1
