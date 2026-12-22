#!/usr/bin/env bash
set -euo pipefail

# Release Plugin Check for WenPai WPCaptcha (self-hosted Update URI).
# Workflow: build/locate candidate ZIP -> unpack into clean temp dir -> audit tree
# -> stage unpacked tree into WordPress plugins/ -> run `wp plugin check`.
#
# Ignore ONLY (not submitted to WordPress.org):
#   plugin_updater_detected  : WenPai Update URI (https://updates.wenpai.net)
#   trademarked_term         : "wp" prefix in WPCaptcha / wpcaptcha brand
#
# Usage:
#   bash scripts/plugin-check.sh [--path=<WP_ROOT>] [--zip=dist/wpcaptcha-1.0.2-candidate.zip]
#   bash scripts/plugin-check.sh --unpack-only [--zip=dist/wpcaptcha-1.0.2-candidate.zip]

PLUGIN_SLUG="wpcaptcha"
IGNORE_CODES="plugin_updater_detected,trademarked_term"
WP_PATH=""
ZIP_PATH=""
UNPACK_ONLY=0
EXTRA=()

while [[ $# -gt 0 ]]; do
  case "$1" in
    wpcaptcha) PLUGIN_SLUG="$1"; shift ;;
    --path=*) WP_PATH="${1#--path=}"; shift ;;
    --path) WP_PATH="${2:-}"; shift 2 ;;
    --zip=*) ZIP_PATH="${1#--zip=}"; shift ;;
    --zip) ZIP_PATH="${2:-}"; shift 2 ;;
    --unpack-only) UNPACK_ONLY=1; shift ;;
    *) EXTRA+=("$1"); shift ;;
  esac
done

REPO_ROOT="$(cd "$(dirname "$0")/.." && pwd)"
STAGE=""
LIVE=""
BACKUP=""
STAGED=0

cleanup() {
  if [[ -n "$STAGE" && -d "$STAGE" ]]; then
    rm -rf "$STAGE"
  fi
  if [[ "$STAGED" -eq 1 ]]; then
    rm -rf "$LIVE"
    if [[ -n "$BACKUP" && -e "$BACKUP" ]]; then
      mv "$BACKUP" "$LIVE"
    fi
  fi
}
trap cleanup EXIT

audit_unpacked_tree() {
  local dir="$1"
  [[ -f "$dir/wpcaptcha.php" ]] || { echo "unpacked zip missing wpcaptcha.php" >&2; exit 2; }
  [[ -f "$dir/readme.txt" ]] || { echo "unpacked zip missing readme.txt" >&2; exit 2; }
  [[ -f "$dir/uninstall.php" ]] || { echo "unpacked zip missing uninstall.php" >&2; exit 2; }
  [[ -f "$dir/lib/wenpai-admin-ui/php/load.php" ]] || { echo "unpacked zip missing lib/wenpai-admin-ui/php/load.php" >&2; exit 2; }

  local forbidden
  for forbidden in tests scripts docs .git .forgejo .github node_modules vendor dist prototypes lib/wenpai-admin-ui/scripts lib/wenpai-admin-ui/phpcs.xml.dist; do
    if [[ -e "$dir/$forbidden" ]]; then
      echo "forbidden non-runtime entry found in unpacked candidate zip: $forbidden" >&2
      exit 2
    fi
  done

  if find "$dir" -name '.*' -print -quit | grep -q .; then
    echo "hidden dotfile found in unpacked candidate zip" >&2
    exit 2
  fi
}

prepare_candidate_zip() {
  if [[ -z "$ZIP_PATH" ]]; then
    local ver
    ver="$(php -r 'preg_match("/^\s*\*\s*Version:\s*(\S+)/m", file_get_contents($argv[1]), $m); echo $m[1] ?? "";' "$REPO_ROOT/wpcaptcha.php")"
    if [[ -z "$ver" ]]; then
      echo "failed to read Version from wpcaptcha.php" >&2
      exit 2
    fi
    ZIP_PATH="$REPO_ROOT/dist/${PLUGIN_SLUG}-${ver}-candidate.zip"
    if [[ ! -f "$ZIP_PATH" ]]; then
      python3 "$REPO_ROOT/scripts/build-candidate.py" --version "$ver" >/dev/null
    fi
  fi
  [[ -f "$ZIP_PATH" ]] || { echo "candidate zip missing: $ZIP_PATH" >&2; exit 2; }
}

