#!/usr/bin/env python3
"""JS-P0-T06 reproduction script for plan/00/css-inventory.md.

Parses the 7 reference CSS files (telegram.css excluded as demo) and prints
every count the inventory claims, plus which declaration values occur ONLY
in the demo section of navigation.css (lines 1-196, healthy footer rules
excluded) so tokenisation never picks up demo colours/layers/sizes.

Method (same as inventory header): comments and strings are stripped with
line numbers preserved; class names are read only from selector preludes
(text before '{'); declarations are read from rule bodies.

Usage: python3 plan/phase0-execution/css-inventory-extract.py [--json]
Exit code is non-zero if any reproduced count differs from the inventory.
"""
import json
import re
import sys
from collections import Counter, defaultdict
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
FILES = [
    "refrence/src/app/globals.css",
    "refrence/src/app/styles/navigation.css",
    "refrence/src/app/styles/storefront.css",
    "refrence/src/app/styles/shop.css",
    "refrence/src/app/styles/compare.css",
    "refrence/src/app/styles/content.css",
    "refrence/src/app/styles/orders.css",
]
DEMO_FILE = "refrence/src/app/styles/navigation.css"
DEMO_END_LINE = 196  # demo section ends before '/* Desktop header */' (197)
# Healthy rules inside the demo range that must be kept (demo-removal.md).
HEALTHY_SELECTORS = {".footer-head-actions", ".footer-head",
                     ".footer-head-actions .back-top"}
DEMO_CLASSES = {".download-bar", ".download-bar-actions", ".download-bar-btn",
                ".download-bar-detail", ".download-bar-inner",
                ".download-bar-text", ".download-bar-word",
                ".download-btn-label", ".footer-download"}
EXPECTED = {
    "class_sum_per_file": 335, "class_unique": 290, "demo_classes": 9,
    "real_classes": 281, "media_total": 44,
    "hex6_unique": 240, "hex6_occurrences": 268,
    "hex_unique": 289, "hex_occurrences": 328,
    "font_size_decl": 400, "font_size_unique": 49,
    "font_weight_decl": 101, "font_weight_unique": 13,
    "z_index_decl": 23, "z_index_unique": 14,
    "box_shadow_decl": 26, "box_shadow_unique": 25,
}


def strip_comments_strings(text: str) -> str:
    """Blank out /* */ comments and quoted strings, preserving newlines."""
    out, i, n = [], 0, len(text)
    while i < n:
        if text.startswith("/*", i):
            j = text.find("*/", i + 2)
            j = n if j < 0 else j + 2
            out.append("".join(c if c == "\n" else " " for c in text[i:j]))
            i = j
        elif text[i] in "\"'":
            q, j = text[i], i + 1
            while j < n and text[j] != q:
                j += 2 if text[j] == "\\" else 1
            j = min(n, j + 1)
            out.append("".join(c if c == "\n" else " " for c in text[i:j]))
            i = j
        else:
            out.append(text[i])
            i += 1
    return "".join(out)


def line_of(text: str, pos: int) -> int:
    return text.count("\n", 0, pos) + 1


def parse_rules(text: str, base: int = 0, full: str = ""):
    """Yield (selector_prelude, body, selector_line, body_offset) for leaf rules.

    At-rules with nested rules (@media) are descended into; the @media
    prelude itself is not a class selector. Line numbers are absolute in
    the original file (base = offset of `text` inside `full`).
    """
    full = full or text
    i, n = 0, len(text)
    while i < n:
        j = text.find("{", i)
        if j < 0:
            return
        prelude = text[i:j].strip()
        depth, k = 1, j + 1
        while k < n and depth:
            depth += {"{": 1, "}": -1}.get(text[k], 0)
            k += 1
        body = text[j + 1:k - 1]
        if "{" in body:  # nested: @media / @supports / @keyframes
            yield from parse_rules(body, base + j + 1, full)
        elif prelude and not prelude.startswith("@"):
            start = base + i + (len(text[i:j]) - len(text[i:j].lstrip()))
            yield prelude, body, line_of(full, start), base + j + 1
        i = k


def is_demo_rule(rel: str, selector: str, line: int) -> bool:
    if rel != DEMO_FILE or line > DEMO_END_LINE:
        return False
    members = {s.strip() for s in selector.split(",")}
    # A grouped rule that also styles a healthy footer selector shares its
    # declarations with kept CSS, so it is not demo-only.
    return not (members & HEALTHY_SELECTORS)


