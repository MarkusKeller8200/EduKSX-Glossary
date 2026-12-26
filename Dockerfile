# EduKSX-Glossary – Produktions-Image (aus sek-intranet übernommen, SQLite statt JSON-Dateien)
# Build: Composer + Node bauen Abhängigkeiten und Frontend; Laufzeit: PHP 8.5 + Apache.

# Basis-Images fest per Digest (#775): Dependabot («docker») schlägt neue Stände als Pull Request vor. Composer und Node
# stehen als eigene Stufen, damit jedes Basis-Image in einer FROM-Zeile steht.
FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer
FROM node:26-trixie-slim@sha256:a74d637856659a6f5bb7e8e815a0c9c0be1901711ae0d0279c1e8a53e8d0c27e AS node

# ---------- Build ----------
FROM php:8.5-cli@sha256:50449b46baf90d8009a86cfd34d166d89c9a1b04cb44450f9e736dd9bde541bb AS build

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

WORKDIR /app

# PHP-Abhängigkeiten (ohne Entwicklungswerkzeuge)
COPY composer.json composer.lock* ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

# Frontend-Abhängigkeiten
COPY package.json package-lock.json* .npmrc ./
RUN if [ -f package-lock.json ]; then npm ci --no-audit --no-fund; else npm install --no-audit --no-fund; fi

# Quellcode, Autoloader, Frontend-Build (Wayfinder braucht php artisan)
COPY . .
RUN composer dump-autoload --no-dev --optimize --classmap-authoritative \
    && php artisan package:discover --ansi \
    && npm run build \
    && rm -rf node_modules tests

# ---------- Laufzeit ----------
FROM php:8.5-apache@sha256:5a8f5ee1cf2a7d60ea67723cc8447ac7932e894d3c36457e4df77feae9d5a579 AS app

# zip: Excel-Dateien (.xlsx) für Import/Export; sqlite3: Sicherung der Datenbank (.backup); libpq/pdo_pgsql:
# PostgreSQL (#191, #357)
# Apache-Konfiguration «zz-glossary.conf»: nach security.conf von Debian laden, sonst gilt dort «ServerTokens OS»
# (#396). Kopfzeilen, die auch eduksx/core setzt, genau einmal: die Kopie aus PHP entfernen und für alle Antworten
# (auch statische Dateien und Fehler) setzen. HSTS nur über HTTPS (hinter dem Proxy: X-Forwarded-Proto), #542.
# Geschwindigkeit (#754): JSON wie HTML komprimieren (Wechsel innerhalb der Anwendung); Skripte und Stile tragen einen
# Hash im Namen und bleiben ein Jahr im Browser, Fehlerantworten darunter nicht. ETag unverändert lassen: Mit dem
# Anhang «-gzip» von Apache schlügen If-Match und If-None-Match der API fehl.
# Rückkehr von einem Anmeldedienst (#185): ohne Abfrage protokollieren, sie enthält den Code der Anmeldung.
# Seite hinter dem Link zum neuen zweiten Faktor (#894): Der Link steht im Pfad, darum weder im Protokoll noch in einem Verweis.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libzip-dev libpq-dev sqlite3 \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install zip pdo_pgsql \
    && a2enmod rewrite headers \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
        -e 's!^(\s*CustomLog \S+ )combined$!\1combined env=\!eigenes_format\n\1rueckkehr env=rueckkehr\n\1linkseite env=linkseite!' \
        /etc/apache2/sites-available/000-default.conf \
    && grep -q 'env=linkseite' /etc/apache2/sites-available/000-default.conf \
    && printf '%s\n' \
        'ServerName localhost' \
        'ServerTokens Prod' \
        'ServerSignature Off' \
        '<Directory /var/www/html/public>' \
        '    AllowOverride All' \
        '</Directory>' \
        'Header onsuccess unset X-Content-Type-Options' \
        'Header always set X-Content-Type-Options "nosniff"' \
        'Header onsuccess unset Referrer-Policy' \
        'Header always set Referrer-Policy "strict-origin-when-cross-origin"' \
        'Header always set Referrer-Policy "no-referrer" "expr=%{THE_REQUEST} =~ m#^[A-Z]+ /konto/zweiter-faktor/#"' \
        'Header onsuccess unset Permissions-Policy' \
        'Header always set Permissions-Policy "camera=(), microphone=(), geolocation=(), payment=(), usb=()"' \
        'Header onsuccess unset Strict-Transport-Security' \
        'Header always set Strict-Transport-Security "max-age=31536000; includeSubDomains" "expr=%{req:X-Forwarded-Proto} =~ /^https$/ || %{HTTPS} =~ /^on$/"' \
        'AddOutputFilterByType DEFLATE application/json' \
        'DeflateAlterETag NoChange' \
        '<LocationMatch "^/build/assets/">' \
        '    Header set Cache-Control "public, max-age=31536000, immutable" "expr=%{REQUEST_STATUS} =~ /^(200|206|304)$/"' \
        '</LocationMatch>' \
        'SetEnvIf Request_URI "^/anmelden/(extern/[a-z0-9]+/rueck|microsoft/rueckkehr)" rueckkehr eigenes_format' \
        'SetEnvIf Request_URI "^/konto/zweiter-faktor/" linkseite eigenes_format' \
        'LogFormat "%h %l %u %t \"%m /konto/zweiter-faktor/*** %H\" %>s %O \"-\" \"%{User-Agent}i\"" linkseite' \
        'LogFormat "%h %l %u %t \"%m %U %H\" %>s %O \"-\" \"%{User-Agent}i\"" rueckkehr' \
        > /etc/apache2/conf-enabled/zz-glossary.conf \
    && apache2ctl -t \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf '%s\n' \
        'expose_php=Off' \
        'upload_max_filesize=10M' \
        'post_max_size=12M' \
        'memory_limit=256M' \
        'opcache.enable=1' \
        'opcache.validate_timestamps=0' \
        > "$PHP_INI_DIR/conf.d/glossary.ini"

WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /app /var/www/html
COPY docker/entrypoint.sh /usr/local/bin/glossary-entrypoint
RUN chmod +x /usr/local/bin/glossary-entrypoint

# Stand des Images (#175): aus der CI (Workflow «image»); ein Deployment kann die Werte über .env überschreiben
ARG GLOSSARY_BUILD=""
ARG GLOSSARY_BUILD_DATE=""
ARG GLOSSARY_BUILD_DESCRIBE=""
# Stufe als Stempel hinter der Version (#649): release.py build-info; ohne APP_STUFE zeigt die App «dev»
ARG APP_VERSION=""
ARG APP_STUFE=""
ARG APP_COMMIT=""
ENV GLOSSARY_BUILD=$GLOSSARY_BUILD \
    GLOSSARY_BUILD_DATE=$GLOSSARY_BUILD_DATE \
    GLOSSARY_BUILD_DESCRIBE=$GLOSSARY_BUILD_DESCRIBE \
    APP_VERSION=$APP_VERSION \
    APP_STUFE=$APP_STUFE \
    APP_COMMIT=$APP_COMMIT

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_FORMAT=json \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    DB_CONNECTION=sqlite \
    DB_DATABASE=/var/www/html/storage/app/database/glossary.sqlite

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD php -r 'exit(@file_get_contents("http://127.0.0.1/up") === false ? 1 : 0);'

ENTRYPOINT ["glossary-entrypoint"]
CMD ["apache2-foreground"]
