#!/usr/bin/env bash
# LTWD zip hygiene: no ._*, .DS_Store, .git, node_modules, .cursor*, backups or secrets in any zip built here.
[ -r "$HOME/wordpress-plugins/_shared/zip-hygiene.sh" ] && . "$HOME/wordpress-plugins/_shared/zip-hygiene.sh"
#
# Build a WordPress.org–style zip: one top-level folder {slug}/ matching the plugin slug.
#
# Review / SVN expectations (never exclude these via rsync below):
#   - Human-readable TS/React/CSS/JSX: assets/src/
#   - Bundled runtime assets shipped by the plugin: assets/dist/ (Cornerstone3D is bundled into dicom-viewer.js)
#   - NPM / TS toolchain metadata: package.json, package-lock.json, tsconfig.json
#   - Rebuild entrypoints: scripts/build-assets.mjs, vite.*.config.js
#
# This .sh file is excluded from the zip: WordPress.org Plugin Check flags shell scripts as
# "application_detected" / not permitted in the distributed package. Run this script only locally
# (or from CI) before uploading; keep a copy in this repo for maintainers.
#
# Still excluded: vendor/, node_modules/, release/, Composer dev tooling, editor/VCS dirs,
# extras/ (maintainer-only MU-plugins / traces — never ship), local-maintainer wrappers
# (create-plugin-zip.sh), and staging-only build scripts.
#
# Usage:
#   ./scripts/build-wordpress-org-zip.sh              # reads version from kennelflow-vet.php header
#   ./scripts/build-wordpress-org-zip.sh 0.2.0        # optional version override (filename only)
#
# Output: ./release/kennelflow-vet-{version}.zip
#
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
SLUG='kennelflow-vet'
MAIN_PHP="${ROOT}/${SLUG}.php"

if [[ ! -f "${MAIN_PHP}" ]]; then
	echo "ERROR: Expected main file missing: ${MAIN_PHP}" >&2
	exit 1
fi

if [[ "${1:-}" != '' ]]; then
	VERSION="${1}"
else
	VERSION="$(sed -nE "s/^[[:space:]]*\*[[:space:]]*Version:[[:space:]]*([0-9a-z.-]+).*$/\\1/ip" "${MAIN_PHP}")"
	VERSION="$(echo "${VERSION}" | head -n1 | tr -d '\r')"
fi

if [[ -z "${VERSION}" ]]; then
	echo "ERROR: Could not resolve version (pass as first argument or fix * Version: in ${MAIN_PHP})." >&2
	exit 1
fi

OUT_DIR="${ROOT}/release"
OUT_ZIP="${OUT_DIR}/${SLUG}-${VERSION}.zip"

STAGE="$(mktemp -d "${TMPDIR:-/tmp}/${SLUG}.zipstaging.XXXXXX")"
cleanup() {
	rm -rf "${STAGE}"
}
trap cleanup EXIT

# Avoid AppleDouble / Finder resource forks inside the staged tree (macOS).
export COPYFILE_DISABLE=1

DEST="${STAGE}/${SLUG}"
mkdir -p "${DEST}"

# Fail before staging if reviewer-required sources or build metadata are absent locally.
declare -a PREREQ_ROOT_PATHS=(
	'package.json'
	'package-lock.json'
	'tsconfig.json'
	'scripts/build-assets.mjs'
	'vite.ai-dictation.config.js'
	'vite.dicom.config.js'
	'scripts/build-wordpress-org-zip.sh'
	'assets/src/README.txt'
)
for rel in "${PREREQ_ROOT_PATHS[@]}"; do
	if [[ ! -e "${ROOT}/${rel}" ]]; then
		echo "ERROR: Missing ${rel} — WordPress.org reviewers expect TS/React sources + rebuild metadata in the zip." >&2
		exit 1
	fi
done

# Stage production files only.
rsync -a \
	--exclude='.git/' \
	--exclude='.github/' \
	--exclude='.cursor/' \
	--exclude='.vscode/' \
	--exclude='.idea/' \
	--exclude='/extras/' \
	--exclude='/assets/vendor/' \
	--exclude='/vendor/' \
	--exclude='node_modules/' \
	--exclude='release/' \
	--exclude='composer.json' \
	--exclude='composer.lock' \
	--exclude='phpcs.xml' \
	--exclude='phpcs.xml.dist' \
	--exclude='phpunit.xml' \
	--exclude='phpunit.xml.dist' \
	--exclude='.phpunit.result.cache' \
	--exclude='.editorconfig' \
	--exclude='.gitattributes' \
	--exclude='.gitignore' \
	--exclude='.cursorrules' \
	--exclude='/.wordpress-org/' \
	--exclude='.env' \
	--exclude='*.zip' \
	--exclude='.DS_Store' \
	--exclude='**/._*' \
	--exclude='**/Thumbs.db' \
	--exclude='/create-plugin-zip.sh' \
	--exclude='scripts/build-wordpress-org-zip.sh' \
	"${ROOT}/" "${DEST}/"

