#!/usr/bin/env bash
set -euo pipefail

umask 077

readonly files_address='@DOWNLOAD@'
readonly files_checksum='@CHECKSUM@'
readonly files_name=monitor-host.tar.gz

stop_with() {
    printf '%s\n' "$*" >&2
    exit 1
}

need_tools() {
    local tool

    for tool in curl tar gzip sha256sum mktemp; do
        command -v "$tool" >/dev/null || stop_with "The program $tool is missing. Install it with the package manager of this host and run the same command again."
    done
}

fetch_files() {
    local target="$1" beside
    beside="$(dirname "${BASH_SOURCE[0]:-/nowhere/install.sh}")/$files_name"

    if [[ -r "$beside" ]]; then
        cp "$beside" "$target"
    elif ! curl --fail --location --silent --show-error --retry 3 --output "$target" "$files_address/$files_name"; then
        stop_with "The files cannot be loaded from $files_address. Nothing was changed. Check the connection of this host and run the same command again."
    fi
}

main() {
    local archive
    [[ "$files_checksum" =~ ^[0-9a-f]{64}$ ]] || stop_with 'This is the source of the program. Take install.sh from the page of a release.'
    need_tools
    folder="$(mktemp --directory)"
    trap 'rm -rf "${folder:?}"' EXIT
    archive="$folder/$files_name"
    fetch_files "$archive"

    if ! printf '%s  %s\n' "$files_checksum" "$archive" | sha256sum --check --status; then
        stop_with 'The loaded files are damaged or belong to another release. Nothing was changed. Run the same command again.'
    fi

    tar --extract --gzip --no-same-owner --file "$archive" --directory "$folder"
    bash "$folder/monitor-host/monitor-setup" install "$@"
}

main "$@"
exit
