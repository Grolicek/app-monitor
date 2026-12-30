FROM docker.io/library/node:24-alpine AS interface
WORKDIR /src/server
COPY server/package.json server/package-lock.json server/.npmrc ./
RUN npm ci --no-audit --no-fund
COPY server/vite.config.ts server/tsconfig.json ./
COPY server/public ./public
COPY server/resources ./resources
RUN npm run build

FROM docker.io/library/composer:2 AS composer

FROM docker.io/dunglas/frankenphp:1-php8.5-bookworm AS application
RUN install-php-extensions ldap pcntl pdo_pgsql \
    && apt-get update \
    && apt-get install --yes --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/* \
    && setcap -r /usr/local/bin/frankenphp
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY packaging/container/php.ini /usr/local/etc/php/php.ini
WORKDIR /app/server
COPY product.json release.jso[n] /app/
COPY server/composer.json server/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY server/artisan ./
COPY server/app ./app
COPY server/bootstrap ./bootstrap
COPY server/config ./config
COPY server/database ./database
COPY server/lang ./lang
COPY server/public ./public
COPY server/resources ./resources
COPY server/routes ./routes
COPY --from=interface /src/server/public/build ./public/build
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --no-dev --no-interaction --classmap-authoritative \
    && php artisan route:cache \
    && php artisan event:cache \
    && php artisan view:cache \
    && rm -rf resources/js resources/css

FROM docker.io/library/debian:bookworm-slim
RUN apt-get update \
    && apt-get install --yes --no-install-recommends \
        ca-certificates libargon2-1 libcurl4 libldap-2.5-0 libonig5 libpq5 libreadline8 libsodium23 libsqlite3-0 libssl3 libstdc++6 libxml2 tini zlib1g \
    && rm -rf /var/lib/apt/lists/* /var/cache/* /var/log/* \
    && groupadd --gid 10001 monitor \
    && useradd --uid 10001 --gid monitor --no-create-home --home-dir /tmp --shell /usr/sbin/nologin monitor \
    && install --directory --owner=monitor --group=monitor --mode=0700 /data
COPY --from=application /usr/local/bin/php /usr/local/bin/php
COPY --from=application /usr/local/lib/libphp.so /usr/local/lib/libwatcher-c.so.0 /usr/local/lib/libbrotli*.so.1 /usr/local/lib/
COPY --from=application /usr/local/lib/php/extensions /usr/local/lib/php/extensions
COPY --from=application /usr/local/etc/php/conf.d /usr/local/etc/php/conf.d
COPY --from=application /usr/local/bin/frankenphp /usr/local/bin/frankenphp
COPY packaging/container/php.ini /usr/local/etc/php/php.ini
COPY packaging/container/Caddyfile /etc/caddy/Caddyfile
COPY packaging/container/entrance /etc/caddy/entrance
COPY packaging/container/entrypoint.sh packaging/container/scheduler.sh packaging/container/health.php packaging/container/migrate.php packaging/container/live-keys.php /usr/local/lib/monitor/
COPY packaging/updater /usr/local/lib/monitor/updater
COPY --from=application /app /app
RUN ldconfig && php --version && frankenphp version
ENV APP_ENV=production \
    APP_DEBUG=false \
    APP_CONFIG_CACHE=/tmp/monitor/config.php \
    APP_MAINTENANCE_DRIVER=cache \
    APP_MAINTENANCE_STORE=database \
    DB_CONNECTION=pgsql \
    GODEBUG=cgocheck=0 \
    LARAVEL_STORAGE_PATH=/tmp/monitor/storage \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    MALLOC_ARENA_MAX=2 \
    XDG_CONFIG_HOME=/tmp \
    XDG_DATA_HOME=/data
ARG VERSION=dev
ARG REVISION=
ARG CREATED=
ENV MONITOR_VERSION=$VERSION
LABEL org.opencontainers.image.version=$VERSION \
    org.opencontainers.image.revision=$REVISION \
    org.opencontainers.image.created=$CREATED
WORKDIR /app/server
USER 10001:10001
EXPOSE 8080 8443
STOPSIGNAL SIGTERM
ENTRYPOINT ["tini", "--", "bash", "/usr/local/lib/monitor/entrypoint.sh"]
CMD ["web"]
