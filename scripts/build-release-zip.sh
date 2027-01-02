#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PLUGIN_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
OUT_DIR="${PLUGIN_ROOT}/dist"

usage() {
	cat <<'EOF'
Usage: scripts/build-release-zip.sh [--out-dir <dir>]

Builds a deterministic WordPress release archive (wpcaptcha-<version>.zip)
and its SHA-256 checksum (wpcaptcha-<version>.zip.sha256).
EOF
}

while [[ $# -gt 0 ]]; do
	case "$1" in
		--out-dir)
			if [[ $# -lt 2 || -z "${2:-}" ]]; then
				echo "Error: --out-dir requires a directory argument." >&2
				exit 1
			fi
			OUT_DIR="$2"
			shift 2
			;;
		--out-dir=*)
			OUT_DIR="${1#*=}"
			if [[ -z "${OUT_DIR}" ]]; then
				echo "Error: --out-dir requires a non-empty directory." >&2
				exit 1
			fi
			shift
			;;
		-h|--help)
			usage
			exit 0
			;;
		*)
			echo "Error: Unknown argument: $1" >&2
			usage >&2
			exit 1
			;;
	esac
done

MAIN_FILE="${PLUGIN_ROOT}/wpcaptcha.php"
if [[ ! -f "${MAIN_FILE}" ]]; then
	echo "Error: Main plugin file not found: ${MAIN_FILE}" >&2
	exit 1
fi

VERSION="$(awk -F':' '/^[[:space:]]*\*[[:space:]]*Version:/ { gsub(/^[[:space:]]+|[[:space:]]+$/, "", $2); print $2; exit }' "${MAIN_FILE}")"
if [[ -z "${VERSION}" ]]; then
	echo "Error: Could not parse Version header from ${MAIN_FILE}" >&2
	exit 1
fi

mkdir -p "${OUT_DIR}"
OUT_DIR_ABS="$(cd "${OUT_DIR}" && pwd)"

STAGE_BASE="$(mktemp -d "${TMPDIR:-/tmp}/wpcaptcha-release.XXXXXX")"
trap 'rm -rf "${STAGE_BASE}"' EXIT

STAGE_DIR="${STAGE_BASE}/wpcaptcha"
mkdir -p "${STAGE_DIR}"

INCLUDE_FILES=(
	"wpcaptcha.php"
	"uninstall.php"
	"readme.txt"
	"LICENSE"
	"PLUGIN-INTEROP.md"
	"bisheng.json"
)

INCLUDE_DIRS=(
	"includes"
	"assets"
	"languages"
	"lib/wenpai-admin-ui"
)

for rel_file in "${INCLUDE_FILES[@]}"; do
	src="${PLUGIN_ROOT}/${rel_file}"
	if [[ ! -f "${src}" ]]; then
		echo "Error: Required release file missing: ${rel_file}" >&2
		exit 1
	fi
	cp "${src}" "${STAGE_DIR}/${rel_file}"
done

for rel_dir in "${INCLUDE_DIRS[@]}"; do
	src="${PLUGIN_ROOT}/${rel_dir}"
	if [[ ! -d "${src}" ]]; then
		echo "Error: Required release directory missing: ${rel_dir}" >&2
		exit 1
	fi
	mkdir -p "${STAGE_DIR}/$(dirname "${rel_dir}")"
	cp -R "${src}" "${STAGE_DIR}/${rel_dir}"
done

# Scrub excluded artifacts and any stray development files inside staged directories.
find "${STAGE_DIR}" -name ".DS_Store" -delete
find "${STAGE_DIR}" -name "*.bak" -delete
find "${STAGE_DIR}" -name "phpcs.xml.dist" -delete
rm -rf "${STAGE_DIR}/.git" "${STAGE_DIR}/.tushuo" "${STAGE_DIR}/tests" "${STAGE_DIR}/scripts" "${STAGE_DIR}/dist" "${STAGE_DIR}/lib/wenpai-admin-ui/scripts"

# Normalize timestamps for deterministic zip output.
find "${STAGE_DIR}" -exec touch -t 202601010000 {} +

ZIP_NAME="wpcaptcha-${VERSION}.zip"
ZIP_PATH="${OUT_DIR_ABS}/${ZIP_NAME}"
SHA_PATH="${ZIP_PATH}.sha256"

rm -f "${ZIP_PATH}" "${SHA_PATH}"

(
	cd "${STAGE_BASE}"
	LC_ALL=C find "wpcaptcha" -mindepth 1 \( -type f -o -type l \) | LC_ALL=C sort | zip -q -X -@ "${ZIP_PATH}"
)

if command -v shasum >/dev/null 2>&1; then
	(
		cd "${OUT_DIR_ABS}"
		shasum -a 256 "${ZIP_NAME}" > "${SHA_PATH}"
	)
elif command -v sha256sum >/dev/null 2>&1; then
	(
		cd "${OUT_DIR_ABS}"
		sha256sum "${ZIP_NAME}" > "${SHA_PATH}"
	)
else
	echo "Error: Neither shasum nor sha256sum is available." >&2
	exit 1
fi

echo "Built: ${ZIP_PATH}"
echo "SHA256: ${SHA_PATH}"
