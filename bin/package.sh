#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
tar --exclude='public/router.php' --exclude='bin/package.sh' -czf "${1:?Укажите абсолютный путь к архиву}" app bin public
