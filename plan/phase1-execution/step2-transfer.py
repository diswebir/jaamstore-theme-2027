#!/usr/bin/env python3
"""Phase-1 step-2 CSS transfer: refrence/ -> theme assets/css/.

Faithful transfer with the plan's engineering fixes only (01/02):
demo removal (download-bar/telegram), tokenization of every hex color /
motion duration+easing / z-index, 950->900, placeholder+focus+gray-text
contrast fixes, product-card rules moved storefront->globals (route matrix
6.2: shop routes must not load storefront). Re-runnable; output is the
committed CSS. Run: python3 plan/phase1-execution/step2-transfer.py
"""
import re, sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
REF = ROOT / "refrence/src/app"
OUT = ROOT / "wp-content/themes/jaamstore/assets/css"
OUT.mkdir(parents=True, exist_ok=True)

CORE = {  # exact reference :root values (globals.css) + plan 4.1 additions
    "#ffda20": "--yellow", "#ffcf00": "--yellow-hover", "#fff8d7": "--cream",
    "#fff3ab": "--lemon", "#18191d": "--ink", "#303239": "--text",
    "#62666f": "--secondary", "#727782": "--gray", "#e6e7eb": "--line",
    "#f5f6f8": "--light", "#157657": "--green", "#b52a3d": "--alert",
    "#ffec7f": "--selection-bg", "#151612": "--selection-ink",
    "#fff": "--white", "#ffffff": "--white",
}
DEMO_SEL = ("download-bar", "footer-download", "telegram")

# ---------- tiny CSS structure parser (rules / @media nesting) ----------
def parse(css):
    """Return list of nodes: ('rule', prelude, body) | ('at', prelude, [nodes]) | ('raw', text)"""
    nodes, i, n = [], 0, len(css)
    while i < n:
        # skip whitespace/comments between rules, keep comments as raw
        m = re.match(r"\s+", css[i:])
        if m: i += m.end(); continue
        if css.startswith("/*", i):
            j = css.index("*/", i) + 2
            nodes.append(("raw", css[i:j])); i = j; continue
        # prelude until { or ;
        j, depth_str = i, None
        while j < n:
            c = css[j]
            if depth_str:
                if c == depth_str: depth_str = None
            elif c in "'\"": depth_str = c
            elif c in "{;": break
            j += 1
        prelude = css[i:j].strip()
        if j >= n:
            if prelude: nodes.append(("raw", prelude))
            break
        if css[j] == ";":
            nodes.append(("raw", prelude + ";")); i = j + 1; continue
        # block body with brace matching
        k, d, depth_str = j + 1, 1, None
        while k < n and d:
            c = css[k]
            if depth_str:
                if c == depth_str: depth_str = None
            elif c in "'\"": depth_str = c
            elif c == "{": d += 1
            elif c == "}": d -= 1
            k += 1
        body = css[j + 1:k - 1]
        if prelude.startswith(("@media", "@supports", "@layer")):
            nodes.append(("at", prelude, parse(body)))
        elif prelude.startswith("@"):
            nodes.append(("rule", prelude, body))  # @keyframes/@font-face: opaque
        else:
            nodes.append(("rule", prelude, body))
        i = k
    return nodes

def render(nodes, indent=0):
    out, pad = [], "  " * indent
    for node in nodes:
        if node[0] == "raw":
            out.append(pad + node[1])
        elif node[0] == "at":
            inner = render(node[2], indent + 1)
            if inner.strip():
                out.append(f"{pad}{node[1]} {{\n{inner}\n{pad}}}")
        else:
            body = node[2].strip("\n")
            # re-indent declarations one level
            lines = [ln.rstrip() for ln in body.split("\n")]
            lines = [ln[2:] if ln.startswith("  ") else ln for ln in lines]
            body = "\n".join((pad + "  " + ln.strip()) if ln.strip() else "" for ln in lines).strip("\n")
            sels = ",\n".join(pad + s.strip() for s in node[1].split(",\n")) if ",\n" in node[1] else pad + node[1]
            out.append(f"{sels} {{\n{body}\n{pad}}}")
    return "\n".join(out)

def selectors(prelude):
    return [s.strip() for s in prelude.split(",") if s.strip()]

