#!/usr/bin/env python3
"""Vazirmatn Variable font derivation + gate check (plan 01/02 §3/§3.1,
JS-P1-T15/T41, ADR-029).

The shipped file is ONE variable woff2 derived from the owner-delivered
upstream release (Vazirmatn v33.003, OFL-1.1) in two locked steps:
  1. subset to exactly the unicode-range declared in assets/css/fonts.css
     (glyphs outside it are never used by the browser because of that
     unicode-range, so rendering is unchanged), keeping all layout
     features (init/medi/fina/liga/...) and name records;
  2. clamp the wght axis to 400-900 (plan §3: unused 100-300 weights are
     not kept in the file).
Order matters: subset first, then clamp (clamp-then-subset trips a
fontTools gvar KeyError on this font, measured 2026-12-17).

Fix round 5 (audit r5 QA/SEO): the unicode-range has ONE source —
assets/css/fonts.css — parsed here for both derive and check (the old
hardcoded copy in this script could drift from the CSS silently);
derive verifies the upstream file's sha256 against the README record
BEFORE deriving, derives to a temp file, gate-checks the temp file,
and only then atomically replaces the shipped font (a bad derive can
never overwrite the shipped file before the check); tool versions are
pinned (fontTools 4.46.0 + brotli 1.1.0, scripts/font-requirements.txt
with wheel hashes) and asserted on every run; check:font runs in the
required CI job.

Usage:
  python3 scripts/build-font.py --source <upstream-vazirmatn-variable.woff2>
      Verify upstream sha256, derive to temp, check, atomically
      replace wp-content/themes/jaamstore/assets/fonts/vazirmatn/
      vazirmatn-variable.woff2, then run the full gate check.
  python3 scripts/build-font.py --check
      Gate check only: file present, woff2, size <= README §7 font cap
      (128KB = 131072 bytes), fvar wght exactly 400-900, cmap contains
      the mandatory glyph set of plan 01/02 §3 and no codepoint outside
      the fonts.css unicode-range, sha256 matches the record in
      assets/fonts/vazirmatn/README, pinned tool versions.

No static weights, no second file, no CDN (plan §3).
"""
import argparse
import hashlib
import os
import re
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
FONT_REL = "wp-content/themes/jaamstore/assets/fonts/vazirmatn/vazirmatn-variable.woff2"
README_REL = "wp-content/themes/jaamstore/assets/fonts/vazirmatn/README"
FONTS_CSS_REL = "wp-content/themes/jaamstore/assets/css/fonts.css"
# README §7 font row cap (locked by ADR-029): 128KB, 1024 reading.
FONT_CAP_BYTES = 128 * 1024
# Pinned derivation/check tools (scripts/font-requirements.txt).
PINNED_FONTTOOLS = "4.46.0"
PINNED_BROTLI = "1.1.0"
# Mandatory glyph set, plan 01/02 §3 (G1 glyph-coverage assert).
MANDATORY = (
    [0x200C, 0x066A, 0x066B, 0x066C]
    + list(range(0x06F0, 0x06FA))
    + [0x00D7, 0x00F7, 0x2212, 0x2013, 0x2014, 0x2026, 0x00AB, 0x00BB]
)


def unicode_ranges(css_text: str) -> list[tuple[int, int]]:
    """Parse the single unicode-range declaration of fonts.css.

    This is the one source of truth for the subset range: derive
    subsets to it and check rejects cmap codepoints outside it, so
    CSS and shipped font can never drift apart silently.
    """
    decls = re.findall(r"unicode-range:\s*([^;]+);", css_text)
    if len(decls) != 1:
        raise ValueError(
            f"fonts.css must declare exactly one unicode-range, found {len(decls)}")
    ranges = []
    for part in decls[0].split(","):
        part = part.strip()
        m = re.fullmatch(r"U\+([0-9A-Fa-f]{1,6})(?:-([0-9A-Fa-f]{1,6}))?", part)
        if not m:
            raise ValueError(f"unparsable unicode-range part: {part!r}")
        lo = int(m.group(1), 16)
        hi = int(m.group(2), 16) if m.group(2) else lo
        if hi < lo:
            raise ValueError(f"unicode-range part ends before it starts: {part!r}")
        ranges.append((lo, hi))
    return ranges


def css_unicode_ranges() -> list[tuple[int, int]]:
    return unicode_ranges((ROOT / FONTS_CSS_REL).read_text(encoding="utf-8"))


def recorded_sha(readme_text: str, label: str) -> list[str]:
    return re.findall(rf"{label} sha256:\s*([0-9a-f]{{64}})", readme_text)


def tool_version_failures() -> list[str]:
    failures = []
    try:
        import fontTools
        if fontTools.version != PINNED_FONTTOOLS:
            failures.append(
                f"fontTools {fontTools.version} != pinned {PINNED_FONTTOOLS} "
                "(scripts/font-requirements.txt)")
    except ImportError:
        failures.append("fontTools not installed (scripts/font-requirements.txt)")
    try:
        import brotli
        version = getattr(brotli, "__version__", None)
        if version != PINNED_BROTLI:
            failures.append(
                f"brotli {version} != pinned {PINNED_BROTLI} "
                "(scripts/font-requirements.txt)")
    except ImportError:
        failures.append("brotli not installed (scripts/font-requirements.txt)")
    return failures


