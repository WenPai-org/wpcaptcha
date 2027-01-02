#!/usr/bin/env python3
"""Build or smoke-check a deterministic whitelist WPCaptcha candidate ZIP."""

from __future__ import annotations

import argparse
import hashlib
import io
import os
from pathlib import Path, PurePosixPath
import re
import subprocess
import sys
import time
import zipfile

PLUGIN_SLUG = "wpcaptcha"
MAIN_FILE = "wpcaptcha.php"
EXPECTED_UPDATE_URI = "https://updates.wenpai.net"

RUNTIME_ROOTS = (
    "assets/",
    "includes/",
    "languages/",
    "lib/wenpai-admin-ui/",
)
RUNTIME_FILES = {
    "wpcaptcha.php",
    "uninstall.php",
    "readme.txt",
    "LICENSE",
    "PLUGIN-INTEROP.md",
    "bisheng.json",
}
KIT_SKIP_PREFIXES = (
    "lib/wenpai-admin-ui/scripts/",
)
SKIP_FILES = {
    "lib/wenpai-admin-ui/phpcs.xml.dist",
}
FORBIDDEN_PREFIXES = (
    "tests/",
    "scripts/",
    ".git/",
    ".forgejo/",
    ".tushuo/",
    ".github/",
    "node_modules/",
    "vendor/",
    "docs/",
    "dist/",
    "prototypes/",
    "lib/plugin-update-checker/",
    "lib/updatepulse-updater/",
)
REQUIRED_RUNTIME_PATHS = (
    "wpcaptcha.php",
    "uninstall.php",
    "readme.txt",
    "LICENSE",
    "PLUGIN-INTEROP.md",
    "bisheng.json",
    "lib/wenpai-admin-ui/VERSION",
    "lib/wenpai-admin-ui/php/load.php",
    "includes/admin/class-wpcaptcha-admin.php",
    "assets/js/wpcaptcha-guard.js",
    "languages/wpcaptcha.pot",
)


def git(repo: Path, *args: str) -> bytes:
    return subprocess.check_output(("git", "-C", str(repo), *args))


def is_runtime_path(name: str) -> bool:
    if name in SKIP_FILES or name.startswith(KIT_SKIP_PREFIXES) or name.startswith(FORBIDDEN_PREFIXES):
        return False
    if name.endswith(".bak") or any(part.startswith(".") for part in name.split("/")):
        return False
    return name in RUNTIME_FILES or name.startswith(RUNTIME_ROOTS)


def collect_runtime_files(repo: Path) -> list[str]:
    raw = git(repo, "ls-files", "-z")
    selected: list[str] = []
    for entry in raw.decode("utf-8").split("\0"):
        if not entry:
            continue
        if is_runtime_path(entry) and (repo / entry).is_file():
            selected.append(entry)

    selected = sorted(set(selected), key=lambda p: p.encode("utf-8"))
    for req in REQUIRED_RUNTIME_PATHS:
        if req not in selected:
            raise SystemExit(f"candidate zip missing required runtime file: {req}")
    for root in RUNTIME_ROOTS:
        if not any(p.startswith(root) for p in selected):
            raise SystemExit(f"candidate zip missing runtime directory: {root}")
    for p in selected:
        if p.startswith(FORBIDDEN_PREFIXES) or p.startswith(KIT_SKIP_PREFIXES) or p in SKIP_FILES:
            raise SystemExit(f"refusing forbidden path in candidate zip: {p}")
    return selected


def validate_metadata(repo: Path, expected_version: str | None = None) -> str:
    plugin_text = (repo / MAIN_FILE).read_text(encoding="utf-8")
    readme_text = (repo / "readme.txt").read_text(encoding="utf-8")

    header_ver_m = re.search(r"^\s*\*\s*Version:\s*(\S+)\s*$", plugin_text, re.MULTILINE)
    const_ver_m = re.search(
        r"define\(\s*['\"]WPCAPTCHA_VERSION['\"]\s*,\s*['\"]([^'\"]+)['\"]\s*\)\s*;",
        plugin_text,
    )
    update_uri_m = re.search(r"^\s*\*\s*Update URI:\s*(\S+)\s*$", plugin_text, re.MULTILINE)
    stable_tag_m = re.search(r"^Stable tag:\s*(\S+)\s*$", readme_text, re.MULTILINE)

    if not header_ver_m:
        raise SystemExit(f"missing Version header in {MAIN_FILE}")
    version = header_ver_m.group(1)
    if not re.fullmatch(r"\d+\.\d+\.\d+([.-][0-9A-Za-z.-]+)?", version):
        raise SystemExit(f"invalid semantic version in {MAIN_FILE}: {version}")
    if expected_version and version != expected_version:
        raise SystemExit(f"plugin header Version mismatch: expected {expected_version}, got {version}")

    const_ver = const_ver_m.group(1) if const_ver_m else "<missing>"
    if const_ver != version:
        raise SystemExit(f"WPCAPTCHA_VERSION mismatch: expected {version}, got {const_ver}")

    stable_tag = stable_tag_m.group(1) if stable_tag_m else "<missing>"
    if stable_tag != version:
        raise SystemExit(f"readme.txt Stable tag mismatch: expected {version}, got {stable_tag}")

    update_uri = update_uri_m.group(1) if update_uri_m else "<missing>"
    if update_uri != EXPECTED_UPDATE_URI:
        raise SystemExit(f"Update URI must be {EXPECTED_UPDATE_URI}, got {update_uri}")

    for field in ("Requires at least", "Requires PHP"):
        p_m = re.search(rf"^\s*\*\s*{re.escape(field)}:\s*(\S+)\s*$", plugin_text, re.MULTILINE)
        r_m = re.search(rf"^{re.escape(field)}:\s*(\S+)\s*$", readme_text, re.MULTILINE)
        p_val = p_m.group(1) if p_m else "<missing>"
        r_val = r_m.group(1) if r_m else "<missing>"
        if p_val != r_val:
            raise SystemExit(f"{field} mismatch: {MAIN_FILE}={p_val}, readme.txt={r_val}")

    return version


