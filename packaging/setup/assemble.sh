#!/usr/bin/env bash
set -euo pipefail

if [[ $# -ne 4 ]]; then
    echo 'Usage: assemble.sh VERSION IMAGES DOWNLOAD FOLDER' >&2
    exit 1
fi

readonly version="$1"
readonly images="${2,,}"
readonly download="${3%/}"
readonly target="$4"
packaging="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
readonly packaging

[[ "$version" =~ ^[0-9]+\.[0-9]+\.[0-9]+(-[0-9A-Za-z.-]+)?$ ]] || { echo 'VERSION looks like 1.2.3' >&2; exit 1; }
[[ "$images" =~ ^[a-z0-9][a-z0-9._:/-]*$ ]] || { echo 'IMAGES is a registry with a path' >&2; exit 1; }
[[ "$download" =~ ^https?://[A-Za-z0-9._:/-]+$ ]] || { echo 'DOWNLOAD is the address of the files' >&2; exit 1; }

channel=stable

if [[ "$version" == *-* ]]; then
    channel="$version"
fi

stamp() {
    sed -e "s|@VERSION@|$version|g" -e "s|@IMAGES@|$images|g" -e "s|@CHANNEL@|$channel|g" \
        -e "s|@DOWNLOAD@|$download|g" -e "s|@CHECKSUM@|${checksum:-}|g" "$1"
}

mkdir -p "$target"
work="$(mktemp --directory)"
trap 'rm -rf "${work:?}"' EXIT
files="$work/monitor-host"
mkdir -p "$files/quadlet" "$files/updater" "$files/agent"
cp "$packaging"/quadlet/monitor* "$files/quadlet/"
cp "$packaging"/updater/monitor-updater* "$files/updater/"
cp "$packaging/../compose.yaml" "$files/"
cp "$packaging/agent/monitor-agent.socket" "$files/agent/"
stamp "$packaging/agent/monitor-agent.container" > "$files/agent/monitor-agent.container"
stamp "$packaging/setup/monitor-setup" > "$files/monitor-setup"
find "$files" -type d -exec chmod 0755 {} +
find "$files" -type f -exec chmod 0644 {} +
chmod 0755 "$files/monitor-setup" "$files/updater/monitor-updater"
tar --create --sort=name --owner=0 --group=0 --numeric-owner --mtime=@0 --directory "$work" monitor-host | gzip --no-name > "$target/monitor-host.tar.gz"
checksum="$(sha256sum "$target/monitor-host.tar.gz" | cut -d ' ' -f 1)"
stamp "$packaging/setup/install.sh" > "$target/install.sh"
cp "$files/monitor-setup" "$files/compose.yaml" "$target/"
