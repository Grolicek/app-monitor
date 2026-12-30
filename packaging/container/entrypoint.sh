#!/usr/bin/env bash
set -euo pipefail

readonly library=/usr/local/lib/monitor

require_key() {
    if [[ -z "${APP_KEY:-}" ]]; then
        echo "APP_KEY is missing. Run monitor-setup install on the host. It creates the key, or says how to bring back the one that belongs to the data." >&2
        exit 78
    fi
}

derive_address() {
    if [[ -z "${MONITOR_DOMAIN:-}" ]]; then
        unset MONITOR_DOMAIN
        export XDG_DATA_HOME=/tmp
    elif [[ -z "${APP_URL:-}" ]]; then
        export APP_URL="https://${MONITOR_DOMAIN}"
    fi

    if [[ "${APP_URL:-}" == https://* ]]; then
        export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}"
    fi
}

choose_entrance() {
    if [[ "${LISTEN_FDS:-0}" -eq 0 ]]; then
        export MONITOR_ENTRANCE=port
    elif [[ -z "${MONITOR_DOMAIN:-}" ]]; then
        export MONITOR_ENTRANCE=socket
    elif [[ "$LISTEN_FDS" -ge 2 ]]; then
        export MONITOR_ENTRANCE=socket-domain
    else
        echo "MONITOR_DOMAIN needs a second address for HTTPS. Run monitor-setup change --reach domain on the host, it opens both." >&2
        exit 78
    fi
}

derive_live_keys() {
    read -r MONITOR_LIVE_PUBLISHER_KEY MONITOR_LIVE_SUBSCRIBER_KEY < <(php "$library/live-keys.php")
    export MONITOR_LIVE_PUBLISHER_KEY MONITOR_LIVE_SUBSCRIBER_KEY
}

prepare() {
    require_key
    derive_address
    mkdir -p "$LARAVEL_STORAGE_PATH"
    cp -R /app/server/storage/. "$LARAVEL_STORAGE_PATH"
    php artisan config:cache --quiet
    php "$library/migrate.php"
}

case "${1:-web}" in
    web)
        prepare
        choose_entrance
        derive_live_keys
        exec frankenphp run --config /etc/caddy/Caddyfile
        ;;
    worker)
        prepare
        exec php artisan queue:work --sleep=2 --timeout=80 --memory=128 --max-time=86400
        ;;
    scheduler)
        prepare
        exec bash "$library/scheduler.sh"
        ;;
    migrate)
        prepare
        ;;
    *)
        exec "$@"
        ;;
esac
