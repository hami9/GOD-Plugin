#!/usr/bin/env bash
# Build a clean WordPress.org Plugin Directory submission ZIP (`dist/god-package-wporg.zip`):
#  - Uses slug `god-package` matching `Plugin Name: GOD Package` and `Text Domain: god-package`
#  - Strips third-party GitHub self-updater (`includes/class-github-updater.php`) & `Update URI:` header
#  - Omits the Coder subsystem and applies the reviewed directory-only integration changes.
#  - Keeps `readme.txt` and `LICENSE`, removes `README.md` and dev/test files
# Usage: bash bin/build-wporg.sh [ref]
set -euo pipefail
cd "$(dirname "$0")/.."

REF="${1:-HEAD}"
SLUG="god-package"
OUT="dist"
ZIP_NAME="god-package-wporg.zip"

git rev-parse --verify "$REF^{commit}" >/dev/null
mkdir -p "$OUT"

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/$SLUG"
git archive --format=tar "$REF" | tar -x -C "$tmp/$SLUG"

# Apply the profile from the same committed ref as the archived source.
# Missing build inputs or conflicting integration changes must fail the build.
git show "$REF:bin/wporg-profile.patch" > "$tmp/profile.patch"
( cd "$tmp/$SLUG" && GIT_CEILING_DIRECTORIES="$tmp" git apply --whitespace=nowarn "$tmp/profile.patch" )
rm "$tmp/$SLUG"/{README.md,includes/class-github-updater.php}
rm "$tmp/$SLUG"/includes/growth/class-growth-{coder-pro,snippets}.php
rm "$tmp/$SLUG"/assets/images/brand/god-coder-*

PY_BIN=python3
# Package cleanly into dist/god-package-wporg.zip.
rm -f "$OUT/$ZIP_NAME" "$OUT/$ZIP_NAME.sha256"
"$PY_BIN" - "$tmp" "$SLUG" "$OUT/$ZIP_NAME" <<'PY'
import os, sys, zipfile
root, slug, dest = sys.argv[1], sys.argv[2], sys.argv[3]
base = os.path.join(root, slug)
with zipfile.ZipFile(dest, "w", zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
    for dirpath, dirnames, filenames in os.walk(base):
        dirnames.sort()
        filenames.sort()
        for fn in filenames:
            full = os.path.join(dirpath, fn)
            rel = os.path.relpath(full, root).replace("\\", "/")
            zf.write(full, rel)
PY

( cd "$OUT" && sha256sum "$ZIP_NAME" > "$ZIP_NAME.sha256" )

# Sanity check: verify WordPress.org header rules (no 'plugin' in name, distinct Plugin/Author URIs, matching Text Domain, no dotfiles).
"$PY_BIN" - "$tmp/$SLUG/god-seo.php" "$tmp/$SLUG/readme.txt" "$OUT/$ZIP_NAME" "$SLUG" <<'PY'
import re, sys, zipfile
php_src = open(sys.argv[1], "r", encoding="utf-8").read()
rm_first = open(sys.argv[2], "r", encoding="utf-8").readline()
slug = sys.argv[4]
m = re.search(r"Plugin Name:\s*(.+)", php_src)
pu = re.search(r"Plugin URI:\s*(\S+)", php_src)
au = re.search(r"Author URI:\s*(\S+)", php_src)
td = re.search(r"Text Domain:\s*(\S+)", php_src)
assert m, "Plugin Name header missing"
assert "plugin" not in m.group(1).lower(), f"Restricted word 'plugin' in Plugin Name: {m.group(1)}"
assert "plugin" not in rm_first.lower(), f"Restricted word 'plugin' in readme.txt title: {rm_first}"
assert pu and au and pu.group(1).rstrip("/") != au.group(1).rstrip("/"), "Plugin URI and Author URI must differ"
assert td and td.group(1) == slug, f"Text Domain ({td.group(1) if td else None}) != slug ({slug})"
with zipfile.ZipFile(sys.argv[3], "r") as zf:
    names = zf.namelist()
    assert zf.testzip() is None, "Archive CRC failure"
    assert "Update URI:" not in php_src, "External update header in directory build"
    for name in names:
        assert name.startswith(slug + "/"), f"Unexpected package root: {name}"
        if name.endswith((".php", ".js", "readme.txt")):
            body = zf.read(name)
            for feature in (b"God_Seo_Growth_Snippets", b"God_Seo_Growth_Coder_Pro",
                            b"God_Seo_Github_Updater", b"god_seo_snippets_runtime",
                            b"service_worker_js", b"build_dropin_code"):
                assert feature not in body, f"Excluded feature {feature!r} in {name}"
        if name.endswith(".php"):
            assert not re.search(rb'<<<[A-Za-z_"]', body), f"Unexpected heredoc in {name}"
    dots = [n for n in names if any(part.startswith(".") for part in n.split("/"))]
    assert not dots, f"Hidden dotfiles in ZIP: {dots}"
print("WPORG HEADER & ZIP CHECK OK:", m.group(1).strip(), "| text-domain:", td.group(1), "|", pu.group(1), "!=", au.group(1))
PY

echo "Built $OUT/$ZIP_NAME (WordPress.org clean package from $(git rev-parse --short "$REF"))"
cat "$OUT/$ZIP_NAME.sha256"
