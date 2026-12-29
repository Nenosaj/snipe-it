#!/usr/bin/env bash
set -euo pipefail
find app routes -type f -name '*.php' -print0 | xargs -0 -n1 php -l >/dev/null
