#!/usr/bin/env bash
set -euo pipefail

is_stopping=false
pause=

stop() {
    is_stopping=true
    php artisan schedule:interrupt --quiet || true
    if [[ -n "$pause" ]]; then
        kill "$pause" 2>/dev/null || true
    fi
}

wait_for_next_minute() {
    sleep "$((60 - $(date +%s) % 60))" &
    pause=$!
    wait "$pause" || true
    pause=
}

trap stop TERM INT

while true; do
    wait_for_next_minute

    if [[ "$is_stopping" == true ]]; then
        break
    fi

    php artisan schedule:run --quiet &
done

wait