def strip_demo(nodes):
    kept = []
    for node in nodes:
        if node[0] == "at":
            inner = strip_demo(node[2])
            if inner: kept.append(("at", node[1], inner))
        elif node[0] == "rule" and not node[1].startswith("@"):
            sels = [s for s in selectors(node[1])
                    if not any(d in s for d in DEMO_SEL)]
            if sels:
                kept.append(("rule", ",\n".join(sels), node[2]))
        elif node[0] == "raw" and any(d in node[1] for d in ("download", "telegram")):
            continue
        else:
            kept.append(node)
    return kept

CARD = (".product-card", ".card-visual", ".card-actions", ".card-data", ".money")
def extract_card(nodes):
    """Move card rules (every selector card-owned, no rail layout) out."""
    kept, moved = [], []
    for node in nodes:
        if node[0] == "at":
            k, m = extract_card(node[2])
            if k: kept.append(("at", node[1], k))
            if m: moved.append(("at", node[1], m))
        elif node[0] == "rule" and not node[1].startswith("@"):
            sels = selectors(node[1])
            if sels and all(any(c in s for c in CARD) and ".product-rail" not in s for s in sels):
                moved.append(node)
            else:
                kept.append(node)
        else:
            kept.append(node)
    return kept, moved

# ---------- textual canon transforms ----------
DUR = {140:"--motion-fast",150:"--motion-fast",160:"--motion-fast",170:"--motion-fast",
       180:"--motion-fast",200:"--motion-accordion",240:"--motion-base",250:"--motion-base",
       260:"--motion-base",300:"--motion-base",350:"--motion-slow",400:"--motion-hero",
       1000:"--motion-loader",0:"--motion-none"}
def dur_repl(m):
    v = float(m.group(1)); ms = int(round(v * (1000 if m.group(2) == "s" else 1)))
    tok = DUR.get(ms)
    if tok is None:  # nearest canon token, recorded by caller via stderr
        tok = min(DUR.items(), key=lambda kv: abs(kv[0] - ms))[1]
        print(f"WARN unmapped duration {ms}ms -> {tok}", file=sys.stderr)
    return f"var({tok})"

ZMAP = [  # (selector-substring, value) -> canon token (01/02 4.5)
    (".skip", "--z-skip"), (".toast", "--z-toast"), (".site-header", "--z-header"),
    (".mega-shade", "--z-scrim"), (".mega-container", "--z-megamenu"),
    (".search-panel", "--z-search"), (".mobile-bottom", "--z-bottom-nav"),
    (".compare-tray", "--z-tray"), (".tray-mini", "--z-tray"),
    (".header-search", "--z-raised"),
]
def z_token(sel, val):
    for sub, tok in ZMAP:
        if sub in sel: return tok
    v = int(val)
    if v < 0: return "--z-below"
    if v <= 2: return "--z-base"
    return "--z-raised"  # local stacking inside a component (3..5 in reference)

colors_used = {}
def transform(css, fname):
    nodes = parse(css)
    def walk(nodes):
        out = []
        for node in nodes:
            if node[0] == "at":
                out.append(("at", node[1], walk(node[2])))
            elif node[0] == "rule":
                sel, body = node[1], node[2]
                if sel.startswith("@keyframes"):
                    out.append(node); continue
                # z-index by selector context
                body = re.sub(r"z-index:\s*(-?\d+)",
                              lambda m: f"z-index: var({z_token(sel, m.group(1))})", body)
                out.append(("rule", sel, body))
            else:
                out.append(node)
        return out
    css = render(walk(nodes))
    # contrast fixes (01/02 4.2) before generic color tokenization
    css = css.replace("outline: 3px solid #b48700", "outline: 3px solid var(--focus)")
    css = css.replace("#828793", "var(--secondary)")          # placeholder
    css = css.replace("color: var(--gray)", "color: var(--secondary)")  # gray text banned
    css = re.sub(r"font-weight:\s*950\b", "font-weight: 900", css)
    # motion durations + easing inside transition/animation declarations
    def decl_repl(m):
        prop, val = m.group(1), m.group(2)
        val = re.sub(r"(\d+(?:\.\d+)?)(ms|s)\b", dur_repl, val)
        val = re.sub(r"\bease-out\b", "var(--ease-out)", val)
        val = re.sub(r"\bease-in-out\b", "var(--ease-standard)", val)
        val = re.sub(r"\bease\b", "var(--ease-standard)", val)
        val = re.sub(r"\blinear\b", "var(--ease-linear)", val)
        return f"{prop}: {val};"
    css = re.sub(r"\b(transition|animation|transition-duration|animation-duration|transition-delay|animation-delay):\s*([^;]+);",
                 decl_repl, css)
    # hex colors -> tokens (collect generated)
    def hex_repl(m):
        h = m.group(0).lower()
        if h in CORE: return f"var({CORE[h]})"
        tok = "--c-" + h[1:]
        colors_used[tok] = h
        return f"var({tok})"
    css = re.sub(r"#[0-9a-fA-F]{3,8}\b", hex_repl, css)
    css = re.sub(r"(:\s*|\s)white(?![-\w])", r"\1var(--white)", css)
    return css