def derive(source: Path, dest: Path) -> None:
    from fontTools import subset
    from fontTools.ttLib import TTFont
    from fontTools.varLib.instancer import instantiateVariableFont

    font = TTFont(str(source))
    unicodes = [c for lo, hi in css_unicode_ranges() for c in range(lo, hi + 1)]
    options = subset.Options(
        flavor="woff2", layout_features=["*"], name_IDs=["*"],
        notdef_outline=True, recommended_glyphs=True,
    )
    subsetter = subset.Subsetter(options=options)
    subsetter.populate(unicodes=unicodes)
    subsetter.subset(font)
    instantiateVariableFont(font, {"wght": (400, 900)}, inplace=True)
    font.flavor = "woff2"
    font.recalcTimestamp = False  # deterministic bytes across rebuilds
    dest.parent.mkdir(parents=True, exist_ok=True)
    font.save(str(dest))


def check(path: Path, *, against_record: bool = True) -> list[str]:
    """Gate check. against_record=False is the pre-replace check of a
    freshly derived temp file: structural gates only, because the
    README shipped-sha record describes the file being replaced."""
    from fontTools.ttLib import TTFont

    failures = tool_version_failures()
    if not path.is_file():
        return failures + [f"font file missing: {path}"]
    data = path.read_bytes()
    if data[:4] != b"wOF2":
        failures.append("font file is not woff2 (missing wOF2 signature)")
    if len(data) > FONT_CAP_BYTES:
        failures.append(
            f"font file {len(data)} bytes exceeds README §7 cap {FONT_CAP_BYTES}")
    try:
        font = TTFont(str(path))
    except Exception as exc:  # corrupt bytes: named failure, not traceback
        return failures + [f"font file does not parse: {exc}"]
    axes = [(a.axisTag, a.minValue, a.defaultValue, a.maxValue)
            for a in font["fvar"].axes] if "fvar" in font else []
    if axes != [("wght", 400.0, 400.0, 900.0)]:
        failures.append(f"fvar axes {axes} != [('wght', 400, 400, 900)]")
    cmap = font.getBestCmap()
    missing = [hex(c) for c in MANDATORY if c not in cmap]
    if missing:
        failures.append(f"mandatory glyphs missing from cmap: {missing}")
    ranges = css_unicode_ranges()
    outside = [hex(c) for c in cmap
               if not any(lo <= c <= hi for lo, hi in ranges)]
    if outside:
        failures.append(
            f"cmap codepoints outside fonts.css unicode-range: {outside[:10]}")
    actual = hashlib.sha256(data).hexdigest()
    if against_record:
        readme = (ROOT / README_REL).read_text(encoding="utf-8")
        recorded = recorded_sha(readme, "shipped")
        if recorded != [actual]:
            failures.append(
                f"shipped sha256 {actual} != README record {recorded}")
    print(f"font check: {len(data)} bytes (cap {FONT_CAP_BYTES}), "
          f"cmap {len(cmap)} codepoints, glyphs {font['maxp'].numGlyphs}, "
          f"axes {axes}, sha256 {actual}")
    return failures


def derive_verified(source: Path, dest: Path) -> list[str]:
    """Verify upstream, derive to temp, check temp, atomic replace.

    The shipped font is never overwritten before the derived bytes
    pass the structural gate; any failure leaves it untouched.
    """
    failures = tool_version_failures()
    if failures:
        return failures
    if not source.is_file():
        return [f"upstream font missing: {source}"]
    readme = (ROOT / README_REL).read_text(encoding="utf-8")
    recorded_upstream = recorded_sha(readme, "upstream")
    actual_upstream = hashlib.sha256(source.read_bytes()).hexdigest()
    if recorded_upstream != [actual_upstream]:
        return [f"upstream sha256 {actual_upstream} != README record "
                f"{recorded_upstream}; refusing to derive from an "
                "unrecorded upstream"]
    dest.parent.mkdir(parents=True, exist_ok=True)
    fd, tmp_name = tempfile.mkstemp(
        dir=dest.parent, prefix=".vazirmatn-derive-", suffix=".woff2")
    os.close(fd)
    tmp = Path(tmp_name)
    try:
        derive(source, tmp)
        failures = check(tmp, against_record=False)
        if failures:
            return failures + ["derived font failed the gate; "
                               "shipped font left untouched"]
        os.replace(tmp, dest)  # atomic, same filesystem
    finally:
        if tmp.exists():
            tmp.unlink()
    print(f"derived {dest} from {source} "
          f"(upstream sha256 {actual_upstream} verified)")
    return check(dest)


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--source", help="upstream variable woff2 to derive from")
    parser.add_argument("--check", action="store_true", help="gate check only")
    args = parser.parse_args()
    dest = ROOT / FONT_REL
    if args.source:
        failures = derive_verified(Path(args.source), dest)
    elif args.check:
        failures = check(dest)
    else:
        parser.error("pass --source <upstream.woff2> or --check")
    for failure in failures:
        print(f"FAIL: {failure}", file=sys.stderr)
    return 1 if failures else 0


if __name__ == "__main__":
    raise SystemExit(main())
