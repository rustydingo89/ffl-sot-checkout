#!/usr/bin/env bash
# Fetch the newest ATF FFL list and import it into a WordPress site on the
# SAME machine. Keeps the last good list if anything fails.
#
#   WP_PATH=/var/www/html DATA_DIR=/var/lib/ffl-data tools/refresh-ffl-list.sh
#
# Example cron (monthly, 03:15 on the 3rd):
#   15 3 3 * * WP_PATH=/var/www/html DATA_DIR=/var/lib/ffl-data /path/to/tools/refresh-ffl-list.sh >> /var/log/ffl-refresh.log 2>&1
set -euo pipefail

WP_PATH="${WP_PATH:?set WP_PATH to the WordPress root}"
DATA_DIR="${DATA_DIR:-./ffl-data}"
HERE="$(cd "$(dirname "$0")" && pwd)"

if ! NEW="$(xvfb-run -a python3 "$HERE/fetch_atf_ffl.py" "$DATA_DIR")"; then
  echo "$(date -Is) fetch failed; the site keeps its current list" >&2
  exit 1
fi

# Import refuses to replace the live list unless the new file has at least the
# "Minimum rows" setting (default 50,000) dealers.
wp --path="$WP_PATH" ffl-sot import --ffl="$NEW"
wp --path="$WP_PATH" ffl-sot status
