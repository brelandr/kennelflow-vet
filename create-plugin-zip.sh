#!/usr/bin/env bash
# LTWD zip hygiene: no ._*, .DS_Store, .git, node_modules, .cursor*, backups or secrets in any zip built here.
[ -r "$HOME/wordpress-plugins/_shared/zip-hygiene.sh" ] && . "$HOME/wordpress-plugins/_shared/zip-hygiene.sh"
#
# Build kennelflow-vet.zip for WordPress.org / manual install (run from this directory):
#   ./create-plugin-zip.sh
#
# Packaging uses rsync staging so root-level hidden/dev paths (.git/, .cursorrules,
# .gitignore, …) cannot slip into the archive. ZIP contains a single top-level folder
# slug (recommended for SVN “Add from zip” / typical installs).
#
# Note: only the root vendor/ folder is omitted so bundled deps under assets/ remain.
#
set -euo pipefail

PLUGIN_SLUG="kennelflow-vet"
ROOT="$(cd "$(dirname "$0")" && pwd)"
OUT_ZIP="$ROOT/${PLUGIN_SLUG}.zip"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

DESTDIR="$TMP/${PLUGIN_SLUG}"
mkdir -p "$DESTDIR"

# rsync: trailing slash on source copies contents into DESTDIR.
rsync -a "$ROOT/" "$DESTDIR/" \
	--exclude='.git/' \
	--exclude='.github/' \
	--exclude='.cursor/' \
	--exclude='/.wordpress-org/' \
	--exclude='.cursorrules' \
	--exclude='.gitignore' \
	--exclude='.gitattributes' \
	--exclude='.editorconfig' \
	--exclude='.vscode/' \
	--exclude='.idea/' \
	--exclude='.travis.yml' \
	--exclude='.gitlab-ci.yml' \
	--exclude='.deploy-trigger' \
	--exclude='.deploy-test' \
	--exclude='.DS_Store' \
	--exclude='.env' \
	--exclude='.env.*' \
	--exclude='._*' \
	--exclude='node_modules/' \
	--exclude='/vendor/' \
	--exclude='/tests/' \
	--exclude='/extras/' \
	--exclude='/phpunit.xml' \
	--exclude='/phpunit.xml.dist' \
	--exclude='/phpcs.xml' \
	--exclude='/phpcs.xml.dist' \
	--exclude='/phpcs-security.xml' \
	--exclude='*.zip' \
	--exclude='*.sh' \
	--exclude='*.md'

rm -f "$OUT_ZIP"
( cd "$TMP" && zip -r "$OUT_ZIP" "${PLUGIN_SLUG}" )

echo "Created ${OUT_ZIP}"
