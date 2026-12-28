#!/bin/sh
set -eu

data=/var/lib/snipeit/data
test -d "$data" || exit 0 # The upstream entrypoint handles fresh volumes.
metadata=$(stat -c '%u:%g:%a' "$data")
case "$metadata" in
    950:*) ;;
    *) exit 0 ;; # This repair is scoped to the migrated storage ownership.
esac
test -d "$data/uploads"
test -d "$data/private_uploads"
test "$(readlink /var/www/html/public/uploads)" = "$data/uploads"
test "$(readlink /var/www/html/storage/private_uploads)" = "$data/private_uploads"
case "$metadata" in
    950:950:700) chgrp 50 "$data"; chmod g+x "$data" ;;
    950:50:700) chmod g+x "$data" ;;
    950:50:710) ;;
    *) printf '%s\n' 'Unexpected ownership or mode on migrated Snipe-IT storage.' >&2; exit 1 ;;
esac
