#!/usr/bin/env bash
# Build the installable plugin ZIP from a git ref (default HEAD) and write a
# SHA-256 manifest of every packaged file plus the archive checksum.
#   bash bin/build-zip.sh [ref]   ->  dist/god-seo.zip, dist/god-seo.zip.sha256, dist/MANIFEST.sha256
# The archive is built with `git archive`, so only committed files are packaged
# (uncommitted edits never leak into a release) and file times come from the commit.
set -euo pipefail
cd "$(dirname "$0")/.."

REF="${1:-HEAD}"
PREFIX="god-seo-pro"   # Installed folder name; keep stable so updates replace the existing plugin.
OUT="dist"

git rev-parse --verify "$REF^{commit}" >/dev/null
rm -rf "$OUT"
mkdir -p "$OUT"

git archive --format=zip --prefix="$PREFIX/" -o "$OUT/god-seo.zip" "$REF"

# Manifest: hash of every packaged file, computed from the same tree.
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
git archive --format=tar "$REF" | tar -x -C "$tmp"
( cd "$tmp" && find . -type f -print0 | sort -z | xargs -0 sha256sum ) > "$OUT/MANIFEST.sha256"
( cd "$OUT" && sha256sum god-seo.zip > god-seo.zip.sha256 )

# Sanity checks: version in the package matches the source, no dev files leaked.
VERSION="$(git show "$REF:god-seo.php" | grep -oP "define\( 'GOD_SEO_VERSION', '\K[^']+")"
unzip -p "$OUT/god-seo.zip" "$PREFIX/god-seo.php" | grep -q "GOD_SEO_VERSION', '$VERSION'"
if unzip -l "$OUT/god-seo.zip" | grep -E "$PREFIX/(tests|\.github|bin)/" >/dev/null; then
  echo "Dev files leaked into the package" >&2
  exit 1
fi

echo "Built $OUT/god-seo.zip (v$VERSION from $(git rev-parse --short "$REF"))"
cat "$OUT/god-seo.zip.sha256"
