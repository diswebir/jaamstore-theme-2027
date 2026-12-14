#!/usr/bin/env python3
"""Package the complete Jaamstore project (frontend, backend, data, assets, configs) into a zip archive."""

from __future__ import annotations

import os
import sys
import tempfile
import zipfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
ARCHIVE_PREFIX = "jaamstore-project"

EXCLUDED_DIRS = {
    "node_modules",
    ".next",
    ".git",
    "__pycache__",
    ".review",
    "artifacts",
    "out",
    "build",
    ".turbo",
    ".vercel",
}

EXCLUDED_REL_DIRS = {
    "public/downloads",
}

EXCLUDED_FILES = {
    ".env",
    ".env.local",
    ".env.development.local",
    ".env.production.local",
    ".env.test.local",
    "tsconfig.tsbuildinfo",
    ".DS_Store",
}

EXCLUDED_SUFFIXES = (".log", ".zip", ".pyc")


def should_include_file(rel_posix: str, name: str) -> bool:
    if name in EXCLUDED_FILES:
        return False
    if name.endswith(EXCLUDED_SUFFIXES):
        return False
    if name.startswith(".env.") and name != ".env.example":
        return False
    return True


def collect_files(root: Path) -> list[tuple[Path, str]]:
    items: list[tuple[Path, str]] = []
    for dirpath, dirnames, filenames in os.walk(root):
        current = Path(dirpath)
        rel_dir = current.relative_to(root)
        rel_dir_posix = "" if rel_dir == Path(".") else rel_dir.as_posix()

        kept_dirs = []
        for d in sorted(dirnames):
            if d in EXCLUDED_DIRS:
                continue
            child_rel = f"{rel_dir_posix}/{d}" if rel_dir_posix else d
            if child_rel in EXCLUDED_REL_DIRS:
                continue
            kept_dirs.append(d)
        dirnames[:] = kept_dirs

        for filename in sorted(filenames):
            rel_file = f"{rel_dir_posix}/{filename}" if rel_dir_posix else filename
            if not should_include_file(rel_file, filename):
                continue
            full_path = current / filename
            if full_path.is_file() and not full_path.is_symlink():
                items.append((full_path, f"{ARCHIVE_PREFIX}/{rel_file}"))
    return items


def build_zip(output_path: Path) -> tuple[int, int]:
    output_path.parent.mkdir(parents=True, exist_ok=True)
    files = collect_files(ROOT)

    fd, tmp_name = tempfile.mkstemp(
        prefix=".jaamstore-zip-", suffix=".tmp", dir=str(output_path.parent)
    )
    os.close(fd)
    tmp_path = Path(tmp_name)

    try:
        with zipfile.ZipFile(
            tmp_path, mode="w", compression=zipfile.ZIP_DEFLATED, compresslevel=6
        ) as zf:
            for src, arcname in files:
                zf.write(src, arcname)

        with zipfile.ZipFile(tmp_path, mode="r") as zf:
            bad = zf.testzip()
            if bad is not None:
                raise RuntimeError(f"Corrupt entry in archive: {bad}")

        os.chmod(tmp_path, 0o644)
        os.replace(tmp_path, output_path)
    except Exception:
        if tmp_path.exists():
            tmp_path.unlink()
        raise

    return len(files), output_path.stat().st_size


def main() -> int:
    target = (
        Path(sys.argv[1])
        if len(sys.argv) > 1
        else ROOT / "public" / "downloads" / "jaamstore-project.zip"
    )
    if not target.is_absolute():
        target = (ROOT / target).resolve()
    count, size = build_zip(target)
    print(f"Created {target} ({count} files, {size} bytes)")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