def main() -> int:
    per_file_classes, all_classes = {}, set()
    media_total = 0
    decl = {p: Counter() for p in
            ("font-size", "font-weight", "z-index", "box-shadow")}
    decl_demo_only_candidates = {p: defaultdict(list) for p in decl}
    decl_demo_occurrences = Counter()
    decl_real = {p: set() for p in decl}
    hex_all, hex6 = Counter(), Counter()
    hex_demo, hex_real = defaultdict(list), set()

    for rel in FILES:
        raw = (ROOT / rel).read_text(encoding="utf-8")
        text = strip_comments_strings(raw)
        media_total += len(re.findall(r"@media\b", text))
        classes = set()
        for selector, body, line, body_off in parse_rules(text):
            classes.update("." + c for c in
                           re.findall(r"\.([A-Za-z_][\w-]*)", selector))
            demo = is_demo_rule(rel, selector, line)
            for dm in re.finditer(r"([\w-]+)\s*:\s*([^;{}]+)", body):
                prop, value = dm.group(1), dm.group(2)
                # Declaration line from its offset inside the rule body,
                # not the selector line (inventory cites declaration lines).
                decl_line = line_of(text, body_off + dm.start())
                value = " ".join(value.split())
                if prop in decl:
                    decl[prop][value] += 1
                    if demo:
                        decl_demo_occurrences[prop] += 1
                        decl_demo_only_candidates[prop][value].append(f"{rel}:{decl_line}")
                    else:
                        decl_real[prop].add(value)
                pass  # hex counted below from full text (incl. :root)
        # Hex colours: count every occurrence in the stripped text (custom
        # properties included); demo classification by absolute line, with
        # healthy footer rule lines inside the demo range excluded.
        healthy_lines = set()
        if rel == DEMO_FILE:
            for selector, body, line, _off in parse_rules(text):
                members = {s.strip() for s in selector.split(",")}
                if members & HEALTHY_SELECTORS and line <= DEMO_END_LINE:
                    healthy_lines.update(range(line, line + body.count("\n") + 2))
        for m in re.finditer(r"#([0-9a-fA-F]{3,8})\b", text):
            hx = m.group(1)
            if len(hx) not in (3, 4, 6, 8):
                continue
            key = "#" + hx.lower()
            hex_all[key] += 1
            if len(hx) == 6:
                hex6[key] += 1
            line = line_of(text, m.start())
            if rel == DEMO_FILE and line <= DEMO_END_LINE and line not in healthy_lines:
                hex_demo[key].append(f"{rel}:{line}")
            else:
                hex_real.add(key)
        per_file_classes[rel] = len(classes)
        all_classes |= classes

    demo_only = {
        p: {v: srcs for v, srcs in decl_demo_only_candidates[p].items()
            if v not in decl_real[p]}
        for p in decl
    }
    demo_only["hex"] = {v: s for v, s in hex_demo.items() if v not in hex_real}
    counts = {
        "class_sum_per_file": sum(per_file_classes.values()),
        "class_unique": len(all_classes),
        "demo_classes": len(all_classes & DEMO_CLASSES),
        "real_classes": len(all_classes - DEMO_CLASSES),
        "media_total": media_total,
        "hex6_unique": len(hex6), "hex6_occurrences": sum(hex6.values()),
        "hex_unique": len(hex_all), "hex_occurrences": sum(hex_all.values()),
        "font_size_decl": sum(decl["font-size"].values()),
        "font_size_unique": len(decl["font-size"]),
        "font_weight_decl": sum(decl["font-weight"].values()),
        "font_weight_unique": len(decl["font-weight"]),
        "z_index_decl": sum(decl["z-index"].values()),
        "z_index_unique": len(decl["z-index"]),
        "box_shadow_decl": sum(decl["box-shadow"].values()),
        "box_shadow_unique": len(decl["box-shadow"]),
    }
    ok = counts == EXPECTED
    if "--json" in sys.argv:
        print(json.dumps({"counts": counts, "per_file_classes": per_file_classes,
                          "demo_only_values": demo_only, "match": ok},
                         ensure_ascii=False, indent=1, sort_keys=True))
    else:
        for k, v in counts.items():
            print(f"{k}: {v} (expected {EXPECTED[k]})")
        print("per-file classes:", per_file_classes)
        for prop in decl:
            print(f"demo occurrences {prop}: {decl_demo_occurrences[prop]} "
                  f"(transferable declarations: {sum(decl[prop].values()) - decl_demo_occurrences[prop]})")
        print(f"demo hex occurrences: {sum(len(v) for v in hex_demo.values())}")
        for prop, vals in demo_only.items():
            for v, srcs in sorted(vals.items()):
                print(f"demo-only {prop}: {v} <- {', '.join(sorted(set(srcs)))}")
        print("MATCH" if ok else "MISMATCH")
    return 0 if ok else 1


if __name__ == "__main__":
    raise SystemExit(main())
