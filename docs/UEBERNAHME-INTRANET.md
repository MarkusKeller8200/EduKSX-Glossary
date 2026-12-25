# Aus dem Intranet übernommen

Liste der Dateien, die aus `MarkusKeller8200/sek-intranet` übernommen wurden (docs/KONZEPT-DESIGN.md, DEC-015).
Stand des Intranets: Commit `main` vom 07.11.2026 (Version 0.36.0 + Unveröffentlicht). Verbesserungen fliessen als
Issue in beide Projekte.

Rechte: Code des Projektverantwortlichen; die shadcn/ui-Bausteine stehen unter MIT. Der eigene Code des Glossary
steht unter MIT (DEC-021, `LICENSE`).

## Unverändert

| Datei im Glossary                                                                                                               | Herkunft im Intranet |
| ------------------------------------------------------------------------------------------------------------------------------- | -------------------- |
| `resources/js/components/ui/{card,input,label,badge,separator,alert,checkbox}.tsx`                                              | gleicher Pfad        |
| `resources/js/components/ui/{toggle,toggle-group}.tsx` (#112), `ui/tooltip.tsx` (#108), `ui/dropdown-menu.tsx` (#131)           | gleicher Pfad        |
| `resources/js/hooks/use-appearance.tsx`, `resources/js/lib/utils.ts`                                                            | gleicher Pfad        |
| `resources/js/components/{input-error,text-link,appearance-tabs}.tsx`                                                           | gleicher Pfad        |
| `resources/js/types/vite-env.d.ts`                                                                                              | gleicher Pfad        |
| `app/Http/Middleware/HandleAppearance.php`                                                                                      | gleicher Pfad        |
| `artisan`, `public/index.php`, `public/.htaccess`                                                                               | gleicher Pfad        |
| `config/{cache,filesystems,logging,mail,queue,services,session}.php`                                                            | gleicher Pfad        |
| `.editorconfig`, `.gitattributes`, `.dockerignore`, `.npmrc`, `pint.json`, `components.json`, `tsconfig.json` (ohne `modules/`) | gleicher Pfad        |
| `.github/scripts/report-failure.sh`                                                                                             | gleicher Pfad        |

## Angepasst

| Datei                                                                 | Abweichung                                                                                                                                                                         |
| --------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `resources/js/lib/colors.ts`                                          | nur `palette`, `isColorName`, `statusClasses`, `printPalette` (#112, ergänzt um CI-Farben); ohne Listen des Intranets; dazu Farben für Status und Veröffentlichung (#77, #91, #92) |
| `resources/js/lib/print-glossary.ts` (#112)                           | aus `lib/glossary.ts` → `printGlossary`: Zeilen des Glossary (`App\Glossary\PrintRow`), ohne eigene Felder und «Genutzt in», Notiz nur im Arbeitsstand, Lizenzhinweis CC BY 4.0    |
| `resources/js/components/glossary-pdf-dialog.tsx` (#112)              | Auswahl alle/gefiltert/ausgewählt, lädt die Zeilen beim Erstellen; Fenster vor dem Laden geöffnet                                                                                  |
| `resources/js/components/tags.tsx`                                    | nach `option-badge.tsx`: Farbe je Label über die geteilte Angabe `farben` statt `use-options` (#77)                                                                                |
| `resources/js/components/ui/button.tsx`                               | Variante `link` in `text-link` statt `text-primary` (Orange als Schrift hat zu wenig Kontrast)                                                                                     |
| `resources/css/app.css`                                               | Farbwerte nach CI MarKusSXCH, Schrift Inter, neue Werte `--brand-*`, `--link`; ohne Zeiterfassung                                                                                  |
| `app/Http/Middleware/SecurityHeaders.php` (seit #334 aus eduksx/core) | ohne Einbindungen von Fachanwendungen (`frame-src 'self'`)                                                                                                                         |
| `app/Http/Middleware/HandleInertiaRequests.php`                       | nur Konto, Version, Links                                                                                                                                                          |
| `app/Support/AppVersion.php`                                          | Konfiguration `glossary.*`, `planned` aus `Release.php` übernommen, ohne Mitteilungen                                                                                              |
| `app/Providers/AppServiceProvider.php`                                | Recht `administration.access`, Rate-Limit der API, Passwort ≥ 12 Zeichen auch lokal                                                                                                |
| `bootstrap/app.php`, `config/{app,auth,database,inertia}.php`         | ohne Intranet-Middleware; Konten in SQLite (Eloquent); SQLite-Datei im Volumen; SSR aus                                                                                            |
| `composer.json`, `package.json`, `vite.config.ts`                     | Name; ohne Module/Plugins; nur Schrift Inter; Scalar als Paket mit eigenem Vite-Einstieg (#44); Socialite (#45); ohne dnd-kit, TanStack (kommen mit der Tabelle)                   |
| `Dockerfile`, `docker/entrypoint.sh`, `docker/compose.prod.yaml`      | SQLite mit Sicherung vor dem Start, `migrate --force`, ohne `noindex`, Namen «glossary»                                                                                            |
| `.github/workflows/{ci,deploy}.yml`                                   | aus `tests.yml`, `deploy.yml`, `_deploy.yml`; `deploy.yml` seit #797 entfernt (Komodo)                                                                                             |
| `resources/views/app.blade.php`                                       | ohne Themes, PWA, Sprachen, Schriftwahl                                                                                                                                            |
| `tests/TestCase.php`                                                  | SQLite im Speicher statt JSON-Demodaten                                                                                                                                            |

## Neu im Glossary

`BrandWordmark` (bis #708 `resources/js/components/brand-wordmark.tsx`, heute aus `@eduksx/ui`),
Layouts `public-layout`/`admin-layout`, Seiten `home`, `term`, `versions`, `privacy`, `legals`, `auth/*`
(Anmelden, Code, Registrieren, Passwort), `account/*` (Mein Konto, zweiter Faktor) und `admin/*` (Begriffe,
Doppelte, Listen, Excel, Benutzer, Rollen, System); Bausteine `checkbox`, `textarea`, `native-select`; Befehle
`glossary:admin`, `glossary:developer`, `glossary:export-pages`, `glossary:sync-check`, `glossary:loeschfristen`;
`routes/api.php` mit `/api/v1`, `openapi/glossary-v1.json`; Rechte und Konten unter `app/Access`. Eigene
Umsetzungen ohne Paket: TOTP (`App\Support\Totp`, seit #692 aus Core), Excel lesen/schreiben (`EduKSX\Core\Spreadsheet`, seit #738 aus Core).

## Als Nächstes (mit den jeweiligen Issues)

`data-grid` (Tabelle) mit `@tanstack/react-table` (eigenes Issue), `term.tsx`/`term-text.tsx`, Seitenleiste.
