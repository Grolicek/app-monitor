#!/usr/bin/env bash
set -euo pipefail

cd "$(git rev-parse --show-toplevel)"

read_product_value() {
    sed -n "s/^ *\"$1\": *\"\([^\"]*\)\".*/\1/p" product.json
}

to_pattern() {
    printf '%s' "$1" | sed 's/[-_ ]/[-_ ]?/g'
}

name="$(read_product_value name)"
slug="$(read_product_value slug)"

if [[ -z "$name" || -z "$slug" ]]; then
    echo "product.json needs a name and a slug" >&2
    exit 2
fi

search_status=0
git grep -niE -e "$(to_pattern "$name")" -e "$(to_pattern "$slug")" \
    -- ':!product.json' ':!README.md' || search_status=$?

if [[ "$search_status" -eq 0 ]]; then
    echo "The product name belongs in product.json only" >&2
    exit 1
fi

if [[ "$search_status" -ne 1 ]]; then
    exit "$search_status"
fi

echo "The product name stays out of the code"