def zip_datetime(epoch: int) -> tuple[int, int, int, int, int, int]:
    epoch = max(epoch, 315532800)
    utc = time.gmtime(epoch)
    return (utc.tm_year, utc.tm_mon, utc.tm_mday, utc.tm_hour, utc.tm_min, utc.tm_sec - utc.tm_sec % 2)


def write_deterministic_zip(
    target: Path | io.BytesIO,
    repo: Path,
    files: list[str],
    timestamp: tuple[int, int, int, int, int, int],
) -> list[str]:
    manifest_rows: list[str] = []
    with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as zf:
        for rel in files:
            src = repo / rel
            data = src.read_bytes()
            arcname = f"{PLUGIN_SLUG}/{rel}"
            info = zipfile.ZipInfo(arcname, timestamp)
            info.create_system = 3
            mode = 0o755 if os.access(src, os.X_OK) else 0o644
            info.external_attr = (mode & 0xFFFF) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            zf.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
            manifest_rows.append(f"{hashlib.sha256(data).hexdigest()}  {len(data)}  {arcname}")
    return manifest_rows


def verify_zip_archive(source: Path | io.BytesIO) -> list[str]:
    with zipfile.ZipFile(source, "r") as zf:
        bad_crc = zf.testzip()
        if bad_crc is not None:
            raise SystemExit(f"corrupted zip entry failed CRC check: {bad_crc}")
        entries = zf.namelist()

    prefix = f"{PLUGIN_SLUG}/"
    for entry in entries:
        if not entry.startswith(prefix):
            raise SystemExit(f"unexpected zip entry outside {prefix}: {entry}")
        rel = entry[len(prefix) :]
        if not rel:
            continue
        if rel in SKIP_FILES or rel.startswith(FORBIDDEN_PREFIXES) or rel.startswith(KIT_SKIP_PREFIXES):
            raise SystemExit(f"forbidden path leaked into zip: {entry}")
        if any(part.startswith(".") for part in rel.split("/")):
            raise SystemExit(f"hidden dotfile leaked into zip: {entry}")

    entry_set = set(entries)
    for req in REQUIRED_RUNTIME_PATHS:
        expected_arc = f"{PLUGIN_SLUG}/{req}"
        if expected_arc not in entry_set:
            raise SystemExit(f"verified zip missing required entry: {expected_arc}")
    return entries


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--version", help="Assert exact plugin version (defaults to main plugin header).")
    ap.add_argument("-o", "--output", type=Path, help="Explicit output ZIP file path.")
    ap.add_argument("--output-dir", type=Path, default=Path("dist"), help="Output directory (default: dist).")
    ap.add_argument("--archive-name", help="Custom archive filename inside --output-dir.")
    ap.add_argument("--check", action="store_true", help="Run offline metadata and in-memory ZIP smoke validation.")
    args = ap.parse_args(argv)

    repo = Path(__file__).resolve().parents[1]
    version = validate_metadata(repo, args.version)
    files = collect_runtime_files(repo)

    head_epoch = int(git(repo, "show", "-s", "--format=%ct", "HEAD").decode("ascii").strip())
    source_date_epoch = int(os.environ.get("SOURCE_DATE_EPOCH", str(head_epoch)))
    timestamp = zip_datetime(source_date_epoch)

    if args.check:
        buf = io.BytesIO()
        write_deterministic_zip(buf, repo, files, timestamp)
        raw_zip = buf.getvalue()
        buf.seek(0)
        verify_zip_archive(buf)
        digest = hashlib.sha256(raw_zip).hexdigest()
        print(
            f"OK (--check): plugin={PLUGIN_SLUG} version={version} "
            f"files={len(files)} zip_bytes={len(raw_zip)} sha256={digest}"
        )
        return 0

    if args.output:
        archive_path = args.output
    else:
        archive_name = args.archive_name or f"{PLUGIN_SLUG}-{version}-candidate.zip"
        archive_path = args.output_dir / archive_name

    archive_path.parent.mkdir(parents=True, exist_ok=True)
    manifest_rows = write_deterministic_zip(archive_path, repo, files, timestamp)
    verify_zip_archive(archive_path)

    archive_sha = hashlib.sha256(archive_path.read_bytes()).hexdigest()
    checksum_path = archive_path.parent / f"{archive_path.name}.sha256"
    manifest_path = archive_path.parent / f"{PurePosixPath(archive_path.name).stem}.manifest.txt"

    git_head = git(repo, "rev-parse", "HEAD").decode("ascii").strip()
    manifest_header = [
        f"# WPCaptcha {version} package manifest",
        f"# git_head {git_head}",
        f"# source_date_epoch {source_date_epoch}",
        "# sha256  size  path",
    ]
    manifest_path.write_text("\n".join(manifest_header + manifest_rows) + "\n", encoding="utf-8")
    checksum_path.write_text(f"{archive_sha}  {archive_path.name}\n", encoding="ascii")

    print(f"archive={archive_path}")
    print(f"sha256={archive_sha}")
    print(f"manifest={manifest_path}")
    print(f"version={version} files={len(files)}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