HEADER = "/* JaamStore theme — transferred from refrence/ (plan 01/02). Tokens: tokens.css. */\n"

def load(name):
    return (REF / name).read_text()

# globals: drop @imports + :root (tokens.css owns it)
g = parse(load("globals.css"))
g = [n for n in g if not (n[0] == "raw" and n[1].startswith("@import"))
     and not (n[0] == "rule" and n[1] == ":root")]
globals_css = transform(render(g), "globals.css")
globals_css = globals_css.replace("scroll-padding-top: 18px",
                                  "scroll-padding-top: var(--scroll-pad-top);\n  scroll-padding-bottom: var(--scroll-pad-bottom)")

nav_css = transform(render(strip_demo(parse(load("styles/navigation.css")))), "navigation.css")

sf_kept, card_nodes = extract_card(parse(load("styles/storefront.css")))
storefront_css = transform(render(sf_kept), "storefront.css")
card_css = transform(render(card_nodes), "card(globals)")

modules = {"globals.css": globals_css, "navigation.css": nav_css,
           "storefront.css": storefront_css}
for name in ("shop", "compare", "content", "orders"):
    modules[f"{name}.css"] = transform(load(f"styles/{name}.css"), f"{name}.css")

# append card section + a11y/admin-bar layer to globals (base bundle)
globals_css += """

/* Product card (moved from storefront.css: shop routes load base+shop only,
   plan 01/02 6.2; card style lives in the base bundle). */
""" + card_css + """

/* Accessibility + admin-bar layer (plan 01/02 4.2.1, 4.5, 6.1).
   Focus ring: --focus, 3px, offset 3px (contrast >=3:1 on every allowed
   background, recomputed by tests/css). Touch targets >=44px for the
   independent controls named in the 4.2.1 table. */
:focus-visible {
  outline: 3px solid var(--focus);
  outline-offset: 3px;
}
.button,
.icon-button,
.mobile-bottom a,
.drawer-shortcuts a,
.pagination a,
.pagination button,
.search-submit,
.nav-row .category-trigger,
.tray-products button,
.tray-inner .icon-button,
.tray-inner .button {
  min-height: 44px;
}
.search-submit,
.tray-products button,
.tray-inner .icon-button {
  min-width: 44px;
}
.icon-button {
  min-width: 44px;
}
input[type='checkbox'],
input[type='radio'] {
  width: 20px;
  height: 20px;
}
label:has(> input[type='checkbox']),
label:has(> input[type='radio']) {
  min-height: 44px;
  display: inline-flex;
  align-items: center;
  gap: var(--space-2);
}
/* WordPress admin bar: fixed normal-layer elements sit below it
   (32px desktop / 46px mobile); top-layer <dialog> is the named
   exception in 4.5 and is not shifted. */
body.admin-bar .mega-shade {
  inset-block-start: 32px;
}
@media (max-width: 782px) {
  body.admin-bar .mega-shade {
    inset-block-start: 46px;
  }
}
@media (prefers-reduced-motion: reduce) {
  html {
    scroll-behavior: auto;
  }
  *,
  *::before,
  *::after {
    animation-duration: 0.01ms !important;
    animation-iteration-count: 1 !important;
    transition-duration: 0.01ms !important;
    scroll-behavior: auto !important;
  }
}
"""
modules["globals.css"] = globals_css

for name, css in modules.items():
    (OUT / name).write_text(HEADER + css.rstrip() + "\n")
    print(name, len(css))

# generated color tokens for tokens.css (sorted, deterministic)
gen = "\n".join(f"  {tok}: {hexv};" for tok, hexv in sorted(colors_used.items()))
(OUT / "_generated-colors.css.part").write_text(gen + "\n")
print("generated color tokens:", len(colors_used))