if [[ "$UNPACK_ONLY" -eq 1 ]]; then
  prepare_candidate_zip
  STAGE="$(mktemp -d "${TMPDIR:-/tmp}/wpcaptcha-pcp.XXXXXX")"
  unzip -q -o "$ZIP_PATH" -d "$STAGE"
  [[ -d "$STAGE/$PLUGIN_SLUG" ]] || { echo "zip missing $PLUGIN_SLUG/ root directory" >&2; exit 2; }
  audit_unpacked_tree "$STAGE/$PLUGIN_SLUG"
  FILE_COUNT="$(find "$STAGE/$PLUGIN_SLUG" -type f | wc -l | tr -d ' ')"
  echo "OK (--unpack-only): $ZIP_PATH unpacked cleanly ($FILE_COUNT runtime files, ignore-codes=$IGNORE_CODES)"
  exit 0
fi

if command -v wp >/dev/null 2>&1; then
  WP=(wp)
elif [[ -f /var/www/html/wp-cli.phar ]]; then
  WP=(php /var/www/html/wp-cli.phar)
else
  echo "wp-cli is required" >&2
  exit 127
fi

ROOT_ARGS=()
if [[ "$(id -u)" -eq 0 ]]; then
  ROOT_ARGS+=(--allow-root)
fi

WP_PATH="${WP_PATH:-${WENPAI_PLUGIN_CHECK_WP:-${WPCAPTCHA_WP_PATH:-}}}"
if [[ -z "$WP_PATH" ]]; then
  for cand in "$HOME/Studio/wpcaptcha-dev" "$HOME/Studio/wpsss-dev" "$HOME/Studio/wpslug-dev"; do
    if [[ -d "$cand/wp-content/plugins/plugin-check" ]]; then
      WP_PATH="$cand"
      break
    fi
  done
fi
if [[ -z "$WP_PATH" ]]; then
  echo "WP path required (--path or WENPAI_PLUGIN_CHECK_WP)" >&2
  exit 2
fi

PLUGINS_DIR="$WP_PATH/wp-content/plugins"
LIVE="$PLUGINS_DIR/$PLUGIN_SLUG"

if [[ "${WPCAPTCHA_SKIP_ZIP:-}" != "1" ]]; then
  prepare_candidate_zip
  STAGE="$(mktemp -d "${TMPDIR:-/tmp}/wpcaptcha-pcp.XXXXXX")"
  unzip -q -o "$ZIP_PATH" -d "$STAGE"
  [[ -d "$STAGE/$PLUGIN_SLUG" ]] || { echo "zip missing $PLUGIN_SLUG/ root directory" >&2; exit 2; }
  audit_unpacked_tree "$STAGE/$PLUGIN_SLUG"
  if [[ -e "$LIVE" || -L "$LIVE" ]]; then
    BACKUP="$PLUGINS_DIR/.wpcaptcha-pcp-backup-$$"
    mv "$LIVE" "$BACKUP"
  fi
  mv "$STAGE/$PLUGIN_SLUG" "$LIVE"
  rm -rf "$STAGE"
  STAGE=""
  STAGED=1
fi

"${WP[@]}" plugin activate plugin-check --path="$WP_PATH" "${ROOT_ARGS[@]}" >/dev/null 2>&1 || true
"${WP[@]}" plugin activate "$PLUGIN_SLUG" --path="$WP_PATH" "${ROOT_ARGS[@]}" >/dev/null 2>&1 || true

"${WP[@]}" plugin check "$PLUGIN_SLUG" \
  --path="$WP_PATH" \
  --mode=update \
  --ignore-codes="$IGNORE_CODES" \
  --format=strict-table \
  "${ROOT_ARGS[@]}" \
  "${EXTRA[@]}"