# Remove hidden junk that would violate WordPress.org expectations (narrow list).
find "${DEST}" -name '.DS_Store' -type f -delete 2>/dev/null || true

mkdir -p "${OUT_DIR}"
rm -f "${OUT_ZIP}"

( cd "${STAGE}" && zip -q -r -9 "${OUT_ZIP}" "${SLUG}" )

TOP="$(unzip -Z1 "${OUT_ZIP}" | head -n1 | cut -d/ -f1)"
if [[ "${TOP}" != "${SLUG}" ]]; then
	echo "ERROR: Zip must start with '${SLUG}/' as first path segment; got '${TOP}'." >&2
	exit 1
fi

# Verify readable JS/CSS sources and build metadata are present in the archive.
declare -a REQUIRED_PREFIXES=(
	"${SLUG}/readme.txt"
	"${SLUG}/package.json"
	"${SLUG}/package-lock.json"
	"${SLUG}/tsconfig.json"
	"${SLUG}/scripts/build-assets.mjs"
	"${SLUG}/vite.ai-dictation.config.js"
	"${SLUG}/vite.dicom.config.js"
	"${SLUG}/assets/src/"
)
# Explicit files so an empty assets/src/ directory cannot satisfy the check.
declare -a REQUIRED_READABLE_SOURCES=(
	"${SLUG}/assets/src/README.txt"
	"${SLUG}/assets/src/booking-wizard/main.tsx"
	"${SLUG}/assets/src/booking-wizard/booking-wizard.css"
	"${SLUG}/assets/src/booking-wizard/BookWizardApp.tsx"
	"${SLUG}/assets/src/booking-wizard/RegisterPanel.tsx"
	"${SLUG}/assets/src/booking-wizard/utils.ts"
	"${SLUG}/assets/src/admin-calendar/main.tsx"
	"${SLUG}/assets/src/admin-calendar/admin-calendar.css"
	"${SLUG}/assets/src/admin-calendar/AdminCalendarApp.tsx"
	"${SLUG}/assets/src/facility-settings/main.tsx"
	"${SLUG}/assets/src/facility-settings/facility-settings.css"
	"${SLUG}/assets/src/ai-dictation.js"
	"${SLUG}/assets/src/ai-dictation.css"
	"${SLUG}/assets/src/ai-dictation-entry.jsx"
	"${SLUG}/assets/src/AIDictation.jsx"
	"${SLUG}/assets/src/dicom-viewer-entry.jsx"
	"${SLUG}/assets/src/DICOMViewer.jsx"
	"${SLUG}/assets/src/dicom-viewer.css"
	"${SLUG}/assets/src/cornerstone3d-bootstrap.js"
)
# Built bundles shipped alongside sources (must stay pre-built in repo for the plugin to load).
declare -a REQUIRED_DIST_ARTIFACTS=(
	"${SLUG}/assets/dist/README.txt"
	"${SLUG}/assets/dist/booking-wizard.js"
	"${SLUG}/assets/dist/booking-wizard.css"
	"${SLUG}/assets/dist/admin-calendar.js"
	"${SLUG}/assets/dist/admin-calendar.css"
	"${SLUG}/assets/dist/facility-settings.js"
	"${SLUG}/assets/dist/ai-dictation.js"
	"${SLUG}/assets/dist/ai-dictation.css"
	"${SLUG}/assets/dist/dicom-viewer.js"
	"${SLUG}/assets/dist/dicom-viewer.css"
	"${SLUG}/assets/dist/kennelflow-vet-decode-worker.js"
)
LISTING="$(unzip -l "${OUT_ZIP}")"
for prefix in "${REQUIRED_PREFIXES[@]}"; do
	if ! printf '%s\n' "${LISTING}" | grep -qF "${prefix}"; then
		echo "ERROR: Zip missing required path (readable sources / rebuild): ${prefix}" >&2
		exit 1
	fi
done
for f in "${REQUIRED_READABLE_SOURCES[@]}"; do
	if ! printf '%s\n' "${LISTING}" | grep -qF "${f}"; then
		echo "ERROR: Zip missing required readable source file: ${f}" >&2
		exit 1
	fi
done
for f in "${REQUIRED_DIST_ARTIFACTS[@]}"; do
	if ! printf '%s\n' "${LISTING}" | grep -qF "${f}"; then
		echo "ERROR: Zip missing bundled asset (run npm ci && npm run build before zipping): ${f}" >&2
		exit 1
	fi
done
echo "Built: ${OUT_ZIP}"
echo "--- First entries ---"
unzip -l "${OUT_ZIP}" | head -n 20
