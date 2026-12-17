#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""Regenerate the full-line-hash fingerprints in plan-consistency.py.

Audit r3 QA: the check-8 allowlist fingerprint used to be a required
substring of the line, so a NEW line in the same file carrying both the
forbidden pattern and that substring was silently exempt. The
fingerprint is now sha256(line.strip()) of every currently-allowlisted
line; only those exact lines pass. Run this after an intentional edit
to an allowlisted line (and review the diff — each changed hash is a
changed exemption):

    python3 scripts/refresh-allowlist-hashes.py
"""
import hashlib
import importlib.util
import pathlib
import re

ROOT = pathlib.Path(__file__).resolve().parent.parent
CHECKER = ROOT / "plan/phase0-execution/plan-consistency.py"
BEGIN = "# BEGIN allowlist-line-hashes (scripts/refresh-allowlist-hashes.py)"
END = "# END allowlist-line-hashes"

# Dynamic negation allowlist inside main(): (file, pattern) -> substring.
NEGATION_FILES = {
    "plan/00-discovery-and-architecture/04-contracts-and-data-model.md": "باطل",
    "plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md": "باطل",
}


def line_hashes(rel, fingerprints):
    path = ROOT / rel
    if not path.exists():
        return ()
    fps = fingerprints if isinstance(fingerprints, tuple) else (fingerprints,)
    hashes = []
    for line in path.read_text(encoding="utf-8").splitlines():
        if any(fp in line for fp in fps):
            digest = hashlib.sha256(line.strip().encode("utf-8")).hexdigest()
            if digest not in hashes:
                hashes.append(digest)
    return tuple(hashes)


def main():
    spec = importlib.util.spec_from_file_location("pc", CHECKER)
    pc = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(pc)
    lines = [BEGIN,
             "# اثرانگشت = sha256 خط کامل (strip)؛ زیررشته به‌تنهایی معاف نمی‌کند.",
             "ALLOW8_LINE_HASHES = {"]
    for (rel, name), (_reason, fingerprint) in pc.ALLOW8.items():
        hashes = line_hashes(rel, fingerprint)
        rendered = ", ".join(f'"{h}"' for h in hashes)
        lines.append(f'    ({rel!r}, {name!r}): ({rendered}{"," if len(hashes) == 1 else ""}),')
    lines.append("}")
    lines.append("ALLOW_NEGATION_LINE_HASHES = {")
    for rel, fingerprint in NEGATION_FILES.items():
        hashes = line_hashes(rel, fingerprint)
        rendered = ", ".join(f'"{h}"' for h in hashes)
        lines.append(f'    {rel!r}: ({rendered}{"," if len(hashes) == 1 else ""}),')
    lines.append("}")
    lines.append(END)
    block = "\n".join(lines)
    text = CHECKER.read_text(encoding="utf-8")
    if BEGIN in text:
        text = re.sub(re.escape(BEGIN) + r".*?" + re.escape(END), block,
                      text, flags=re.S)
    else:
        anchor = "# نگاشت حاکم اسلاگ صفحه/حالت manifest بصری"
        text = text.replace(anchor, block + "\n" + anchor, 1)
    CHECKER.write_text(text, encoding="utf-8")
    print(f"allowlist line hashes refreshed in {CHECKER.relative_to(ROOT)}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
