#!/usr/bin/env bash
# Build the installable plugin zip: ffl-sot-checkout.zip with one top-level
# ffl-sot-checkout/ folder. Only runtime files go in; tests, CI, vendor,
# demo and tools stay out.
#
#   tools/build-zip.sh            -> ./ffl-sot-checkout.zip
#   tools/build-zip.sh /tmp/out   -> /tmp/out/ffl-sot-checkout.zip
set -euo pipefail

root="$(cd "$(dirname "$0")/.." && pwd)"
out_dir="${1:-$root}"
mkdir -p "$out_dir"
out_dir="$(cd "$out_dir" && pwd)"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT

dest="$stage/ffl-sot-checkout"
mkdir -p "$dest"
cd "$root"
for f in ffl-sot-checkout.php freemius-init.php uninstall.php readme.txt README.md CHANGELOG.md LICENSE; do
	cp "$f" "$dest/"
done
cp -R assets src languages "$dest/"
mkdir -p "$dest/vendor"
cp -R vendor/freemius "$dest/vendor/"
find "$dest" -name '.DS_Store' -delete

rm -f "$out_dir/ffl-sot-checkout.zip"
if command -v zip >/dev/null 2>&1; then
	(cd "$stage" && zip -qrX "$out_dir/ffl-sot-checkout.zip" ffl-sot-checkout)
else
	python3 - "$stage" "$out_dir/ffl-sot-checkout.zip" <<'PY'
import os, sys, zipfile
stage, out = sys.argv[1], sys.argv[2]
with zipfile.ZipFile(out, 'w', zipfile.ZIP_DEFLATED) as z:
    for d, dirs, files in os.walk(stage):
        dirs.sort()
        for name in sorted(dirs):
            z.write(os.path.join(d, name), os.path.relpath(os.path.join(d, name), stage) + '/')
        for name in sorted(files):
            z.write(os.path.join(d, name), os.path.relpath(os.path.join(d, name), stage))
PY
fi
echo "$out_dir/ffl-sot-checkout.zip"
