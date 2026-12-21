#!/usr/bin/env python3
"""Public docs gate for WPCaptcha: forbid internal drafts/runbooks in public repo trees."""

from __future__ import annotations

import argparse
import json
import re
import runpy
import subprocess
import sys
from pathlib import Path

REPO_ROOT = Path(__file__).resolve().parents[1]
CANDIDATES = [
    Path.home() / "Projects/linuxjoy/scripts/wenpai/wenpai-public-docs-gate.py",
    Path("/Users/feibisi-studio/Projects/linuxjoy/scripts/wenpai/wenpai-public-docs-gate.py"),
]

FORBIDDEN_BASENAMES = {"APPROVAL.md", "HANDOFF.md", "MEMORY.md", "CLAUDE.md"}
FORBIDDEN_NAME_RE = re.compile(
    r"(?i)(^|/)(sop[-_]|packaging\.md|after-gate|changelog-draft|"
    r"feicode-.*approval|release-closeout|full-audit|session-brief|write.gate)"
)
SKIP_DIRS = {".git", "node_modules", "vendor", "lib", "dist", ".forgejo", ".github"}


def list_repo_files(cwd: Path) -> list[str]:
    try:
        out = subprocess.check_output(
            ["git", "-C", str(cwd), "ls-files", "-z"],
            stderr=subprocess.DEVNULL,
        )
        tracked = [n.decode("utf-8") for n in out.split(b"\0") if n]
    except Exception:
        tracked = []

    seen = set(tracked)
    docs_dir = cwd / "docs"
    if docs_dir.is_dir():
        for p in docs_dir.rglob("*"):
            if p.is_file():
                rel = p.relative_to(cwd).as_posix()
                if rel not in seen:
                    tracked.append(rel)
                    seen.add(rel)

    if not tracked:
        for p in cwd.rglob("*"):
            if not p.is_file():
                continue
            rel_parts = p.relative_to(cwd).parts
            if any(part in SKIP_DIRS for part in rel_parts[:-1]):
                continue
            tracked.append(p.relative_to(cwd).as_posix())
    return sorted(tracked)


def fallback_scan(cwd: Path) -> list[dict[str, str]]:
    hits: list[dict[str, str]] = []
    for rel in list_repo_files(cwd):
        parts = Path(rel).parts
        if parts and parts[0] in SKIP_DIRS:
            continue
        name = Path(rel).name
        if name in FORBIDDEN_BASENAMES:
            hits.append({"path": rel, "reason": f"forbidden basename {name}"})
        elif rel.startswith("docs/") and rel != "docs/README.md":
            hits.append({"path": rel, "reason": "docs/ may only contain README.md on public product repos"})
        elif FORBIDDEN_NAME_RE.search(rel) and name.lower() not in {"readme.md", "readme.txt", "license", "license.md"}:
            hits.append({"path": rel, "reason": "path looks like an internal runbook"})
    return hits


def main(argv: list[str] | None = None) -> int:
    ap = argparse.ArgumentParser(description=__doc__)
    ap.add_argument("--cwd", default=str(REPO_ROOT), help="Product repository root.")
    ap.add_argument("--json", action="store_true", help="Emit JSON result.")
    args = ap.parse_args(argv)
    cwd = Path(args.cwd).resolve()

    for gate in CANDIDATES:
        if gate.is_file():
            forwarded = [str(gate), "--cwd", str(cwd)]
            if args.json:
                forwarded.append("--json")
            sys.argv = forwarded
            runpy.run_path(str(gate), run_name="__main__")
            return 0

    hits = fallback_scan(cwd)
    payload = {
        "ok": not hits,
        "command": "public-docs-gate",
        "schema_version": 1,
        "cwd": str(cwd),
        "violations": hits,
        "rule": "docs/ only README.md; no APPROVAL/HANDOFF/SOP/release ledgers in public product trees",
    }
    if args.json:
        print(json.dumps(payload, ensure_ascii=False))
    elif hits:
        print(f"FAIL public-docs-gate ({len(hits)}):", file=sys.stderr)
        for item in hits:
            print(f"  {item['path']}: {item['reason']}", file=sys.stderr)
    else:
        print("OK public-docs-gate")
    return 0 if not hits else 1


if __name__ == "__main__":
    raise SystemExit(main())
