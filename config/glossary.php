<?php

/*
 * EduKSX-Glossary: Version, Build und Einstellungen (docs/KONZEPT-VERSIONIERUNG.md).
 */

return [
    // Versionsnummer aus der Datei VERSION (nur bei freigegebenem Release geändert)
    'version' => trim((string) @file_get_contents(base_path('VERSION'))) ?: '0.0.0',

    // Vom Deployment gesetzt: Commit, Zeitpunkt, `git describe --tags --long` (Developer Release)
    'build' => env('GLOSSARY_BUILD'),
    // Quellcode der laufenden Version (AGPL-3.0 §13, #336); wer den Code ändert, verweist auf das eigene Repository
    'source_url' => env('GLOSSARY_SOURCE_URL', 'https://github.com/MarkusKeller8200/EduKSX-Glossary'),
    'build_date' => env('GLOSSARY_BUILD_DATE'),
    'build_describe' => env('GLOSSARY_BUILD_DESCRIBE'),
    // Stufe des Builds (Blueprint, docs/GITHUB-ABLAUF.md «Stufe in der Anwendung anzeigen», #649): aus
    // `release.py build-info --stufe dev|beta|rc|stabil` im Workflow «image»; fehlt sie, gilt «dev»
    'stufe' => env('APP_STUFE'),
    'app_version' => env('APP_VERSION'),
    'commit' => env('APP_COMMIT'),

    // Rechte nach dem Rollenmodell aus eduksx/core (#682, docs/ROLLEN-RECHTE.md «Umschalten»): ab Werk aus. Einmal
    // eingeschaltet, gilt das Modell weiter, bis nach dem Ausschalten glossary:rechte-zurueck --ausfuehren lief (Auflage 69)
    'access_core' => filter_var(env('GLOSSARY_ACCESS_CORE', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Adresse des Plattformbetriebs für die Mail beim Umschalten des Rollenmodells (Auflage 70); nötig für das erste
    // Einschalten, wenn noch niemand die Betriebsrolle hat. Leer = nur Konten mit Betriebsrolle
    'operations_email' => (string) env('GLOSSARY_BETRIEB_EMAIL', ''),

    // Repository für «Fehler melden» / «Idee vorschlagen» (vorausgefüllte Issue-Formulare); leer = Knöpfe ausblenden
    'github_repo' => env('GLOSSARY_GITHUB_REPO', 'MarkusKeller8200/EduKSX-Glossary'),

    // Lizenz der Begriffssammlung (DEC-016, #30): vorerst CC BY 4.0, Nennung wie angegeben
    'license' => [
        'name' => 'CC BY 4.0',
        'url' => 'https://creativecommons.org/licenses/by/4.0/deed.de',
        'attribution' => 'EduKSX-Glossary, glossary.eduksx.ch',
    ],

    // API v1 bis zum öffentlichen Betrieb als Vorschau (DEC-016): Felder können sich noch ändern
    'api_stability' => env('GLOSSARY_API_STABILITY', 'preview'),

    // Datenschutzerklärung: Version, deren Kenntnisnahme bei Registrierung bzw. Änderung gespeichert wird (#41, #42)
    // Frühere Adresse, die auf APP_URL weiterleitet (#304), z. B. glossary.markussx.ch nach dem Wechsel auf glossary-dev
    'redirect_host' => (string) env('GLOSSARY_REDIRECT_HOST', ''),

    // Impressum (#411): Vorgaben je Instanz, einstellbar unter Administration › Einstellungen
    'imprint' => [
        'operator' => (string) env('GLOSSARY_IMPRESSUM_BETREIBER', ''),
        'address' => (string) env('GLOSSARY_IMPRESSUM_ADRESSE', ''),
        'email' => (string) env('GLOSSARY_IMPRESSUM_EMAIL', ''),
        'privacy_email' => (string) env('GLOSSARY_IMPRESSUM_DATENSCHUTZ', ''),
        'register' => (string) env('GLOSSARY_IMPRESSUM_UID', ''),
        'content' => (string) env('GLOSSARY_IMPRESSUM_INHALT', ''),
    ],

    // Suchmaschinen (#393): nur die öffentliche Instanz wird indexiert (prod: true). Aus = X-Robots-Tag noindex,
    // robots.txt sperrt alles, keine Sitemap – dev, test und selbst gehostete Kopien konkurrieren nicht mit dem Master.
    'search_engines' => filter_var(env('GLOSSARY_SUCHMASCHINEN', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Selbstregistrierung (#302): Vorgabe des Schalters in den Einstellungen; wirkt nur mit eingerichtetem Versand
    'registration_open' => filter_var(env('GLOSSARY_REGISTRATION_OPEN', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Testkonten für die Bildschirmfotos der Anleitung (#671): nur auf test setzen (langer Zufallswert); leer = aus
    'doku_login_token' => (string) env('GLOSSARY_DOKU_LOGIN_TOKEN', ''),

    // Papierkorb (#286): Tage bis zur endgültigen Löschung; einstellen nur im Betrieb (Super-Admin)
    'trash_days' => (int) env('GLOSSARY_TRASH_DAYS', 30),

    'privacy_version' => env('GLOSSARY_PRIVACY_VERSION', '1.1'),

    // Passwörter (#585, KONZEPT-ANMELDUNG AN5): Abgleich mit bekannten Lecks über einen externen Dienst nur per Schalter
    'password_check_external' => filter_var(env('GLOSSARY_PASSWORD_CHECK_EXTERNAL', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Datenschutzerklärung noch Entwurf (Hinweis auf /datenschutz), bis der Freigabecheck erledigt ist (#42)
    'privacy_draft' => filter_var(env('GLOSSARY_PRIVACY_DRAFT', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Löschfristen (docs/LOESCHKONZEPT.md, #42)
    'retention' => [
        'inactive_months' => (int) env('GLOSSARY_RETENTION_INACTIVE_MONTHS', 24),
        'notice_days' => 30,
        'account_deletion_days' => (int) env('GLOSSARY_RETENTION_ACCOUNT_DELETION_DAYS', 30),   // durch die Verwaltung gelöscht (#626)
        'audit_years' => (int) env('GLOSSARY_RETENTION_AUDIT_YEARS', 1),   // Höchstfrist der Plattform: 1 Jahr (#586)
    ],

    // Spam-Schutz für Formulare: config/eduksx.php › spam aus Core (#739, EDUKSX_SPAM_PROVIDER)

    // Reduzierte Fassung auf GitHub Pages (docs/KONZEPT-HOSTING.md)
    'pages_url' => env('GLOSSARY_PAGES_URL', 'https://markuskeller8200.github.io/EduKSX-Glossary/'),

    // Ko-fi in der Fusszeile (#767): einfacher Link, leer = ausgeblendet
    'sponsor_url' => env('GLOSSARY_SPONSOR_URL', 'https://ko-fi.com/markussxch'),

    // Mail-Versand (#219): mit MAIL_MAILER in der Umgebung gilt diese, die Einstellung in der Administration ist gesperrt
    'mail_env' => env('MAIL_MAILER') !== null,

    // Updates (#177, #178); Hinweis auf neue Versionen: config/eduksx.php › system (#740, EDUKSX_UPDATE_CHECK, Opt-in)
    // Zusätzlicher Schlüssel für «Jetzt aktualisieren» (#177); leer = nur Recht «system» mit zweitem Faktor
    'update_key' => env('GLOSSARY_UPDATE_KEY', ''),
    // Vollständiger Dump (#268): Passwort vorschreiben (Vorgabe aus, später an); Passwort für den Befehl ohne Eingabe
    'dump_require_password' => filter_var(env('GLOSSARY_DUMP_REQUIRE_PASSWORD', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
    'dump_password' => env('GLOSSARY_DUMP_PASSWORD', ''),
    // Sicherungen auf dev mit Wiederherstellung in der Administration (#355) – nur auf dev einschalten
    'dev_backups' => filter_var(env('GLOSSARY_DEV_BACKUPS', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Content Security Policy (#397): zuerst nur melden (Report-Only), mit true zusätzlich erzwingen
    'csp_enforce' => filter_var(env('GLOSSARY_CSP_ENFORCE', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // Statistik ohne Cookies (#495): Tageszähler; false schaltet das Zählen ab
    'usage_enabled' => filter_var(env('GLOSSARY_STATISTIK', true), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // MCP-Server (#261, DEC-029 O2): Vorgabe aus, auf glossary.eduksx.ch eingeschaltet
    'mcp_enabled' => filter_var(env('GLOSSARY_MCP', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,

    // KI-Recherche für Kandidaten (#605): Sprachmodell über eine OpenAI-kompatible Schnittstelle (Vorgabe: Infomaniak AI
    // Tools, Schweiz), nur mit Fundstellen aus öffentlichen Quellen; Ergebnis als Vorschlag des Servicekontos. Vorgabe aus.
    'ai_research' => [
        'enabled' => filter_var(env('GLOSSARY_AI_RESEARCH', false), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE) ?? true,
        'base_url' => (string) env('GLOSSARY_AI_BASE_URL', ''),      // z. B. https://api.infomaniak.com/1/ai/<produkt-id>/openai
        'api_key' => (string) env('GLOSSARY_AI_API_KEY', ''),        // Geheimnis, nur auf dem Server
        'model' => (string) env('GLOSSARY_AI_MODEL', ''),
        'service_account' => (string) env('GLOSSARY_AI_SERVICE_ACCOUNT', ''),   // ID des Servicekontos «KI-Recherche»
        'limit' => (int) env('GLOSSARY_AI_LIMIT', 20),
    ],

    // Entwicklungs-Sync (#478): master, test, development oder instance (Vorgabe)
    'sync_role' => (string) env('GLOSSARY_SYNC_ROLE', 'instance'),
    // Metriken für Prometheus unter /metrics (#192); leer = aus
    'metrics_token' => env('GLOSSARY_METRICS_TOKEN', ''),

    // Anmeldung mit EduKSX-Ident (#185): Werte nur für die Systemprüfung; eingerichtet wird sie in config/eduksx.php
    'ident' => [
        'issuer' => env('EDUKSX_IDENT_ISSUER'),
        'client_id' => env('EDUKSX_IDENT_CLIENT_ID'),
        // Rollen aus Ident (#186): verlangt; ob sie gelten, steht in config/eduksx.php `access_state.local_with_ident`
        'roles' => filter_var(env('GLOSSARY_IDENT_ROLLEN', false), FILTER_VALIDATE_BOOL),
        // Zugangsrolle für alle Mitarbeitenden einer Schule im Manifest (#185); erst nach EduKSX-Ident #161
        'member_role' => filter_var(env('GLOSSARY_IDENT_ZUGANGSROLLE', false), FILTER_VALIDATE_BOOL),
        'url' => env('EDUKSX_IDENT_URL'),
        'has_token' => (string) env('EDUKSX_IDENT_TOKEN', '') !== '',
        // Dienste mit Zugriffstoken von Ident (#188); gilt auch für den Core (AppServiceProvider), der «off» sonst als ein läse
        'service_tokens' => filter_var(env('EDUKSX_IDENT_SERVICE_TOKENS', false), FILTER_VALIDATE_BOOL),
        'trial' => filter_var(env('EDUKSX_IDENT_ERPROBUNG', false), FILTER_VALIDATE_BOOL),
    ],
];
