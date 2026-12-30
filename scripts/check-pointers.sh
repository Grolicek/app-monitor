#!/usr/bin/env bash
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

search_status=0
git grep --untracked -nE 'docs/|documentation|README' -- compose.yaml packaging ':!packaging/e2e' || search_status=$?

if [[ "$search_status" -eq 0 ]]; then
    echo "A program says what to do on the spot and points to no documentation" >&2
    exit 1
fi

if [[ "$search_status" -ne 1 ]]; then
    exit "$search_status"
fi

echo "No program points to documentation"
