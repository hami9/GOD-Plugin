#!/usr/bin/env bash
# Build a clean WordPress.org Plugin Directory submission ZIP (`dist/god-package-wporg.zip`):
#  - Uses slug `god-package` matching `Plugin Name: GOD Package` and `Text Domain: god-package`
#  - Strips third-party GitHub self-updater (`includes/class-github-updater.php`) & `Update URI:` header
#  - Enables `GOD_SEO_WPORG_BUILD` and `GOD_SEO_DISABLE_PHP_SNIPPETS` (WordPress.org Guidelines #4/#8)
#  - Removes dead eval() calls in PHP-disabled snippet runners for PCP automated scan compliance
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

# Remove GitHub updater & non-wp.org readme cleanly.
rm -f "$tmp/$SLUG/includes/class-github-updater.php" "$tmp/$SLUG/README.md"

PY_BIN="python3"
if ! command -v "$PY_BIN" >/dev/null 2>&1; then
  PY_BIN="python"
fi

# Strip Update URI header & inject WordPress.org compliance constants into god-seo.php,
# and strip dead eval() calls in PHP-snippet runners (PHP snippets are disabled via GOD_SEO_DISABLE_PHP_SNIPPETS).
"$PY_BIN" - "$tmp/$SLUG" <<'PY'
import os, re, sys
root = sys.argv[1]

# 1. god-seo.php
p = os.path.join(root, "god-seo.php")
src = open(p, "r", encoding="utf-8").read()
src = re.sub(r"^\s*\*\s*Update URI:.*\r?\n", "", src, flags=re.MULTILINE)
marker = "define( 'GOD_SEO_VERSION',"
inject = (
    "if ( ! defined( 'GOD_SEO_WPORG_BUILD' ) ) {\n"
    "\tdefine( 'GOD_SEO_WPORG_BUILD', true );\n"
    "}\n"
    "if ( ! defined( 'GOD_SEO_DISABLE_PHP_SNIPPETS' ) ) {\n"
    "\tdefine( 'GOD_SEO_DISABLE_PHP_SNIPPETS', true );\n"
    "}\n"
)
assert marker in src, "GOD_SEO_VERSION marker missing"
src = src.replace(marker, inject + marker, 1)
open(p, "w", encoding="utf-8", newline="\n").write(src)

# 2. Remove dead eval() calls from PHP-disabled snippet runners for WordPress.org PCP compliance.
for rel, old_pat, repl in [
    (
        "includes/growth/class-growth-coder-pro.php",
        r"eval\(\s*'\?>'\s*\.\s*\$code\s*\);[^\n]*",
        "echo ''; // PHP execution disabled in WordPress.org build.",
    ),
    (
        "includes/growth/class-growth-snippets.php",
        r"eval\(\s*\$code\s*\);[^\n]*",
        "return; // PHP execution disabled in WordPress.org build.",
    ),
]:
    fp = os.path.join(root, rel)
    txt = open(fp, "r", encoding="utf-8").read()
    new_txt, n = re.subn(old_pat, repl, txt)
    assert n == 1, f"Expected 1 eval() replacement in {rel}, got {n}"
    open(fp, "w", encoding="utf-8", newline="\n").write(new_txt)

# 3. Verify ZERO heredoc syntax (<<<IDENT or <<<"IDENT") remains in any PHP file of the wp.org package.
for dp, _, fns in os.walk(root):
    for fn in fns:
        if fn.endswith(".php"):
            fp = os.path.join(dp, fn)
            content = open(fp, "r", encoding="utf-8").read()
            assert not re.search(r'<<<[A-Za-z_"]', content), f"Forbidden heredoc found in {fp}"
print("WPORG CODE TRANSFORM OK")
PY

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
    dots = [n for n in zf.namelist() if any(part.startswith(".") for part in n.split("/"))]
    assert not dots, f"Hidden dotfiles in ZIP: {dots}"
print("WPORG HEADER & ZIP CHECK OK:", m.group(1).strip(), "| text-domain:", td.group(1), "|", pu.group(1), "!=", au.group(1))
PY

echo "Built $OUT/$ZIP_NAME (WordPress.org clean package from $(git rev-parse --short "$REF"))"
cat "$OUT/$ZIP_NAME.sha256"
