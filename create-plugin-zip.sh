#!/usr/bin/env bash
# Build kennelflow-vet.zip for WordPress.org / manual install. Run from this directory: ./create-plugin-zip.sh
# Note: root-only "vendor/*" so bundled assets (e.g. assets/vendor) stay in the zip.
set -euo pipefail
cd "$(dirname "$0")"

zip -r kennelflow-vet.zip . \
	-x "*/.cursorrules" -x "*/.cursor/*" \
	-x "*/.git/*" -x "*/.github/*" -x "*/.gitignore" -x "*/.gitattributes" \
	-x "*/node_modules/*" -x "*/.DS_Store" \
	-x "vendor/*" \
	-x "*/assets/src/*" \
	-x "*/tests/*" -x "*/phpunit.xml" -x "*/phpunit.xml.dist" \
	-x "*/phpcs.xml" -x "*/phpcs.xml.dist" -x "*/phpcs-security.xml" \
	-x "extras/*" -x "*/extras/*" \
	-x "*/.deploy-trigger" -x "*/.deploy-test" \
	-x "*.zip" -x "*.sh" -x "*.md" \
	-x "create-plugin-zip.sh"

echo "Created kennelflow-vet.zip"
