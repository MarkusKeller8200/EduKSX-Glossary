# Lizenzen

Eigene Einschätzungen (Rechte am Code, Dienste, Vorlagen) gehören hierher; beim Neuerzeugen ersetzt `third_party.py --lizenzen` nur den markierten Block unten.

## Komponenten und Lizenzen

<!-- third-party:liste -->

Erzeugt aus `docs/third-party.json` mit `python3 .github/blueprint/third_party.py --lizenzen`. Die Spalte «Vermarkten» sagt, ob ein vermarktetes bzw. kostenpflichtiges Angebot die Komponente so einsetzen darf.

### Dieses Projekt

| Komponente                                                             | Verwendung     | Lizenz            | Vermarkten                                                                                               |
| ---------------------------------------------------------------------- | -------------- | ----------------- | -------------------------------------------------------------------------------------------------------- |
| [EduKSX-Glossary](https://github.com/MarkusKeller8200/EduKSX-Glossary) | Dieses Projekt | AGPL-3.0-or-later | 🔶 mit Bedingungen – AGPL-3.0: Wer es als Dienst anbietet, muss den Quellcode samt Änderungen offenlegen |

### Im Programm bzw. auf dem Server enthalten

| Komponente                                                                                                 | Verwendung                                                             | Lizenz     | Vermarkten                                      |
| ---------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ---------- | ----------------------------------------------- |
| [@eduksx/ui](https://github.com/MarkusKeller8200/EduKSX-UI)                                                | Gemeinsame Oberflächenbausteine der EduKSX-Module, auch Lucide-Symbole | MIT        | ✅ ja                                           |
| [@inertiajs/react](https://inertiajs.com/)                                                                 | Verbindung Laravel–React (Seiten)                                      | MIT        | ✅ ja                                           |
| [@inertiajs/vite](https://inertiajs.com/)                                                                  | Inertia-Seiten beim Bauen                                              | MIT        | ✅ ja                                           |
| [@radix-ui/react-avatar](https://radix-ui.com/primitives)                                                  | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-checkbox](https://radix-ui.com/primitives)                                                | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-collapsible](https://radix-ui.com/primitives)                                             | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-dialog](https://radix-ui.com/primitives)                                                  | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-dropdown-menu](https://radix-ui.com/primitives)                                           | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-label](https://radix-ui.com/primitives)                                                   | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-navigation-menu](https://radix-ui.com/primitives)                                         | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-select](https://radix-ui.com/primitives)                                                  | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-separator](https://radix-ui.com/primitives)                                               | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-slot](https://radix-ui.com/primitives)                                                    | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-toggle](https://radix-ui.com/primitives)                                                  | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-toggle-group](https://radix-ui.com/primitives)                                            | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@radix-ui/react-tooltip](https://radix-ui.com/primitives)                                                 | Zugängliche UI-Grundbausteine                                          | MIT        | ✅ ja                                           |
| [@scalar/api-reference](https://github.com/scalar/scalar)                                                  | API-Dokumentation (OpenAPI)                                            | MIT        | ✅ ja                                           |
| [@tailwindcss/vite](https://tailwindcss.com)                                                               | Tailwind CSS beim Bauen                                                | MIT        | ✅ ja                                           |
| [@types/react](https://github.com/DefinitelyTyped/DefinitelyTyped/tree/master/types/react)                 | Typen für TypeScript                                                   | MIT        | ✅ ja                                           |
| [@types/react-dom](https://github.com/DefinitelyTyped/DefinitelyTyped/tree/master/types/react-dom)         | Typen für TypeScript                                                   | MIT        | ✅ ja                                           |
| [@vitejs/plugin-react](https://github.com/vitejs/vite-plugin-react/tree/main/packages/plugin-react#readme) | React beim Bauen                                                       | MIT        | ✅ ja                                           |
| [class-variance-authority](https://github.com/joe-bell/cva#readme)                                         | Varianten der UI-Bausteine                                             | Apache-2.0 | ✅ ja                                           |
| [clsx](https://github.com/lukeed/clsx#readme)                                                              | CSS-Klassen zusammensetzen                                             | MIT        | ✅ ja                                           |
| [concurrently](https://github.com/open-cli-tools/concurrently#readme)                                      | Entwicklungsserver parallel starten                                    | MIT        | ✅ ja                                           |
| [laravel-vite-plugin](https://github.com/laravel/vite-plugin)                                              | Laravel-Anbindung für Vite                                             | MIT        | ✅ ja                                           |
| [lucide-react](https://lucide.dev)                                                                         | Bediensymbole (über @eduksx/ui)                                        | ISC        | ✅ ja                                           |
| [mermaid](https://github.com/mermaid-js/mermaid#readme)                                                    | Diagramme (ER-Diagramm)                                                | MIT        | ✅ ja                                           |
| [qrcode](https://github.com/soldair/node-qrcode)                                                           | QR-Codes (Zwei-Faktor, Teilen)                                         | MIT        | ✅ ja                                           |
| [react](https://react.dev/)                                                                                | Oberfläche                                                             | MIT        | ✅ ja                                           |
| [react-dom](https://react.dev/)                                                                            | Oberfläche im Browser                                                  | MIT        | ✅ ja                                           |
| [sonner](https://sonner.emilkowal.ski/)                                                                    | Hinweismeldungen (Toasts)                                              | MIT        | ✅ ja                                           |
| [swagger-ui-dist](https://github.com/swagger-api/swagger-ui#readme)                                        | API-Dokumentation (Swagger UI)                                         | Apache-2.0 | ✅ ja                                           |
| [tailwind-merge](https://github.com/dcastil/tailwind-merge)                                                | CSS-Klassen zusammenführen                                             | MIT        | ✅ ja                                           |
| [tailwindcss](https://tailwindcss.com)                                                                     | CSS-Framework                                                          | MIT        | ✅ ja                                           |
| [tw-animate-css](https://github.com/Wombosvideo/tw-animate-css#readme)                                     | Animationen für Tailwind                                               | MIT        | ✅ ja                                           |
| [typescript](https://www.typescriptlang.org/)                                                              | Typprüfung                                                             | Apache-2.0 | ✅ ja                                           |
| [vite](https://vite.dev)                                                                                   | Bauen der Oberfläche                                                   | MIT        | ✅ ja                                           |
| [@laravel/multiplex](https://github.com/laravel/multiplex#readme)                                          | Entwicklungsbefehle in Tabs                                            | MIT        | ✅ ja                                           |
| [@rollup/rollup-linux-x64-gnu](https://rollupjs.org/)                                                      | Rollup-Binärdatei (Linux)                                              | MIT        | ✅ ja                                           |
| [@rollup/rollup-win32-x64-msvc](https://rollupjs.org/)                                                     | Rollup-Binärdatei (Windows)                                            | MIT        | ✅ ja                                           |
| [@tailwindcss/oxide-linux-x64-gnu](https://github.com/tailwindlabs/tailwindcss)                            | Tailwind-Binärdatei (Linux)                                            | MIT        | ✅ ja                                           |
| [@tailwindcss/oxide-win32-x64-msvc](https://github.com/tailwindlabs/tailwindcss)                           | Tailwind-Binärdatei (Windows)                                          | MIT        | ✅ ja                                           |
| [lightningcss-linux-x64-gnu](https://github.com/parcel-bundler/lightningcss#readme)                        | CSS-Verarbeitung beim Bauen (Linux)                                    | MPL-2.0    | ✅ ja – Nur beim Bauen, wird nicht ausgeliefert |
| [lightningcss-win32-x64-msvc](https://github.com/parcel-bundler/lightningcss#readme)                       | CSS-Verarbeitung beim Bauen (Windows)                                  | MPL-2.0    | ✅ ja – Nur beim Bauen, wird nicht ausgeliefert |
| [eduksx/core](https://github.com/MarkusKeller8200/EduKSX-Core)                                             | Gemeinsame Bausteine der EduKSX-Module (API, Sicherheit, Protokoll)    | MIT        | ✅ ja                                           |
| [inertiajs/inertia-laravel](https://github.com/inertiajs/inertia-laravel)                                  | Verbindung Laravel–React (Server)                                      | MIT        | ✅ ja                                           |
| [laravel/framework](https://laravel.com)                                                                   | Anwendungs-Framework                                                   | MIT        | ✅ ja                                           |
| [laravel/mcp](https://github.com/laravel/mcp)                                                              | MCP-Server                                                             | MIT        | ✅ ja                                           |
| [laravel/socialite](https://laravel.com)                                                                   | Anmeldung mit Microsoft                                                | MIT        | ✅ ja                                           |
| [laravel/tinker](https://github.com/laravel/tinker)                                                        | Konsole für Wartung                                                    | MIT        | ✅ ja                                           |
| [laravel/wayfinder](https://github.com/laravel/wayfinder)                                                  | Routen als TypeScript                                                  | MIT        | ✅ ja                                           |
| [socialiteproviders/microsoft](https://github.com/SocialiteProviders/Microsoft)                            | Microsoft-Anmeldung                                                    | MIT        | ✅ ja                                           |

### Bau, Tests und Entwicklung (nicht ausgeliefert)

| Komponente                                                                                    | Verwendung                                        | Lizenz       | Vermarkten |
| --------------------------------------------------------------------------------------------- | ------------------------------------------------- | ------------ | ---------- |
| [@laravel/vite-plugin-wayfinder](https://github.com/laravel/vite-plugin-wayfinder#readme)     | Routen als TypeScript beim Bauen                  | MIT          | ✅ ja      |
| [@rolldown/plugin-babel](https://github.com/rolldown/plugins/tree/main/packages/babel#readme) | React Compiler beim Bauen                         | MIT          | ✅ ja      |
| [@types/chrome](https://github.com/DefinitelyTyped/DefinitelyTyped/tree/master/types/chrome)  | Typen der Browser-Erweiterung                     | MIT          | ✅ ja      |
| [@types/node](https://github.com/DefinitelyTyped/DefinitelyTyped/tree/master/types/node)      | Typen für Node.js                                 | MIT          | ✅ ja      |
| [@types/qrcode](https://github.com/DefinitelyTyped/DefinitelyTyped/tree/master/types/qrcode)  | Typen für qrcode                                  | MIT          | ✅ ja      |
| [babel-plugin-react-compiler](https://github.com/facebook/react#readme)                       | React Compiler                                    | MIT          | ✅ ja      |
| [happy-dom](https://github.com/capricorn86/happy-dom)                                         | DOM für JavaScript-Tests                          | MIT          | ✅ ja      |
| [vite-plus](https://viteplus.dev/guide)                                                       | Werkzeugkette (Prüfen, Formatieren, Bauen)        | MIT          | ✅ ja      |
| [fakerphp/faker](https://github.com/FakerPHP/Faker)                                           | Testdaten                                         | MIT          | ✅ ja      |
| [larastan/larastan](https://github.com/larastan/larastan)                                     | Statische Analyse                                 | MIT          | ✅ ja      |
| [laravel/pail](https://github.com/laravel/pail)                                               | Protokolle lesen                                  | MIT          | ✅ ja      |
| [laravel/pao](https://github.com/laravel/pao)                                                 | Testausgabe für Agenten                           | MIT          | ✅ ja      |
| [laravel/pint](https://laravel.com)                                                           | Code formatieren                                  | MIT          | ✅ ja      |
| [mockery/mockery](https://github.com/mockery/mockery)                                         | Tests (Mocks)                                     | BSD-3-Clause | ✅ ja      |
| [nunomaduro/collision](https://github.com/nunomaduro/collision)                               | Fehlerausgabe in der Konsole                      | MIT          | ✅ ja      |
| [phpunit/phpunit](https://phpunit.de/)                                                        | Tests                                             | BSD-3-Clause | ✅ ja      |
| [Playwright](https://playwright.dev)                                                          | Bildschirmfotos der Anleitung, Endtest im Browser | Apache-2.0   | ✅ ja      |
| [axe-core](https://github.com/dequelabs/axe-core)                                             | Prüfung der Barrierefreiheit im Endtest           | MPL-2.0      | ✅ ja      |
| [Pagefind](https://pagefind.app)                                                              | Suche der Anleitung (Pages)                       | MIT          | ✅ ja      |

<!-- /third-party:liste -->
