# syntax=docker/dockerfile:1
# Build from the repository root: docker build -f web/Dockerfile .

FROM dunglas/frankenphp:1-php8.4-bookworm AS php
RUN install-php-extensions pdo_pgsql pdo_mysql redis intl zip gd exif bcmath pcntl opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends postgresql-common ca-certificates \
    && /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh -y \
    && apt-get install -y --no-install-recommends postgresql-client-16 \
    && rm -rf /var/lib/apt/lists/*
# PHP before this version lets a stranger run code on the server (PHP2Shell, CVE-2026-109618 and CVE-2026-109619).
# An old copy of the base image stops here, and never goes live.
RUN php -r 'version_compare(PHP_VERSION, "8.4.28", ">=") || (fwrite(STDERR, "PHP ".PHP_VERSION." is not safe. Pull a newer base image.\n") && exit(1)); echo "PHP ", PHP_VERSION, "\n";'
WORKDIR /app

FROM php AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY web/composer.json web/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction
COPY web/ ./
RUN composer dump-autoload --no-dev --classmap-authoritative --no-scripts

FROM node:22-slim AS pages
WORKDIR /repo/web
COPY web/package.json web/package-lock.json ./
RUN npm ci --ignore-scripts --no-audit --no-fund
COPY shared/ /repo/shared/
COPY web/ ./
RUN npm run build

# Makes finished pages, so Google and AI search can read them.
FROM node:22-slim AS ssr
ENV NODE_ENV=production
WORKDIR /app
COPY web/package.json ./
COPY --from=pages /repo/web/bootstrap/ssr ./bootstrap/ssr
USER node
EXPOSE 13714
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s CMD node -e "fetch('http://127.0.0.1:13714/health').then(r=>process.exit(r.ok?0:1),()=>process.exit(1))"
CMD ["node", "bootstrap/ssr/app.js"]

FROM php AS app
# Makes the reels that members share. The worker for reels is the only one that uses it.
RUN apt-get update && apt-get install -y --no-install-recommends ffmpeg && rm -rf /var/lib/apt/lists/*
ARG VERSION=local
ENV APP_VERSION=$VERSION SERVER_NAME=:8080 XDG_CONFIG_HOME=/tmp/caddy XDG_DATA_HOME=/tmp/caddy
COPY web/docker/php.ini $PHP_INI_DIR/conf.d/sre.ini
COPY --from=vendor /app ./
COPY --from=pages /repo/web/public/build ./public/build
RUN mkdir -p storage/app/private storage/app/public storage/app/backups storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && setcap -r /usr/local/bin/frankenphp \
    && chmod +x docker/start.sh
USER www-data
EXPOSE 8080
ENTRYPOINT ["/app/docker/start.sh"]
CMD ["frankenphp", "run", "--config", "/app/docker/Caddyfile"]
# A shared server can be busy when ten containers start together, so the first minute does not count against it.
HEALTHCHECK --interval=10s --timeout=5s --start-period=60s --retries=5 CMD curl -fsS http://127.0.0.1:8080/up || exit 1
