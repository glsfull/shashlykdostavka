#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
state=$(mktemp -d)
test_port=${SHASHLYK_TEST_PORT:-19183}
export SHASHLYK_ORIGIN="http://127.0.0.1:$test_port"
export SHASHLYK_DATABASE="$state/store.sqlite"
export SHASHLYK_ORDERS_ENABLED=1 SHASHLYK_INDEXING_ENABLED=1
export SHASHLYK_MENU_CDN_REVISION=564ec8486e72e2d8ff3854529d563c95ce6c2821
mkdir "$state/sessions"
php -d "session.save_path=$state/sessions" -S "127.0.0.1:$test_port" -t public public/router.php > "$state/server.log" 2>&1 &
server=$!
cleanup() {
    kill "$server" 2>/dev/null || true
    wait "$server" 2>/dev/null || true
    rm -rf "$state"
}
trap cleanup EXIT
for attempt in {1..30}; do
    if curl --silent --fail "$SHASHLYK_ORIGIN/robots.txt" > /dev/null; then break; fi
    sleep .1
done
if ! php -d "session.save_path=$state/sessions" experiments/acceptance.php; then
    tail -100 "$state/server.log"
    exit 1
fi
php bin/backup.php
