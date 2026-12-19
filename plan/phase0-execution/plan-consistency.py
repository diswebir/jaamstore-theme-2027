#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
plan-consistency — بررسی مکانیکی خودِ پلن (00/06 §7، تسک JS-P0-T73)
اجرا:  python3 plan/phase0-execution/plan-consistency.py [--root <repo>]
خروجی: گزارش مارک‌داون روی stdout؛ کد خروج 0 = سبز، 1 = قرمز.
دامنه پارس تسک و grep مقابله ۸ هر دو از یک فهرست می‌آیند:
       plan/**/*.md به‌جز plan/reviews/ و plan/phase0-execution/،
       به‌علاوه گزارش‌های سطح بالای فاز ۰ در plan/phase0-execution/*.md
       به‌جز خروجی تولیدی plan-consistency-output.md. پس زیرپوشه‌های
       ممیزی/اصلاح فاز ۰ (phase0-execution/audit-round-*/fix-round-*/)
       بیرون‌اند، ولی گزارش‌های ممیزی/اصلاح فازهای ۱ و ۲
       (phase1-execution/ و phase2-execution/ audit-round-*/fix-round-*/)
       داخل دامنه‌اند و برخوردشان allowlist اثرانگشت‌دار می‌خواهد؛
       شمار سند خروجی با فرود هر گزارش تازه بالا می‌رود (00/06 §7).
هشت مقابله 00/06 §7 مکانیکی پیاده شده؛ ورودی ناموجود (manifest بصری) صریح
«ناموجود» هشدار می‌گیرد، نه سبز جعلی، و manifest موجود اعتبارسنجی کامل می‌شود.
"""
import argparse, datetime, hashlib, json, re, subprocess, sys
from collections import Counter, defaultdict
from pathlib import Path

FA = "۰۱۲۳۴۵۶۷۸۹"
def fa2en(s):
    return "".join(str(FA.index(c)) if c in FA else c for c in s).replace("٫", ".").replace("٬", "")
def num(s):
    m = re.search(r"[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?", s or "")
    return float(fa2en(m.group())) if m else None
def fa_num(x):
    s = f"{x:.3f}".rstrip("0").rstrip(".")
    return "".join(FA[int(c)] if c.isdigit() else "٫" for c in s)

FAIL, WARN, INFO = [], [], []
def fail(check, msg): FAIL.append((check, msg))
def warn(check, msg): WARN.append((check, msg))
def info(check, msg): INFO.append((check, msg))

ID_RE = re.compile(r"JS-P([0-8])-T([0-9]{2})")
CANON_OWNERS = {"توسعه‌دهنده قالب", "توسعه‌دهنده core", "QA", "امنیت", "سئو", "تحویل"}

def split_row(line):
    """سلول‌های ردیف جدول با احترام به پایپ escapeشده \\|"""
    cells, cur, i = [], "", 0
    s = line.strip()
    if s.startswith("|"): s = s[1:]
    if s.endswith("|") and not s.endswith("\\|"): s = s[:-1]
    while i < len(s):
        if s[i] == "\\" and i + 1 < len(s) and s[i+1] == "|":
            cur += "|"; i += 2
        elif s[i] == "|":
            cells.append(cur.strip()); cur = ""; i += 1
        else:
            cur += s[i]; i += 1
    cells.append(cur.strip())
    return cells

def is_sep(cells):
    return all(re.fullmatch(r":?-{2,}:?", c) for c in cells if c != "")

# ---------- پارس تسک‌ها (تشخیص مکانیکی هدر/بلوک، 00/06 §7) ----------
def parse_tasks(plan):
    tasks, orphans, cell_mismatch = [], [], []
    files = sorted(p for p in plan.rglob("*.md")
                   if "reviews" not in p.parts and "phase0-execution" not in p.parts)
    for f in files:
        lines = f.read_text(encoding="utf-8").splitlines()
        header = None  # (cells, block_id)
        block = 0
        for ln, line in enumerate(lines, 1):
            if not line.lstrip().startswith("|"):
                header = None; block += 1; continue
            cells = split_row(line)
            if not cells: continue
            first = cells[0].strip("` ")
            if first in ("شناسه", "ID") and any("برآورد" in c for c in cells):
                header = (cells, block); continue
            if is_sep(cells): continue
            m = ID_RE.fullmatch(first)
            if m:
                if header is None or header[1] != block:
                    orphans.append(f"{f.relative_to(plan.parent)}:{ln} {first}")
                    continue
                h = header[0]
                if len(cells) != len(h):
                    cell_mismatch.append(f"{first} در {f.name}:{ln}: {len(cells)} سلول ≠ هدر {len(h)}")
                    continue
                row = dict(zip(h, cells))
                def col(*names):
                    for n in names:
                        for k, v in row.items():
                            if n in k: return v
                    return ""
                tasks.append({
                    "id": first, "phase": int(m.group(1)), "num": int(m.group(2)),
                    "file": str(f.relative_to(plan.parent)), "line": ln,
                    "dep": col("وابستگی"), "files": col("فایل‌ها"),
                    "estimate_raw": col("برآورد"), "estimate": num(col("برآورد")),
                    "priority": col("اولویت"), "owner": col("مالک"),
                    "type": col("نوع"), "owner_phase": col("فاز مالک"),
                    "close_gate": col("گیت بستن"),
                    "cells": cells,
                })
    return tasks, orphans, cell_mismatch, files

def dep_refs(dep):
    """(شناسه‌ها، گیت‌ها، خطاهای قالب) از ستون وابستگی"""
    ids = ID_RE.findall(dep)
    ids = [f"JS-P{a}-T{b}" for a, b in ids]
    rest = ID_RE.sub("", dep)
    gates = re.findall(r"(?<![A-Za-z0-9])G([0-8])(?![0-9])", rest)
    rest2 = re.sub(r"(?<![A-Za-z0-9])G[0-8](?![0-9])", "", rest)
    errs = []
    if re.search(r"T[0-9]{2}\s*[–\-—]\s*T?[0-9]{2}", dep) or "–" in dep:
        errs.append("بازه در ستون وابستگی")
    if re.search(r"(?<![A-Za-z0-9\-])T[0-9]{2}(?![0-9])", rest2):
        errs.append("مخفف Tnn در ستون وابستگی")
    if re.search(r"G[0-8]\s*[–\-—]\s*G?[0-8]", dep):
        errs.append("بازه گیت در ستون وابستگی")
    return ids, [f"G{g}" for g in gates], errs

def longest_path(nodes, edges, weight):
    """طولانی‌ترین مسیر وزنی در DAG؛ edges: prereq->dependent. برمی‌گرداند (مقدار، زنجیره) یا (None, چرخه)"""
    succ, indeg = defaultdict(list), {n: 0 for n in nodes}
    for a, b in edges:
        if a in indeg and b in indeg:
            succ[a].append(b); indeg[b] += 1
    from collections import deque
    q = deque([n for n in nodes if indeg[n] == 0]); topo = []
    while q:
        n = q.popleft(); topo.append(n)
        for b in succ[n]:
            indeg[b] -= 1
            if indeg[b] == 0: q.append(b)
    if len(topo) != len(nodes):
        return None, [n for n in nodes if indeg[n] > 0]
    dist = {n: weight.get(n, 0.0) for n in nodes}; prev = {}
    pred = defaultdict(list)
    for a, b in edges:
        if a in dist and b in dist: pred[b].append(a)
    for n in topo:
        for a in pred[n]:
            if dist[a] + weight.get(n, 0.0) > dist[n] + 1e-12:
                dist[n] = dist[a] + weight.get(n, 0.0); prev[n] = a
    end = max(dist, key=lambda n: (dist[n], n.startswith('G'))); chain = [end]
    while chain[-1] in prev: chain.append(prev[chain[-1]])
    return dist[end], list(reversed(chain))

# ---------- مقادیر حاکم README §۱۱ و §۵ (عدد پارس‌شده باید با این‌ها یکی باشد) ----------
EXPECTED = {
    "total_tasks": 389,
    "contract": (36, 22.0), "probe_spike": (38, 24.5),
    "probe_by_owner": {1: 9.0, 2: 1.0, 3: 4.0, 4: 1.0, 5: 1.0, 6: 3.0, 8: 5.5},
    "impl": {1: (42, 29.5), 2: (62, 37.0), 3: (34, 23.25), 4: (32, 16.0),
             5: (33, 20.625), 6: (34, 23.875), 7: (27, 17.0), 8: (51, 41.0)},
    "impl_total": 208.25, "grand_total": 254.75, "buffer": 38.21, "with_buffer": 292.96,
    "edges_total": 773, "edges_hard": 743, "edges_soft": 30, "gate_edges": 66,
    "cpm_hard": 18.0, "cpm_gate": 26.875,
    "critical": (290, 195.875), "deferrable": (25, 12.375),
    "deferrable_by_phase": {1: 5, 2: 5, 3: 1, 4: 2, 5: 3, 6: 2, 7: 4, 8: 3},
    "visual_cells": 567, "trace_rows": 79,
}


# ---------- مقابله ۱: مقادیر مورد انتظار از README §۱۱ پارس می‌شوند ----------
# EXPECTED بالا فقط fallback/مقابله دوم است؛ مقدار پارس‌شده README و EXPECTED
# و مقدار بازمحاسبه‌شده از جدول‌های تسک هر سه باید یکی باشند، وگرنه قرمز.
def _n(x): return float(fa2en(x))
def parse_readme_expected(readme, doc08=""):
    sec = readme.split("## ۱۱.")[1] if "## ۱۱." in readme else ""
    out = {}
    def grab(key, pat, conv=lambda m: _n(m.group(1))):
        m = re.search(pat, sec)
        if m: out[key] = conv(m)
        else: fail("۱-پارس README", f"مقدار {key} در README §۱۱ پیدا نشد (قالب بند عوض شده؟)")
    grab("total_tasks", r"کل پلن \*\*([0-9۰-۹]+) تسک", lambda m: int(fa2en(m.group(1))))
    grab("contract", r"`contract` فاز ۰ = \*\*([0-9۰-۹٫.]+) روز-نفر\*\* \(([0-9۰-۹]+) تسک",
         lambda m: (int(fa2en(m.group(2))), _n(m.group(1))))
    grab("probe_spike", r"`probe`/`spike` فاز ۰ = \*\*([0-9۰-۹٫.]+) روز-نفر\*\* \(([0-9۰-۹]+) تسک",
         lambda m: (int(fa2en(m.group(2))), _n(m.group(1))))
    m = re.search(r"فقط در فاز مالک شمرده می‌شوند: ([^)]+)\)", sec)
    if m:
        out["probe_by_owner"] = {int(fa2en(a)): _n(b) for a, b in
                                 re.findall(r"فاز ([0-9۰-۹]+): ([0-9۰-۹٫.]+)", m.group(1))}
    else: fail("۱-پارس README", "توزیع probe/spike به تفکیک فاز مالک در README §۱۱ پیدا نشد")
    grab("impl_total", r"پیاده‌سازی فازهای ۱ تا ۸ = \*\*([0-9۰-۹٫.]+) روز-نفر\*\*")
    m = re.search(r"پیاده‌سازی فازهای ۱ تا ۸ = \*\*[0-9۰-۹٫.]+ روز-نفر\*\* \(([^)]+)\)", sec)
    if m:
        impl = {}
        for a, b, c in re.findall(r"فاز ([0-9۰-۹]+): ([0-9۰-۹]+)(?: تسک)?/([0-9۰-۹٫.]+)", m.group(1)):
            impl[int(fa2en(a))] = (int(fa2en(b)), _n(c))
        if len(impl) == 8: out["impl"] = impl
        else: fail("۱-پارس README", f"جمع پیاده‌سازی هر فاز در README §۱۱ کامل پارس نشد: {impl}")
    else: fail("۱-پارس README", "جمع پیاده‌سازی فازها در README §۱۱ پیدا نشد")
    grab("grand_total", r"جمع کل پروژه = [^=]*= ([0-9۰-۹٫.]+) روز-نفر")
    grab("buffer", r"بافر ۱۵٪\*\* \(([0-9۰-۹٫.]+) روز-نفر")
    grab("with_buffer", r"= \*\*([0-9۰-۹٫.]+) روز-نفر\*\*\.")
    grab("edges_total", r"با ([0-9۰-۹]+) یال صریح", lambda m: int(fa2en(m.group(1))))
    grab("edges_hard", r"\(([0-9۰-۹]+) یال سخت", lambda m: int(fa2en(m.group(1))))
    grab("edges_soft", r"([0-9۰-۹]+) یال نرم", lambda m: int(fa2en(m.group(1))))
    grab("gate_edges", r"و ([0-9۰-۹]+) یال گیت", lambda m: int(fa2en(m.group(1))))
    grab("cpm_hard", r"یال‌های سخت صریح \*\*([0-9۰-۹٫.]+) روز-نفر\*\*")
    grab("cpm_gate", r"تا G8 برابر \*\*([0-9۰-۹٫.]+) روز-نفر\*\*")
    # تریاژ/سلول/ردیابی هم از سند حاکم پارس می‌شوند (دور اصلاح ۲): EXPECTED فقط
    # مقابله دوم است و رانش یک‌طرفه هر چهار عدد قرمز است.
    m = re.search(r"([0-9۰-۹]+) حیاتی لانچ \(([0-9۰-۹٫.]+) روز-نفر\) و ([0-9۰-۹]+) قابل تعویق \(([0-9۰-۹٫.]+) روز-نفر", readme)
    if m:
        out["critical"] = (int(fa2en(m.group(1))), _n(m.group(2)))
        out["deferrable"] = (int(fa2en(m.group(3))), _n(m.group(4)))
    else: fail("۱-پارس README", "تریاژ حیاتی/قابل‌تعویق در README §۵ پیدا نشد")
    m = re.search(r"قابل‌تعویق هر فاز: فاز ۱ (\S+)، فاز ۲ (\S+)، فاز ۳ (\S+)، فاز ۴ (\S+)، فاز ۵ (\S+)، فاز ۶ (\S+)، فاز ۷ (\S+) و فاز ۸ (\S+) تسک", readme)
    WORD_NUM = {"یک": 1, "دو": 2, "سه": 3, "چهار": 4, "پنج": 5, "شش": 6, "هفت": 7, "هشت": 8}
    if m and all(g in WORD_NUM for g in m.groups()):
        out["deferrable_by_phase"] = {i + 1: WORD_NUM[g] for i, g in enumerate(m.groups())}
    else: fail("۱-پارس README", "قابل‌تعویق هر فاز در README §۵ پیدا نشد")
    m = re.search(r"شمارش رسمی سلول‌ها: ([0-9۰-۹]+) سلول", readme)
    if m: out["visual_cells"] = int(fa2en(m.group(1)))
    else: fail("۱-پارس README", "شمارش رسمی سلول در README §۲.۱ پیدا نشد")
    m = re.search(r"ردیابی معنایی ([0-9۰-۹]+) ردیف", doc08)
    if m: out["trace_rows"] = int(fa2en(m.group(1)))
    else: fail("۱-پارس README", "شمار ردیف ردیابی در 00/08 ADR-020 پیدا نشد")
    for k, v in out.items():
        if k in EXPECTED and EXPECTED[k] != v:
            fail("۱-رانش README", f"{k}: README §۱۱ برابر {v} است ولی مقابله دوم (EXPECTED) {EXPECTED[k]}؛ "
                                   "رانش یک‌طرفه سند حاکم قرمز است")
    if out:
        info("۱-پارس README", "مقادیر مورد انتظار از README §۱۱ پارس و با مقابله دوم یکی شد: " +
             "، ".join(sorted(out)))
    return out

# ---------- مقابله ۸ معنایی: regex قطعی الگوهای 00/06 §7 ----------
# هر قاعده: (نام، regex ادعای مثبت متن بازنده). نفی فقط وقتی معاف می‌کند که در
# همان بند (clause) الگو و بیرون خود متن الگو باشد (دور اصلاح ۲): «بدون» یا
# «نیست» در بند دیگری از خط بلند، حکم بازنده را معاف نمی‌کند و واژه‌های ضعیف
# («بدون»، «ندارد») به‌تنهایی نفی حاکم شمرده نمی‌شوند.
NEG = ("وجود ندارد", "نیست", "نمی‌شود", "نمی شود", "ممنوع", "هرگز", "باطل",
       "نباید", "نمی‌نشیند", "نمی‌سازد", "نمی‌گیرد", "نمی‌کند", "نمی‌فرستد",
       "نمی‌ماند", "نمی‌آید", "نمی‌رود", "رد می‌شود", "معتبر نیست", "ارسال نمی‌شود",
       "ساخته نمی‌شود", "شمرده نمی‌شود", "حدس زده نمی‌شود", "استنتاج نمی‌شود",
       "نمی‌سازند", "نمی‌کنند", "نیستند", "نمی‌شود ساخت", "ساخته نمی‌شوند",
       "نمی‌گردد", "نمی‌خورد", "نمی‌دهد", "نمی‌خواند", "نمی‌نویسد",
       "رد می‌شوند", "رد است", "رد می‌شود", "نشدن", "نخواهد شد")
CLAUSE_SPLIT = re.compile(r"[؛|]|\.\s|؟")
def clauses(line):
    """بندهای خط با بازه (start, end, text): جداکننده ؛ | . ؟"""
    out, start = [], 0
    for m in CLAUSE_SPLIT.finditer(line):
        out.append((start, m.start(), line[start:m.start()]))
        start = m.end()
    out.append((start, len(line), line[start:]))
    return out
# بند معنایی ریزتر است (دور اصلاح ۳): ویرگول و «و» مستقل هم جداکننده‌اند تا
# نفی نامرتبطِ بند بعدی («… فعال است و این حکم ممنوع نیست») الگو را معاف نکند.
SEMANTIC_CLAUSE_SPLIT = re.compile(r"[؛|،]|\.\s|؟|\s+و\s+")
def semantic_clauses(line):
    out, start = [], 0
    for m in SEMANTIC_CLAUSE_SPLIT.finditer(line):
        out.append(line[start:m.start()])
        start = m.end()
    out.append(line[start:])
    return out
POSITIVE_ASSERT = ("فعال است", "ساخته می‌شود", "تعریف می‌شود", "وجود دارد",
                   "ارسال می‌شود", "اجرا می‌شود", "ثبت می‌شود", "استفاده می‌شود")
def negated_for_match(seg, match):
    """نفی فقط وقتی معاف می‌کند که گره‌خورده به خود الگو باشد (دور اصلاح ۳):
    «نه/بدون/هرگز» چسبیده پیش از الگو، یا عبارت نفی چسبیده پس از الگو
    (حداکثر ۲۵ نویسه فاصله و بدون ادعای مثبت میان الگو و نفی)، یا عبارت
    نفی چسبیده پیش از الگو. نفی دوردست همان بند معاف نمی‌کند."""
    before = seg[:match.start()]
    after = seg[match.end():]
    if before.rstrip(" `«(").endswith(("نه", "بدون", "هرگز", "نباید")):
        return True
    for n in NEG:
        i = after.find(n)
        if 0 <= i <= 25 and not any(p in after[:i] for p in POSITIVE_ASSERT):
            return True
        j = before.rfind(n)
        if j >= 0 and len(before) - (j + len(n)) <= 25 \
                and not any(p in before[j + len(n):] for p in POSITIVE_ASSERT):
            return True
    return False
SEMANTIC8 = [
    ("s-in-rest", r"پارامتر `s` در (?:درخواست )?REST|`s` پارامتر REST|REST[^\n]{0,30}[?&]s="),
    ("view-in-rest-or-localstorage", r"`view` در REST|view[^\n؛|]{0,25}در localStorage|ذخیره[^\n؛|]{0,25}`?view`?[^\n؛|]{0,25}localStorage"),
    ("catalog-mode-from-limit", r"تشخیص حالت[^\n]{0,45}(?:limit|per_page)|حالت از (?:وجود )?(?:`?limit`?|`?per_page`?)"),
    ("orderby-second-vocab", r"orderby\s*=\s*(?:price_asc|price_desc|popular|newest|rating)\b|مرتب‌سازی[^\n]{0,35}`(?:price_asc|price_desc|popular|newest|rating)`"),
    ("brand-landing-without-record", r"فرود برند بدون رکورد"),
    ("self-heal-invisible", r"self-heal نامرئی|نامرئی[^\n]{0,25}self-heal"),
    ("seen-badge", r"نشان[^\n]{0,35}دیده‌نشده|دیده‌نشده[^\n]{0,35}نشان"),
    ("second-counter", r"شمارنده دوم"),
    ("sms-v1-channel", r"پیامک[^\n؛|]{0,55}(?:کانال (?:v1|نسخه ۱|فعال)|ارسال می‌شود|فعال است|در v1|در نسخه ۱)"),
    ("full-code-in-email", r"کد کامل[^\n؛|]{0,45}ایمیل"),
    ("rate-counter-on-cache", r"شمارنده نرخ[^\n]{0,40}(?:روی|در|با) (?:object cache|transient|options|آپشن)|شمارنده[^\n]{0,30}روی (?:object cache|transient|options)"),
    ("rate-from-mirror-0005", r"نرخ‌ها? (?:فقط )?(?:از|در|طبق) `?00/05|عدد نرخ[^\n]{0,35}00/05 § ?[۵5]"),
    ("report-to-v1", r"report-to|Reporting-Endpoints"),
    ("charset-hardcoded-ddl", r"charset\s*=\s*(?:utf8|latin)|DEFAULT CHARSET|CHARACTER SET (?:utf8|latin)"),
    ("variation-null-pk", r"variation_id[^|\n]{0,45}NULL[^|\n]{0,45}(?:PK|PRIMARY KEY|کلید اصلی)|(?:PK|PRIMARY KEY)[^\n]{0,65}variation_id[^\n]{0,35}NULL"),
    ("second-schema-version", r"نسخه اسکیمای دوم|schema_version دوم|دومین نسخه اسکیما"),
    ("table-outside-migration-registry", r"جدول[^\n]{0,45}بیرون رجیستری مهاجرت ساخته|ساخته می‌شود[^\n]{0,45}بیرون رجیستری"),
    ("non-atomic-cas", r"CAS غیراتمیک|چک-بعد-نوشتن"),
    ("brand-from-category", r"برند از دسته|برند[^\n]{0,35}از دسته‌بندی|دسته[^\n]{0,25}برند است"),
    ("cart-truth-session", r"(?:session|localStorage)[^\n]{0,40}منبع حقیقت[^\n]{0,20}سبد|سبد[^\n]{0,35}در (?:session|localStorage)[^\n]{0,45}منبع حقیقت|منبع حقیقت سبد\s*(?:فقط\s*)?`?(?:session|localStorage)|ذخیره سبد در (?:session|localStorage)[^\n]{0,45}منبع حقیقت"),
    ("domain-under-inc", r"inc/(?:Catalog|Orders|Api|Security|Index|Migration|Session|Pricing|Domain)/"),
    ("two-factor-mandatory", r"دوعاملی الزامی|الزام دوعاملی|احراز دوعاملی[^\n]{0,45}(?:الزامی|اجباری)"),
    ("offercount-sample-length", r"offerCount[^\n؛|]{0,65}(?:برابر|مساوی|=)[^\n؛|]{0,25}(?:طول نمونه|طول `?offers|offers\[\][^\n؛|]{0,20}length)"),
    ("nonce-on-rest-pre-dispatch", r"(?:نانس|nonce)[^\n؛|]{0,45}rest_pre_dispatch|rest_pre_dispatch[^\n؛|]{0,45}(?:نانس|nonce)"),
    ("dispatcher-in-request-flag", r"پرچم درون‌درخواستی[^\n]{0,45}دیسپچر|دیسپچر اعلان[^\n]{0,65}پرچم"),
    ("reissue-cap-bypass", r"صدور دوباره[^\n]{0,85}(?:عبور از سقف|تأیید مدیر)|عبور از سقف صدور دوباره"),
    ("coupon-save-hook-no-pre", r"گارد[^\n]{0,45}هوک ذخیره کوپن(?!.*pre_)"),
    ("capability-second-matrix", r"ماتریس capability دوم"),
]
# allowlist موردی مقابله ۸: (فایل، نام الگو) -> (دلیل، زیررشته locator)؛
# معافیت کلی فایل ممنوع است. اثرانگشت واقعی از اصلاح دور ۳ فاز ۱
# (ممیزی QA) هش sha256 خط کامل است (ALLOW8_LINE_HASHES پایین، تولید با
# scripts/refresh-allowlist-hashes.py): زیررشته به‌تنهایی هیچ خطی را
# معاف نمی‌کند و خط تازه‌ای که الگوی ممنوع و همان زیررشته را با هم
# داشته باشد قرمز است؛ ویرایش عمدی خط معاف فقط با بازتولید هش و
# بازبینی diff آن ممکن است.
ALLOW8 = {
    ("plan/README.md", "capability-matrix-mention"): ("فهرست اسناد README: نام سند 00/05 است، ماتریس دوم نیست", "مدل تهدید، ماتریس capability، nonce/CSRF"),
    ("plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md", "capability-matrix-mention"): ("ردیف ردیابی: ارجاع به ماتریس یگانه فاز ۲ §7.1 و آینه 05 §2", "نقش فروشنده و ماتریس capability و آنبوردینگ زمان‌دار"),
    ("plan/ORCHESTRATOR-LOG.md", "capability-matrix-mention"): ("سابقه تاریخی دور ۴", "حذف ماتریس capability از `00/05`"),
    ("plan/ORCHESTRATOR-LOG.md", "budget"): ("خط تاریخی لاگ دور ۶ (00/06 §7)", "دور ۶"),
    ("plan/ORCHESTRATOR-LOG.md", "coupon_cap_exceeded"): ("خط تاریخی لاگ دور ۸/۹: ذکر متنی allowlist، نه حکم دوم", "allowlist"),
    ("plan/ORCHESTRATOR-LOG.md", "cell-count-534"): ("دو خط تاریخی لاگ با عدد ۵۳۴ (00/06 §7)؛ ورودی تازه حق عدد کهنه ندارد", ("اصلاح شمارش رسمی به ۵۳۴ سلول", "۵۳۴ سلول) ادعاها را تأیید کرد")),
    ("plan/07-phase-7-magazine-and-service-templates/01-jaam-magazine-classic-templates.md", "budget"): ("ردیف ریسک مقاله بلند: سقف حجم مقاله کنار ذکر TTFB، نه بودجه مسیر (00/06 §7)", "مقاله بلند"),
    ("plan/00/page-state-matrix.md", "cell-subtotal-513"): ("زیرجمع ۵۷ حالت همه‌عرضی ×۹؛ جمع رسمی ۵۶۷ در خط بعد همان سند", "۵۷ حالت (`V-A01` تا `V-A57`) × ۹ عرض = 513 سلول"),
    ("plan/00/page-state-matrix.md", "cell-subtotal-24"): ("زیرجمع ۸ حالت دسکتاپی ×۳؛ جمع رسمی ۵۶۷ در خط بعد همان سند", "۸ حالت (`V-D01` تا `V-D08`) × ۳ عرض (1440/1160/960) = 24 سلول"),
    ("plan/00/page-state-matrix.md", "cell-subtotal-30"): ("زیرجمع ۵ حالت موبایلی ×۶؛ جمع رسمی ۵۶۷ در خط بعد همان سند", "۵ حالت (`V-M01` تا `V-M05`) × ۶ عرض (959/730/650/390/364/320) = 30 سلول"),
    ("plan/phase0-execution/qa-pm.md", "نفر-روز"): ("گزارش اجرا: نام الگوی بازنده در جدول نتیجه مقابله ۸، نه واحد برآورد", ("واحد دوم (ساعت/نفر-روز)", "«نفر-روز»")),
    ("plan/phase0-execution/qa-pm.md", "coupon_cap_exceeded"): ("گزارش اجرا: نام الگو در هشدار پوشش مقابله ۸، نه حکم دوم", ("شکل‌های مجاز `coupon_cap_exceeded`", "دلیل `coupon_cap_exceeded`")),
    ("plan/phase0-execution/FINAL-REPORT.md", "capability-matrix-mention"): ("گزارش اجرا: ارجاع شمارشی به ماتریس یگانه فاز ۲ §7.1، ماتریس دوم نیست", ("ماتریس capability فاز ۲ §7.1", "ماتریس capability با فاز ۲ §7.1")),
    ("plan/phase0-execution/threat-model-signoff.md", "capability-matrix-mention"): ("گزارش اجرا: مقابله ماتریس یگانه فاز ۲ §7.1، ماتریس دوم نیست", ("ماتریس capability فاز ۲ §7.1", "ماتریس capability با فاز ۲ §7.1")),
    ("plan/phase0-execution/threat-model-signoff.md", "capability-second-matrix"): ("گزارش اجرا: تیتر مقابله با ماتریس یگانه فاز ۲ §7.1، جدول ماتریس دوم نیست", "مقابله ماتریس capability با فاز ۲"),
    ("plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md", "capability-matrix-mention"): ("ارجاع §7 بند ۲ به ماتریس یگانه فاز ۲ §7.1 برای بازشماری، ماتریس دوم نیست", ("ماتریس capability فاز ۲ §7.1", "ماتریس capability با فاز ۲ §7.1")),
    ("plan/phase0-execution/qa-pm.md", "capability-second-matrix"): ("نام الگو در فهرست مقابله ۸ گزارش اجرا، ماتریس دوم نیست", "ماتریس capability دوم، دلیل"),
    ("plan/00-discovery-and-architecture/07-migration-launch-and-rollback.md", "budget"): ("زمان‌بندی گام کات‌اور، نه بودجه بک‌فیل ایندکس README §۷", "کات‌اور"),
    ("plan/00-discovery-and-architecture/04-contracts-and-data-model.md", "budget"): ("خطای برآورد صدک هیستوگرام RUM، نه سقف مسیر README §۷", "هیستوگرام"),
    ("plan/phase0-execution/wp-woo-contracts.md", "canonical-sequence"): ("گزارش اجرا: نقل توالی حاکم 00/03 §5 به‌عنوان شاهد قرارداد، حکم دوم نیست", ("توالی ثابت", "`attr_{slug}`های ثبت‌شده")),
    ("plan/phase1-execution/audit-round-1/seo-perf.md", "budget"): ("گزارش ممیزی فاز ۱: اندازه‌گیری واقعی بزرگ‌ترین اصل سرو‌شونده زیر سقف LCP حاکم، بازچاپ عدد بودجه نیست (یکپارچه‌سازی اصلاح دور ۱)", "ultra.webp"),
    ("plan/phase1-execution/audit-round-2/seo-perf.md", "budget"): ("گزارش ممیزی دور ۲ فاز ۱: ارجاع شاهدی به سقف درخواست و سقف تصویر LCP حاکم README §۷، بازچاپ عدد بودجه نیست (یکپارچه‌سازی اصلاح دور ۲)", ("سقف ۴۰ درخواست", "سقف تصویر LCP")),
    ("plan/phase1-execution/audit-round-3/seo-perf.md", "budget"): ("گزارش ممیزی دور ۳ فاز ۱: اندازه‌گیری و ارجاع شاهدی به سقف‌های حاکم README §۷، بازچاپ عدد بودجه نیست (اصلاح دور ۳ ایجنت C)", ("سقف", "gzip", "LCP", "بودجه TTFB", "خام گراف")),
    ("plan/phase1-execution/fix-round-3/B.md", "budget"): ("گزارش اصلاح دور ۳ فاز ۱: اندازه‌گیری زمان gzip گارد سقف حجم است، بازچاپ عدد بودجه نیست (یکپارچه‌سازی اصلاح دور ۳)", "۸ تا ۱۱ms"),
    ("plan/phase1-execution/audit-round-4/seo-perf.md", "budget"): ("گزارش ممیزی دور ۴ فاز ۱: اندازه‌گیری شاهدی preload و انیمیشن هیرو، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی ریزاصلاح دور ۴)", ("۴۶٫۸٪", "اسکلتون و لوگو بسته‌اند")),
    ("plan/phase1-execution/fix-round-4/A.md", "budget"): ("گزارش اصلاح دور ۴ فاز ۱: سقف اسکن هویت دیسک SVG است، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی ریزاصلاح دور ۴)", "۱۶MiB"),
    ("plan/phase1-execution/audit-round-5/seo-perf.md", "budget"): ("گزارش ممیزی دور ۵ فاز ۱: اندازه‌گیری شاهدی preload هدر و سهم آن از CSS محتوا است، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی نهایی دور ۵)", "۴۷٫۵٪ CSS محتوا"),
    ("plan/phase2-execution/builder-B.md", "budget"): ("گزارش سازنده B فاز ۲: اندازه‌گیری شاهدی حجم پنل در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی فاز ۲)", ("8190", "gzip")),
    ("plan/phase2-execution/audit-round-1/seo-perf.md", "budget"): ("گزارش ممیزی دور ۱ فاز ۲: اندازه‌گیری شاهدی وزن پنل/متاباکس/بسته در برابر سقف‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۱ E)", ("سقف ۱۸KB", "۱۱KB gzip", "۸۱۲KB")),
    ("plan/phase2-execution/audit-round-1/wp-woo.md", "capability-second-matrix"): ("گزارش ممیزی دور ۱ فاز ۲: تیتر یافته نشت نقش است، جدول ماتریس دوم نیست (یکپارچه‌سازی اصلاح دور ۱ E)", "ماتریس نقش روی سطح‌های بومی نشت دارد"),
    ("plan/phase2-execution/fix-round-1/A.md", "coupon_cap_exceeded"): ("گزارش اصلاح دور ۱ فاز ۲: نام شکل رد گارد کوپن پیاده‌شده در هسته است، حکم دوم نیست (یکپارچه‌سازی E)", "Rejection shape `coupon_cap_exceeded`"),
    ("plan/phase2-execution/fix-round-1/B.md", "budget"): ("گزارش اصلاح دور ۱ فاز ۲: اندازه‌گیری شاهدی باندل ادمین در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", "4665 بایت"),
    ("plan/phase2-execution/fix-round-1/C.md", "budget"): ("گزارش اصلاح دور ۱ فاز ۲: اندازه‌گیری شاهدی باندل ادمین در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", "4612B"),
    ("plan/phase2-execution/audit-round-2/security.md", "coupon_cap_exceeded"): ("گزارش ممیزی دور ۲ فاز ۲: نام شکل رد گارد کوپن در شاهد زنده است، حکم دوم نیست (یکپارچه‌سازی اصلاح دور ۲ E)", "REST batch ساخت ۱۰۰٪"),
    ("plan/phase2-execution/audit-round-2/seo-perf.md", "budget"): ("گزارش ممیزی دور ۲ فاز ۲: اندازه‌گیری شاهدی وزن پنل/بسته در برابر سقف‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۲ E)", ("بودجه و بسته را", "بیرون بودجه JS", "۱۷٫۸KB gzip منبع", "رشد JS بخش B/C به‌روز نشده", "۹۰۰KB خام")),
    ("plan/phase2-execution/audit-round-2/wp-woo.md", "capability-second-matrix"): ("گزارش ممیزی دور ۲ فاز ۲: تیتر یافته ماتریس نقش یگانه است، جدول ماتریس دوم نیست (یکپارچه‌سازی اصلاح دور ۲ E)", "ماتریس نقش / meta-cap"),
    ("plan/phase2-execution/fix-round-2/A.md", "coupon_cap_exceeded"): ("گزارش اصلاح دور ۲ فاز ۲: نام شکل رد گارد کوپن پیاده‌شده در هسته است، حکم دوم نیست (یکپارچه‌سازی E)", "seller stamp) rejected 403"),
    ("plan/phase2-execution/fix-round-2/C.md", "budget"): ("گزارش اصلاح دور ۲ فاز ۲: اندازه‌گیری شاهدی حجم بسته در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", "ZIP ذخیره‌ای ۲٫۲۷MB"),
    ("plan/phase2-execution/audit-round-3/security.md", "coupon_cap_exceeded"): ("گزارش ممیزی دور ۳ فاز ۲: نام شکل رد گارد کوپن در شاهد زنده است، حکم دوم نیست (یکپارچه‌سازی اصلاح دور ۳ E)", ("403 `coupon_cap_exceeded` و کوپنی ساخته نشد؛", "`amount=\"NaN\"` هم 403 `coupon_cap_exceeded`")),
    ("plan/phase2-execution/audit-round-3/seo-perf.md", "budget"): ("گزارش ممیزی دور ۳ فاز ۲: اندازه‌گیری شاهدی وزن پنل/بسته در برابر سقف‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۳ E)", ("بیرون بودجه §۷؛ وزن واقعی صفحه پنل", "بسته ۱۲۵ مدخل و ۱٬۱۳۶٬۰۱۵ بایت", "۱۳۷بایتی گیت بودجه JS")),
    ("plan/phase2-execution/fix-round-3/B.md", "budget"): ("گزارش اصلاح دور ۳ فاز ۲: اندازه‌گیری شاهدی گراف JS پنل در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", ("**۱۸٬۲۴۰** gzip، زیر سقف حاکم", "حاشیه گراف JS پنل فقط ۱۹۲ بایت")),
    ("plan/phase2-execution/fix-round-3/C.md", "budget"): ("گزارش اصلاح دور ۳ فاز ۲: همگام‌سازی عددهای بودجه سند یکپارچه‌سازی با اندازه‌گیری شاهدی، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", "عددهای بودجه `integration.md` کهنه"),
    ("plan/phase2-execution/integration.md", "budget"): ("سند یکپارچه‌سازی فاز ۲: اندازه‌گیری شاهدی گراف JS پنل در برابر سقف حاکم README §۷ با مبنای صریح، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۳ C/E)", "حاکم JS ادمین §۷ برابر 18432 بایت است"),
    ("plan/phase2-execution/audit-round-4/qa.md", "budget"): ("گزارش ممیزی دور ۴ فاز ۲: اندازه‌گیری شاهدی حاشیه گراف JS پنل و رچت در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۴ E)", ("حاشیه گراف JS پنل ۱۸۴ بایت", "تراش گراف JS پنل تا حاشیه دست‌کم ۵۰۰ بایت")),
    ("plan/phase2-execution/audit-round-4/seo-perf.md", "budget"): ("گزارش ممیزی دور ۴ فاز ۲: اندازه‌گیری شاهدی گراف JS پنل و وزن HTML در برابر سقف‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۴ E)", ("گراف JS پنل ۱٬۴۵۳ بایت", "۴۴۰ بایت gzip بهتر است", "۱٬۴۵۳ بایت gzip منبع به JS اضافه کردند", "۲٬۰۸۸ بایت gzip از HTML فیکسچر", "رچت JS پنل cap−100 با حاشیه ۱۸۴ بایت", "تراش گراف JS پنل دست‌کم ۱٬۵۰۰ بایت")),
    ("plan/phase2-execution/audit-round-4/wp-woo.md", "budget"): ("گزارش ممیزی دور ۴ فاز ۲: اندازه‌گیری شاهدی وزن پنل و حاشیه JS در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۴ E)", "وزن پنل: زمینه کامل در هر بارگذاری، حاشیه JS ‏184 بایت"),
    ("plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md", "budget"): ("ADR-029/032: اندازه‌گیری شاهدی در برابر سقف قفل‌شده README §7، بازچاپ عدد بودجه مسیر نیست", ("اسپایک فونت `JS-P1-T41` و قفل بودجه فونت", "ADR-032 | مبنای سنجش بودجه JS قالب", "ADR-033 | حسابداری بودجه JS فرانت")),
    ("plan/phase6-execution/audit-round-2/seo-perf.md", "budget"): ("گزارش ممیزی دور ۲ فاز ۶: اندازه‌گیری شاهدی حاشیه بودجه JS در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۲ کلاینت)", "حاشیهٔ ۵۴ بایتی تک‌محصول"),
    ("plan/gate-records/G1.md", "budget"): ("رکورد G1 بستن F: شاهد اندازه‌گیری فونت تحویلی و قفل بودجه ADR-029 در برابر سقف حاکم README §7، بازچاپ عدد بودجه مسیر نیست", ("روی سقف 128KB قفل شد", "قفل بودجه سقف 128KB")),
    ("plan/phase1-execution/task-ledger.md", "budget"): ("دفتر فاز ۱ بستن F: شاهد اندازه‌گیری فونت T15/T28/T41 در برابر سقف قفل‌شده README §7، بازچاپ عدد بودجه مسیر نیست", ("مشتق تحویلی 58976 بایت (subset+clamp", "سقف 128KB و فایل 58976", "مشتق تحویلی 58976 بایت با اسپایک عددی")),
    ("plan/phase1-execution/closure-font-decisions-2026-12-17.md", "budget"): ("گزارش بستن F: قفل بودجه فونت ADR-029 با اندازه‌گیری شاهدی در برابر سقف حاکم README §7، بازچاپ عدد بودجه مسیر نیست", ("قفل بودجه (ADR-029 و ردیف فونت README §7): سقف همان 128KB", "45.0٪ سقف است (حاشیه 72096 بایت)")),
    ("plan/phase2-execution/fix-round-3/E-integration.md", "budget"): ("گزارش یکپارچه‌سازی اصلاح دور ۳ فاز ۲: حاشیه اندازه‌گیری‌شده گراف JS پنل در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (E)", "حاشیه گراف JS پنل 184 بایت است"),
    ("plan/phase1-execution/closure-e2e-fix-h.md", "budget"): ("گزارش بستن H: شاهد اندازه‌گیری باندل CSS و فونت تحویلی پس از اصلاح دو قرمز e2e، بازچاپ عدد بودجه مسیر README §۷ نیست", "باندل CSS: 18 فایل و drift صفر"),
    ("plan/gate-records/G2.md", "budget"): ("رکورد G2 اصلاح دور ۵: شاهد اندازه‌گیری فونت تحویلی و گراف پنل در برابر سقف‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی E)", ("فونت وزیرمتن تحویلی تک‌فایل 58976 بایت", "گراف اولیه پنل 16808")),
    ("plan/phase2-execution/audit-round-5/merchant.md", "budget"): ("گزارش ممیزی دور ۵ فاز ۲ (فروشنده): اندازه‌گیری شاهدی وزن صفحه در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۵ E)", "وزن کامل صفحه حدود ۱٫۸۷ مگابایت gzip"),
    ("plan/phase2-execution/audit-round-5/seo-perf.md", "budget"): ("گزارش ممیزی دور ۵ فاز ۲ (SEO/پرف): اندازه‌گیری شاهدی حجم بسته در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۵ E)", "بسته ۱۳۱ مدخل و حدود ۱٫۲۲ تا ۱٫۲۷ مگابایت"),
    ("plan/phase2-execution/audit-round-5/ux-ui.md", "budget"): ("گزارش ممیزی دور ۵ فاز ۲ (UX/UI): اندازه‌گیری شاهدی فونت تحویلی در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۵ E)", "وزیرمتن Variable subset+clamp، 58976 بایت"),
    ("plan/phase2-execution/fix-round-5/C.md", "budget"): ("گزارش اصلاح دور ۵ فاز ۲ (C): اندازه‌گیری شاهدی CLS در برابر سقف spec، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی E)", "هر چهار **CLS = 0** (زیر سقف 0.1"),
    ("plan/phase2-execution/fix-round-5/C.md", "cell-count-549"): ("گزارش اصلاح دور ۵ فاز ۲ (C): ۵۴۹ زیرمجموعه اجراپذیرنبودن از ماتریس ۵۶۷ سلولی قالب‌های فاز ۴–۷ است، شمارش کل ماتریس نیست (یکپارچه‌سازی E)", "۵۴۹ سلول ماتریس بصری قالب‌های فاز ۴–۷‌اند"),
    ("plan/phase2-execution/audit-round-6/qa.md", "cell-count-549"): ("گزارش ممیزی دور ۶ فاز ۲ (QA): 549 زیرمجموعه اجراپذیرنبودن از ماتریس ۵۶۷ سلولی قالب‌های فاز ۴–۷ است، شمارش کل ماتریس نیست (یکپارچه‌سازی اصلاح دور ۶ E)", "549 سلول تا فرود قالب‌های فاز ۴–۷ شاهد"),
    ("plan/phase2-execution/audit-round-6/qa.md", "budget"): ("گزارش ممیزی دور ۶ فاز ۲ (QA): اندازه‌گیری شاهدی حاشیه گراف JS پنل در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۶ E)", "حاشیه گراف JS پنل 124 بایت"),
    ("plan/phase2-execution/audit-round-6/seo-perf.md", "budget"): ("گزارش ممیزی دور ۶ فاز ۲ (SEO/پرف): اندازه‌گیری شاهدی وزن صفحه پنل در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۶ E)", "gzip حدود ۱٫۸۷ مگابایت"),
    ("plan/phase2-execution/audit-round-6/ux-ui.md", "cell-count-549"): ("گزارش ممیزی دور ۶ فاز ۲ (UX/UI): ۵۴۹ زیرمجموعه اجراپذیرنبودن از ماتریس 567 سلولی قالب‌های فاز ۴–۷ است، شمارش کل ماتریس نیست (یکپارچه‌سازی اصلاح دور ۶ E)", ("۵۴۹ سلول قالب فاز ۴ تا ۷ است", "۵۴۹ سلول قالب فاز ۴ تا ۷ باز است")),
    ("plan/phase2-execution/audit-round-6/wp-woo.md", "cell-count-549"): ("گزارش ممیزی دور ۶ فاز ۲ (WP/Woo): ۵۴۹ زیرمجموعه اجراپذیرنبودن از ماتریس بصری قالب‌های فاز ۴–۷ است، شمارش کل ماتریس نیست (یکپارچه‌سازی اصلاح دور ۶ E)", "ماتریس بصری ۵۴۹ سلول فازهای ۴–۷"),
    ("plan/phase2-execution/fix-round-6/E-integration.md", "budget"): ("گزارش یکپارچه‌سازی اصلاح دور ۶ فاز ۲ (E): حاشیه اندازه‌گیری‌شده چانک‌های JS پنل در برابر بودجه‌های حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (E)", "Picker/tools/apply JS headroom is thin (16–47 bytes)"),
    ("plan/phase2-execution/fix-round-9/A.md", "limit-cap"): ("گزارش اصلاح ریز دور ۹ فاز ۲ (A): سقف نمایش صف دسته‌های مسدود در قرارداد core است، حکم limit مسیر README §۷ نیست (یکپارچه‌سازی E)", "blockedQueueView(actorId,isAdmin,limit=50)"),
    ("plan/phase2-execution/fix-round-9/B.md", "limit-cap"): ("گزارش اصلاح ریز دور ۹ فاز ۲ (B): سقف نمایش صف دسته‌های مسدود در قرارداد core است، حکم limit مسیر README §۷ نیست (یکپارچه‌سازی E)", "blockedQueueView(int $actorId, bool $isAdmin, int $limit = 50)"),
    ("plan/phase3-execution/audit-round-1/merchant-advocate.md", "budget"): ("گزارش ممیزی دور ۱ فاز ۳ (حامی فروشنده): ارجاع شاهدی به سنجش p95 روی فیکسچر ۷۵۲ در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۱)", "EXPLAIN/p95 روی فیکسچر"),
    ("plan/phase3-execution/audit-round-1/qa-test.md", "budget"): ("گزارش ممیزی دور ۱ فاز ۳ (QA): نبود تست هم‌زمانی سقف انتظار و p95 شاهد نقص است، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی اصلاح دور ۱)", "نه سقف انتظار 100/150ms"),
    ("plan/phase3-execution/audit-round-1/seo-performance.md", "budget"): ("گزارش ممیزی دور ۱ فاز ۳ (SEO/کارایی): نقل سقف‌های حاکم README §۷ به‌عنوان معیار سنجش T30، حکم بودجه دوم نیست (یکپارچه‌سازی اصلاح دور ۱)", ("p95 ≤ 250ms", "کوئری و سهم core")),
    ("plan/phase3-execution/audit-round-1/wp-woo-senior.md", "budget"): ("گزارش ممیزی دور ۱ فاز ۳ (WP/Woo): ارجاع به سقف چانک بک‌فیل در شاهد نقص، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی اصلاح دور ۱)", "کاتالوگ >۱۰۰ محصول"),
    ("plan/phase3-execution/fix-round-1/E.md", "budget"): ("گزارش اصلاح دور ۱ فاز ۳ (E): اندازه‌گیری شاهدی p95 harness فیکسچر ۷۵۲، بازچاپ عدد بودجه مسیر README §۷ نیست (یکپارچه‌سازی اصلاح دور ۱)", "p95 تا 83ms پرید"),
    ("plan/phase3-execution/audit-round-2/merchant-advocate.md", "budget"): ("گزارش ممیزی دور ۲ فاز ۳ (حامی فروشنده): شاهد پذیرفته بک‌فیل/پروب در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۲)", "بک‌فیل ۱۵۸تایی با قطع وسط چانک دوم"),
    ("plan/phase3-execution/audit-round-2/seo-performance.md", "budget"): ("گزارش ممیزی دور ۲ فاز ۳ (SEO/کارایی): نقل سقف‌های حاکم README §۷ به‌عنوان معیار سنجش T30 و اندازه‌گیری p95، حکم بودجه دوم نیست (یکپارچه‌سازی اصلاح دور ۲)", ("قفل دفتر تا ۲ ثانیه می‌تواند p95 را بشکند", "p50=17.392ms/p95=19.358ms", "بودجه §۷", "p95 ≤ 350ms روی ۷۵۲ است", "کوئری فروشگاه ≤۶۰ و سهم core ≤۳۰", "همین می‌تواند p95 کاتالوگ")),
    ("plan/phase3-execution/fix-round-1/E-integration.md", "budget"): ("گزارش یکپارچه‌سازی اصلاح دور ۱ فاز ۳: اندازه‌گیری شاهدی p95 harness در برابر سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۲)", "search-iphone17"),
    ("plan/phase3-execution/fix-round-2/B.md", "budget"): ("گزارش اصلاح دور ۲ فاز ۳ (B): اندازه‌گیری شاهدی p95 سرتاسری/MySQL در برابر سقف‌های حاکم README §۷ با ستون بودجه ارجاعی، بازچاپ عدد بودجه مسیر نیست (یکپارچه‌سازی اصلاح دور ۲)", ("در p95 کل کاتالوگ ~۱۳ms جا می‌شود", "p95≤250", "p95≤350", "MySQL لایه کوئری (۵۰ اجرا)", "12.058ms", "سقف compute")),
    ("plan/phase3-execution/fix-round-1/D.md", "canonical-sequence"): ("گزارش اصلاح دور ۱ فاز ۳ (D): نقل توالی حاکم 00/03 §5 به‌عنوان شاهد پیاده‌سازی T29، حکم دوم نیست (یکپارچه‌سازی اصلاح دور ۱)", ("ترتیب ثابت حاکم", "attr_{slug}", "s, brand, attr_storage", "min_price, max_price, in_stock")),
    ('plan/phase3-execution/audit-round-3/merchant-advocate.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', ('- **ویرایش گروهی/ایمپورت و کش زیر بار: زنده ثابت شد.** bulk-edit قیمت/موجودی ×۳ تا ایندکس و جستجو، CSV درج ×۲ + آپدیت با SKU تا ایندکس و جستجو، هر دو در 94/94. stampede صدتایی هر د', 'هیچ نقص فروشنده\u200cای اثبات نشد. مانده\u200cهای صادقانه E که نقص محصول نیستند: در کرشِ دارنده کش در حالت transient، p95 \u200f588ms از بودجه بالاتر است ولی ۹۶/۱۰۰ پاسخ degraded بدون خطا برگشت (')),
    ('plan/phase3-execution/audit-round-3/qa-test.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '4. **stampede حالت transient در holder-crash از بودجه p95 رد شده** — `stampede.json`: p95=588ms (و cold \u200f299.9ms) در برابر سقف انتظار 150ms؛ خود E هم «p95 over budget (degraded mod'),
    ('plan/phase3-execution/audit-round-3/seo-performance.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', ('مرتب\u200cسازی\u200cها؛ p95 \u200f9.8–12.8ms. فست/popularity هنوز temp/filesort روی', '۷۵۲ دارند ولی داخل p95 کل (~11ms) جا می\u200cشوند — نقص نیست.', 'سرد p95 جستجو ≤14.7ms (بودجه ۲۵۰)، کاتالوگ-۶۰ ≤7.6ms (بودجه ۳۵۰)،', 'سهم core کوئری ≤14 (سقف ۳۰)، بک\u200cفیل ۷۵۲ روی MariaDB \u200f1.24s (بودجه ۵ دقیقه).', '- stampede واقعی ۱۰۰ پروسه هر دو حالت: سرد object \u200fp95=128.7ms و', '\u200fp95=588ms (p50=408ms) و سناریوی سقف degrade \u200fp95=357.3ms transient /', '- شمار کل کوئری مسیر فروشگاه (سقف ۶۰) و p95 سرتاسری REST روی WP زنده', 'artifact چاپ شده. با حاشیه فعلی (p95 تک\u200cرقمی تا ~۱۵ms) ریسک پایین است.')),
    ('plan/phase3-execution/audit-round-4/merchant-advocate.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '- ماندهٔ دور۳ (کرش دارندهٔ کش transient، p95 \u200f588ms) بسته شد: 100-proc هر دو حالت p95 \u200f≤311ms (<350)، سقف\u200cها حفظ شد.'),
    ('plan/phase3-execution/audit-round-4/pm-atomic.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '- **stampede (T27):** بسته — transient کرش p95 \u200f311ms'),
    ('plan/phase3-execution/audit-round-4/qa-test.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '2. **stampede transient:** holder-crash \u200fp95 از 588 به **311ms** (cold \u200f186.9، degrade_cap \u200f309؛ هر دو حالت <350) با سقف\u200cهای هم\u200cزمانی/نرخ حفظ\u200cشده. دم max \u200f694ms هنوز هست ولی p95 دا'),
    ('plan/phase3-execution/audit-round-4/seo-performance.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', ('کرش دارنده transient \u200fp95=588ms بالای بودجه کاتالوگ ۳۵۰ms.', 'exit 0، خطا ۰ در هر ۶ سناریو) — همه p95 زیر ۳۵۰ms:', 'با p95 تک\u200cرقمی تا ~۱۵ms درون\u200cپروسه\u200cای ریسک پایین است.')),
    ('plan/phase3-execution/audit-round-4/ux-ui.md', 'rate-value'): ('گزارش ممیزی/اجرا: ذکر شاهدی نرخ در یافته، حکم نرخ دوم بیرون 00/04 §5.4 نیست (اصلاح دور ۱ فاز ۶)', '2. بهبود اثبات\u200cشده اپراتوری: degrade دیگر خاموش نیست — لاگ throttleشده (۱/ساعت/پیام) + مقادیر داوری\u200cشده گارد قالب (`jaamstore-core.php`)؛ 404 متناوب جستجو ریشه محیطی داشت (realpath'),
    ('plan/phase3-execution/audit-round-5/seo-performance.md', 'rate-value'): ('گزارش ممیزی/اجرا: ذکر شاهدی نرخ در یافته، حکم نرخ دوم بیرون 00/04 §5.4 نیست (اصلاح دور ۱ فاز ۶)', '- تروتل error_log قالب (۱/ساعت) سربار لاگ را کم می\u200cکند.'),
    ('plan/phase3-execution/audit-round-5/ux-ui.md', 'rate-value'): ('گزارش ممیزی/اجرا: ذکر شاهدی نرخ در یافته، حکم نرخ دوم بیرون 00/04 §5.4 نیست (اصلاح دور ۱ فاز ۶)', '3. لاگ گارد قالب throttleشده (۱/ساعت) — تشخیص\u200cپذیری اپراتور بهتر، بدون نویز.'),
    ('plan/phase3-execution/fix-round-3/FLAKY.md', 'rate-value'): ('گزارش ممیزی/اجرا: ذکر شاهدی نرخ در یافته، حکم نرخ دوم بیرون 00/04 §5.4 نیست (اصلاح دور ۱ فاز ۶)', 'throttled 1/hour/message (all callers are guard degrades).'),
    ('plan/phase3-execution/fix-round-3/STATUS.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', 'Three prior transient runs also all p95 ≤318; earlier runs'),
    ('plan/phase3-execution/fix-round-4/STATUS.md', 'rate-value'): ('گزارش ممیزی/اجرا: ذکر شاهدی نرخ در یافته، حکم نرخ دوم بیرون 00/04 §5.4 نیست (اصلاح دور ۱ فاز ۶)', 'in `jaamstore-core.php` under the same 1/hour transient'),
    ('plan/phase4-execution/audit-round-2/seo-performance.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '2. **header-search هنوز مشتاق روی همهٔ مسیرها:** بزرگ\u200cترین ماژول (~5.7KB gzip خام) در `main.js:20` ایمپورت و preload می\u200cشود، حتی صفحات محتوایی/تسویه که جستجوی زنده لازم ندارند. اصل'),
    ('plan/phase5-execution/C.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '- `assets/js/archive-filters.js` (جدید، gzip \u200f۷٫۵KB): فقط `GET /catalog?context=catalog` (s→q، دسته از مسیر، page از مسیر؛ هرگز limit/view، بدون endpoint قطعه)، URL کانونی با ترتیب'),
    ('plan/phase5-execution/audit-round-2/qa-test.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '(`Phase3Fix2BTest.php:537`، \u200fp95 سرد ۴۶۴ms > بودجه ۲۵۰ms) و JS'),
    ('plan/phase5-execution/audit-round-2/seo-performance.md', 'per_page-cap'): ('گزارش اجرا/ممیزی: شرح باگ تاریخی مقدار درخواستی picker، قرارداد حاکم نیست (اصلاح دور ۱ فاز ۶)', '4. **روزانه سقف/کش**: `MAX_ROWS=500`، کوئری `posts_per_page=501` (پروب'),
    ('plan/phase5-execution/audit-round-3/merchant-advocate.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', 'بازسنجی p95 — بدهی ثبت\u200cشده با مالک/مهلت؛ حاشیهٔ ۱۲ بایتی بودجهٔ JS'),
    ('plan/phase5-execution/audit-round-3/pm-atomic.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', 'C9 حساسیت p95 — هر دو با مالک/مهلت، نه PASS. حاشیهٔ ۱۲ بایتی بودجهٔ JS'),
    ('plan/phase5-execution/audit-round-3/qa-test.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', 'C8 رچت اندازه و حاشیهٔ ۱۲ بایتی بودجهٔ JS تک\u200cمحصول هم صادقانه'),
    ('plan/phase5-execution/audit-round-3/software-architect.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', '- حاشیهٔ ۱۲ بایتی بودجهٔ JS تک\u200cمحصول (`STATUS.md` شواهد) شکنندگی واقعی است ولی صادقانه ثبت شده؛ نقص اثبات\u200cشده نیست.'),
    ('plan/phase5-execution/audit-round-3/wp-woo-senior.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', 'C1 دیف بصری/baseline (تعارض مهلتش با جلسه G5 در LEDGER صریح)، C2 پوشش PHP، C3 axe/keyboard و شاهد مرورگری، C4 CWV داده واقعی، C5 \u200fT31/T32، C6 ایندکس کهنه تستی (شمارش واقعی برند روی'),
    ('plan/phase5-execution/fix-round-2/STATUS.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', ('| ۵ | پوشش daily-price.js خطوط ۹۷٫۶۵٪ (گیت پوشش JS سبز)؛ تست capped با ۵۰۱ شناسه (۵۰۰ ردیف، capped=true)؛ برابری DTO برای simple حراج/variable/grouped/inquiry از مسیرهای واقعی کارت', '- حاشیهٔ بودجهٔ JS تک\u200cمحصول فقط ۱۲ بایت است؛ هر افزودن بعدی به')),
    ('plan/phase6-execution/E-integration.md', 'per_page-cap'): ('گزارش اجرا/ممیزی: شرح باگ تاریخی مقدار درخواستی picker، قرارداد حاکم نیست (اصلاح دور ۱ فاز ۶)', '3. تری `ids` را رشته می\u200cفرستاد و picker پیشنهادها `per_page=8` می\u200cخواست؛ هر دو با قرارداد catalog-client رد می\u200cشدند'),
    ('plan/phase6-execution/audit-round-1/qa-test.md', 'per_page-cap'): ('گزارش اجرا/ممیزی: شرح باگ تاریخی مقدار درخواستی picker، قرارداد حاکم نیست (اصلاح دور ۱ فاز ۶)', 'یکی در خود `plan/phase6-execution/E-integration.md:48` است (`per_page=8` در شرح باگ تاریخی). بقیه عمدتاً اسناد ممیزی فاز ۳/۴/۵ و `plan/00-.../08-...md` (ازپیش\u200cموجود).'),
    ('plan/phase6-execution/audit-round-1/seo-performance.md', 'budget'): ('گزارش ممیزی/اجرا: اندازه\u200cگیری و ارجاع شاهدی به سقف حاکم README §۷، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۱ فاز ۶)', ('`GET /state`. یعنی ۴٫۱KB gzip + یک درخواست REST خصوصیِ بدون کش، روی هر صفحه از', '5. اصلاح اعداد بودجهٔ E (۱۵۰ بایت + روزانه) و گزارش JS وو مسیر سفارش.')),
    ('plan/phase6-execution/audit-round-3/pm.md', 'per_page-cap'): ('گزارش ممیزی دور ۳ فاز ۶ (PM): شرح نقص تاریخی مقدار درخواستی ریل wishlist در گزارش یکپارچه‌سازی، قرارداد حاکم نیست (اصلاح دور ۳ فاز ۶)', '`fix-round-2/integration.md:34` مقدار تاریخی `per_page=8` در شرح'),
    ('plan/phase6-execution/audit-round-3/qa.md', 'per_page-cap'): ('گزارش ممیزی دور ۳ فاز ۶ (QA): شرح نقص تاریخی مقدار درخواستی ریل wishlist، قرارداد حاکم نیست (اصلاح دور ۳ فاز ۶)', '`per_page=8`, server allows 24|60'),
    ('plan/phase6-execution/audit-round-3/synthesis.md', 'per_page-cap'): ('سنتز ممیزی دور ۳ فاز ۶: شرح نقص تاریخی مقدار درخواستی ریل wishlist، قرارداد حاکم نیست (اصلاح دور ۳ فاز ۶)', 'historical per_page=8'),
    ('plan/phase6-execution/audit-round-3/seo-perf.md', 'budget'): ('گزارش ممیزی دور ۳ فاز ۶ (SEO/پرف): اندازه‌گیری شاهدی JS وو مسیر سفارش در برابر ردیف حاکم README §7، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۳ فاز ۶)', '76,886 بایت gzip'),
    ('plan/phase6-execution/audit-round-3/wp-woo.md', 'budget'): ('گزارش ممیزی دور ۳ فاز ۶ (WP/Woo): نقل ردیف حاکم README §7 و اندازه‌گیری شاهدی JS وو مسیر سفارش، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۳ فاز ۶)', ('«≤۲۰KB قالب (+JS وو جدا گزارش)»', 'JS قالب 11880 زیر سقف ۲۰KB', 'JS وو مسیر سفارش 76886 بایت gzip')),
    ('plan/phase6-execution/audit-round-4/pm.md', 'budget'): ('گزارش ممیزی دور ۴ فاز ۶ (PM): اندازه‌گیری شاهدی JS وو مسیر سفارش در برابر ردیف حاکم README §7، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۴ فاز ۶)', 'معافیت JS وو/jQuery مسیر سفارش (76886 بایت gzip سبد/تسویه)'),
    ('plan/phase6-execution/audit-round-4/seo-perf.md', 'budget'): ('گزارش ممیزی دور ۴ فاز ۶ (SEO/پرف): اندازه‌گیری شاهدی JS وو مسیر سفارش در برابر ردیف حاکم README §7، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۴ فاز ۶)', '76,886 بایت gzip'),
    ('plan/phase6-execution/audit-round-4/wp-woo.md', 'budget'): ('گزارش ممیزی دور ۴ فاز ۶ (WP/Woo): اندازه‌گیری شاهدی JS وو مسیر سفارش در برابر ردیف حاکم README §7، بازچاپ عدد بودجه مسیر نیست (اصلاح دور ۴ فاز ۶)', 'JS وو+jQuery مسیر سفارش 76886 بایت gzip'),
}
# BEGIN allowlist-line-hashes (scripts/refresh-allowlist-hashes.py)
# اثرانگشت = sha256 خط کامل (strip)؛ زیررشته به‌تنهایی معاف نمی‌کند.
ALLOW8_LINE_HASHES = {
    ('plan/README.md', 'capability-matrix-mention'): ("06cae3760145f398701935b37011bbe2cc095c4df0c0088caa4a7c988490a715",),
    ('plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md', 'capability-matrix-mention'): ("58365886b66c4d90f2506ee6c624905892251a76069c7073ad26273afd861c8f",),
    ('plan/ORCHESTRATOR-LOG.md', 'capability-matrix-mention'): ("85645bd50e54ab57fb4593c63345ad7560f334bd886dd1d2d6659784dc0aaf48",),
    ('plan/ORCHESTRATOR-LOG.md', 'budget'): ("fd49e4556fb01699841ede45bcbcb0d184c0a3432fd7a51247ce6aaf9d1b721c", "ab0de053a8df92abf35aa0e8d420ebf18e3eb023d027c01347bde905337560ff", "f0f9e87bba5bcd9b76127bd674013821e2e31eef12272bf00b507ecd75540f77", "163c402d15a4e768df8fced3b33448732cb4eac53165dee4ec442f7cc85f030d", "1f7bdaf0a32a64ed8944b5acba44c2fccc234691e63fb09d392157e7554add07", "31a0c19de6d0882b92f730744b617bca109cb23e786d95c544e5fcd0aecdce07", "f726410755ec25a44b33127e3189dd75199688d8dd8e1c129bd26535ad0a7d9c", "5ac9147592d6b261da68cdc5391c346502b948114d1a85a7ab57a18d36bbc4dd", "8d7894c975cacc1a39d7dab10b9dbeaed0386f6260c3449b01532dee7dc870c6", "97e7d1239168ee4023d3bf46b66e3bf410d43f1b6ccb6566b3343f94ebcc7776"),
    ('plan/ORCHESTRATOR-LOG.md', 'coupon_cap_exceeded'): ("caa82df6d0e58b9bd0eaf19e8175882fd07fcc20815f63d0d7729f09da78839a", "280e316a992e89984451083c6df571e0d61d0f5911529db6ff1a49912b30cc5d", "563c22f904651e2c2e333ab7810100f1ea39d2e16012cfb67d020625aaf73651"),
    ('plan/ORCHESTRATOR-LOG.md', 'cell-count-534'): ("ab0de053a8df92abf35aa0e8d420ebf18e3eb023d027c01347bde905337560ff", "f726410755ec25a44b33127e3189dd75199688d8dd8e1c129bd26535ad0a7d9c"),
    ('plan/07-phase-7-magazine-and-service-templates/01-jaam-magazine-classic-templates.md', 'budget'): (),
    ('plan/00/page-state-matrix.md', 'cell-subtotal-513'): ("f33d1eb53ac18a952d4034d2ac6fc6d8f6c31d8fef52fd69a4667bf5a7698a59",),
    ('plan/00/page-state-matrix.md', 'cell-subtotal-24'): ("eab6dfbc3879dcda3b8b94fdf0c8c0b56bed15d63a20bbcb279a1b5d5be186af",),
    ('plan/00/page-state-matrix.md', 'cell-subtotal-30'): ("5cbbc7da21fb8b5aa425306a89e2dd8f6cf1166f8f450e89cd01f653e6c71ce2",),
    ('plan/phase0-execution/qa-pm.md', 'نفر-روز'): ("b786c84c3b99046ed7e902ad080d0dae096bd956690eee7e9812e1409551c97c", "ad3e3657ec79185b2d1b952bcc739a3008f8b1dd037b861a84c018209dfbe400"),
    ('plan/phase0-execution/qa-pm.md', 'coupon_cap_exceeded'): ("ad3e3657ec79185b2d1b952bcc739a3008f8b1dd037b861a84c018209dfbe400", "12e1e0182104ab243b98edfbdeadfaab4143a5fc02d2f127c99f2cbc9a9e5d0a"),
    ('plan/phase0-execution/FINAL-REPORT.md', 'capability-matrix-mention'): ("c52cb66e95b02e6489a051d4aa5d73954b97466cb342f5174f3888a255271e2c",),
    ('plan/phase0-execution/threat-model-signoff.md', 'capability-matrix-mention'): ("284245361a25a42821ad96bda653b5c972f853236d7ae62856c83481c99dada8",),
    ('plan/phase0-execution/threat-model-signoff.md', 'capability-second-matrix'): ("284245361a25a42821ad96bda653b5c972f853236d7ae62856c83481c99dada8",),
    ('plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md', 'capability-matrix-mention'): ("9aa4c4a063e6148058b69dcfad5ba3d7f87a9d1ad63d46960d374dc2fe45a5c4",),
    ('plan/phase0-execution/qa-pm.md', 'capability-second-matrix'): ("12e1e0182104ab243b98edfbdeadfaab4143a5fc02d2f127c99f2cbc9a9e5d0a",),
    ('plan/00-discovery-and-architecture/07-migration-launch-and-rollback.md', 'budget'): ("fd610e89bd8dac6e844c237854ffa288f9fd42a30da2a3cbf6f40ce9c2b87930", "b5dfab8b837ae30efcae00c97da376951bdd884a8ce406eef4ce52473bdaea5c", "43b57a18939edb9c946366fbcda9bcdb34db0e5ee303df3321e940651d2c4937", "f2556140f2925a00e31cf7419541b546c96b407baa4f6f56aee8b57d6f143bbf", "a25e30fc7727dcac7810129498fbe7e1e0a9f92c902fd757f23311127f14d7ff", "926cb5369c0f873743ecd28bf645ad907bcade1648d146231d46249be1f8fb37", "02f99ebb6bca32d3e56efd340c756e46c91442fd298000eb0454d2ff797f6e62", "785b8274fed94593333a6e01f89e8f0da5f3eb1f5e07a700c2858220bc1ea659", "8f0894118b9d4a4f032357197cafcf082ca9b62799276adb9f7ceaf4626d75cb", "4f0ee2baa6e317c961e6221842c16e3aba6ec0ecb3432509b781e4601628cc24", "d34a9929e5c743a20ea9b8ba052330b59f330882ce1e6335a40d0f9f9052c863", "25245489f9ecbd4f61e141a1df1a9464bd72703b99f894a80537f21aac11fecf", "9d816fbab593be3a7e5c728470a3a9b278eddcbe8e6fd53a9be0c288a2dfcad4", "f12f2b0d86a69cc1f4a062e6507c9b6055839c89a43ef6879491e28646d2ff1d", "622569b50724ba2280c55da8206ab0df772f5c7642444bb24fa8d77c7a8d2813", "6ee2ca82949be1841152cba860c39af056d3f6843b459af2b749a76d64665ec2", "cac9cd7604e68480bdae309d4bdb75f5fdaade10ad57131b4afd2e2a0e706e4b", "991f00794a9d43a9d52ae5eabf708302a56e22ed4763e55bff10740bc61a76b9", "c111e1e27f5f036a0cf04cbe7f140be5416173541f48e4b7c9520cde3a985407", "af87080b0250995ba494884b98f379f3d85ed3e3a527308627f4a5081f502024", "e38d206cfd0a79952284216878547a5e2168a22c50d179427f8c66dc747dbf1f", "dd92bb653ac91fad7defc3ef6743bce7c434de7444ee2a2ac20f35aa53f615cb", "ffa036459d61ee752b5bd2c64984bdea59e49d2de155fb52f5c753a99aa3f7c9", "d7436307edf5a664681ecdd7334af8dabe5b0592d42b72dd22539de6d80f0840", "59ec190507a92d93fce6c12810773f6cc88816847d3ad7a26c6e6f5c139418b9", "19717a3b5d40457eb6406cbce6575af4c5c637f547850433b34d6d5bcf4b55f9"),
    ('plan/00-discovery-and-architecture/04-contracts-and-data-model.md', 'budget'): ("b74fca69f93394d8d6a0768ec65aa528c6c0cf88f7858e6af02ab9cb7eb8c24b",),
    ('plan/phase0-execution/wp-woo-contracts.md', 'canonical-sequence'): ("55809f511f5e68fd19bf66c14aef3d259d29739fea77cca9887fdbf58d90e390", "0d5882e1365fb2cf4f248c654ce8471c7bdc7fd56aef29341de122d75f9b1498"),
    ('plan/phase1-execution/audit-round-1/seo-perf.md', 'budget'): ("8b29f4452ca14decaceeb591f8130223836f0a483b9a15c1e73831c7df07a063",),
    ('plan/phase1-execution/audit-round-2/seo-perf.md', 'budget'): ("cb0d7618901b7a1a073751d8213b9372a6c7beab1d28ab127fc984cb22b657d1", "ac9164892e5c4f21bc349e60fe3734184112df22df579fe0bc7ffd2ba38bf53c"),
    ('plan/phase1-execution/audit-round-3/seo-perf.md', 'budget'): ("97bd9d1a17dd881f7c39658f6f012b94bf778ba93aa45865dbad46ee7e3acdd4", "aa4200ec0dfadefaa23845e031c1e342c43ad580f1ff965d8cc23a474b054cae", "218df8bf80b52cc99f01a740b30ae3b78fc20275fb9f24a7b8ac5f73fda1f3a2", "a59757e131300846eb7cd968944eed441f1068a61a1f4424d544e0ae900a2630", "03532194bfc2c458b19091957c94fa763f5048d7da0d660ded6ba0eae096add4", "247efbda66c5a147ca211a0b38a9974d41fffc7e924a4e1c44aa6f5f456921bb", "252a3ff4d12a41739c09d793c6eaa1a658fd5aa05605e471d3093638ea960083", "ab32c87f1a1d94b3d35eecf887bda5850cf611b519c4e8d663db6188e7ac2148", "801bd2d305dce779d02e5465423117a3851b730eb704a933aa68796a82703840", "550fa15036f00ea7bc803cf203cadd021fecd3a1eec1bed524dcb0dc9e84f834", "770bbc4af6b6d0432c5070a4d3e6df67dbc9d8f3d3ae19336a6fe0f9c52de3eb", "687e64b9b3e3fc37fbf7a4800a3ebb5ec96251753953f1f45c4800d8aa102fb0", "588e2d218fe6da75c890f8a135e5b4632b3033e379b4f8fa73583e879709ea3b", "4341344d6619e1bc67bcfd94c8e07b8f776479bbe67ce141f2d90959847b7cb0", "8746728366c8ac73ad7cfbcea64a04b0abf90372ab820c1e1e801207adf40e6f", "836524fb437e8ffa6747ee02fb150386c3705ff0c6a08a6d9a6d6a94382484ec", "dbe63fc7b9e16acdb9692c0cab7279705a51335abf5e2e6057f4bddbf1244369", "42c3d5d2709a2331b76c60be0aef7c52b11db65150c672df6cb68726118e1db4", "2a7bd45d533f8c69a91a2421ecc6e2dde38982fcb7485cf51bca8efa70c62b93", "1b7bad7631939108806c8686bd0dd166712205ab3e5c383ac6c468a4e45510fb", "c8a3b03fc272bbd89fd65d168f45df141ccb8bd0decf3c3cca660f36059ca41d", "b427c58946bd0447155b4571ef0ffe52b673551c0e8658222ad3e2f63308e2a6", "23b325a2edf9c8e9b0a9f8e2f670888928663c1fa7c21d4fa1ac15f34ee1ea1d", "7e7adeb867c6ef6b10c19d745c7a077796738586f25c2187dc45fad80040b984", "b5b49e91ae4fb3ac1601a751529e272466a55e643efef556890d678adbf11c56", "f20f8a7541cfd533636aea3d527ac999ea8916006504deacdcfcc297a9e12b38", "fa127a2e1699782d31bf08394ffa1598dcf9560ecde0fe254c44fccbda908e89", "c48409a7d6a0c4cfaa3bec4ed88875807b94f50888e4cbe3d19c5982d0f32754", "8884d3589ef5ede042a2dc5a36b124262c8d0a491e6179b77b1fb1583440b32e", "53833c88d9350e5607d6741459dfb080137a921aebfd8519b9d7455f0364a505", "8f57fce5fa6e2c17caa81627d205b9c1e0798246ed2a1e97417bdcdc3ea6c12d", "883d3ca9ed965bdf400009de3ca911c47cb00cd55e79c872352a3cdfc730d82a", "29a31965582a6ec4a3bd79c4ea1915038fcb0c3a8f3f423f787b4b5e53e2957d", "1c347886c533ca6d740660fdbbd2932e273136803fa23f0f8fc15f420d718797", "40b38e84fd46f8bdd5fda52b14e76e86e8a20cd9b55a4194dec4776864a38aa4", "9bac3bad6206b3f2a70ee3055d790106efdfbc4857b63dbe43708c1d578d99df", "cad08e920adc7e1f5d8cb062a1f85d4670ab886fad42f2fa8decc97c0aad0225", "939059ee057524e7ba61ea4ae904ba70f3c5bc24ec1b0f783f113a0b8f8582d9", "ab2ee1e0109b5dbe50cab7ee227877508bacb7682eca10c40b2d8e6923ee83a5", "cf6f294c589ede259b1d398e3da832bcc13522946099a67c3792286805a68bbb", "fe82f7e75d1a7bae364851eb923e1925532b82c0f4330b2537ce67fe8a83cbe9", "70400b52df9cf0363491081696e07016735cbb749d7b305f4487e75ac5868ed6", "2cfcfe5ad3f1b88cb4f1e8f1aa203e1487a28811be4f632711340d73dde117a0", "5be3345616c77b88f8ff86da6cc99ac1bfd120bae835a2be3602a8b3b832f3f2", "fb9a926024603891fe500c6a18ab7633793c37f81bffebe655e3d56b4187f5e6", "60b52e25e828307beb10390f836bfa42d131b97bec12deef5cbe456016c00a4c", "e487d9784248ffe3125b577054c22efd040d153eeb2a1f17401a64f9785efff7"),
    ('plan/phase1-execution/fix-round-3/B.md', 'budget'): ("7a57592c46c78a238ae17634f36f07ec985d67f90fe0fb5ea3ca94ef30d23ef9",),
    ('plan/phase1-execution/audit-round-4/seo-perf.md', 'budget'): ("86eb985c5ee92cd72df3f91676bfe8a5832e89269ad41969a42e53ee2f9f4070", "38085cdccf5fd0b449c5481bca0f339ea520dc8c3a4114dc4e79a226abe508f4"),
    ('plan/phase1-execution/fix-round-4/A.md', 'budget'): ("274d9895a67dc82b70d6a2be8abdfb4e5afd2c0e8e1fdcbf4088787a50502ce4",),
    ('plan/phase1-execution/audit-round-5/seo-perf.md', 'budget'): ("5b179838f4152f0740cd96e3bc8e13481b05bc6a5fa2a9df4351fb6b36733a54",),
    ('plan/phase2-execution/builder-B.md', 'budget'): ("b4f724931a16b36191482fbf47c6634ac279111dd5681b2a754d3f44e69d11fd", "e483a7a652f84e1c86b68a527b908b1f9e65a05abe6a9ef7ee264fb6ff54db36", "eea83d1ce7012b64ebc21b6fe0c6b312298bbfa51bba78f04312b4118ef827da"),
    ('plan/phase2-execution/audit-round-1/seo-perf.md', 'budget'): ("ac888eab578cd4c25ff930ff01c4f398692f210e277681a549475c1bf70f07d1", "c666cf174a32fd6654e2599bc6c23fd2389120239caa840bb3651ee8b765a4f2", "a655ca286477f0e1f98270ada89d288e53d6ec0b897d6a30b8aafafceac1ee39"),
    ('plan/phase2-execution/audit-round-1/wp-woo.md', 'capability-second-matrix'): ("c202aefa1cad064742f6eb3691effc82f8d4f49a05184155c745520957d180b4",),
    ('plan/phase2-execution/fix-round-1/A.md', 'coupon_cap_exceeded'): ("6c908a92ec8699112a8c4c0a7441ed742545bc62907d3b0d2c1997ac7c772e74",),
    ('plan/phase2-execution/fix-round-1/B.md', 'budget'): ("16990bfb9c7bde94ba2605eaadf6aac54b7f820f17e58221293eb51bc10f58f4",),
    ('plan/phase2-execution/fix-round-1/C.md', 'budget'): ("523e23c91c7a01cd5b8f9716131c83e087043b3f2564c25a436972b702982117",),
    ('plan/phase2-execution/audit-round-2/security.md', 'coupon_cap_exceeded'): ("ced322914aa29f965239181f9098ed39c56a2706c4465475ab57386e1355ae18",),
    ('plan/phase2-execution/audit-round-2/seo-perf.md', 'budget'): ("4315f81d045a180f06c2200d2ed4552f1f297656ee23b9fb02d853179d03f0ae", "56a83825166e17409c6466f207dd2b65bab0bdc73de309443a17c44ab7c3855a", "0b3669dd28272939ab60405c74e2b2ca5d909b03654dfe52a2265d96e2458077", "e6a4a38b740ddcceb164d37b8bc50a365a22bc273116d3a59f6fb00990047808", "5bdb04fdf9347b2bd6aafa07d164e4339cd9f69ba5b44e0412b21142a645bcf5"),
    ('plan/phase2-execution/audit-round-2/wp-woo.md', 'capability-second-matrix'): ("8b44f75dc72f49af650c2e6d3c990a8c217b073d7904bd227aaecc4b0ac73438",),
    ('plan/phase2-execution/fix-round-2/A.md', 'coupon_cap_exceeded'): ("fc079ab4cf007cfc0b47a4bf7a48157fb5e3862e8efe1dd9540c51a2e276a09b",),
    ('plan/phase2-execution/fix-round-2/C.md', 'budget'): ("44e613a447e05b50d746a46e9decf0de43be9d739ad693e7a11d8d1b130529dc",),
    ('plan/phase2-execution/audit-round-3/security.md', 'coupon_cap_exceeded'): ("0d30b5b68d3fad6d5c11a8585ccfdf562589a8b54bfe3d82a7d08f6cdb8426c0", "27bea9ab713bfba434c283c3417162c2e4dd4d3ce6732671900f740fab1a71be"),
    ('plan/phase2-execution/audit-round-3/seo-perf.md', 'budget'): ("b1f47529907d7e024a35fc8aee6ac7cefc5a5e706a7e00b8ecaba9cf3d254473", "0ad6526f808c3611143f5a8075c1f90ccfe4c3ae8b1214f3354ed16ca347f821", "3ce47bb9cf9c3337b5e3e63718809cbceb66228d3596b8c0b51ec7f84e9c2eca"),
    ('plan/phase2-execution/fix-round-3/B.md', 'budget'): ("66c470594aeedf7af614558b445ab219f03c6680bfdcd64026191375efd65345", "92256e241c9986bc95eb0c01b3f7a19e4d45273879fbef2a604d5244b7768c83"),
    ('plan/phase2-execution/fix-round-3/C.md', 'budget'): ("d43bcf58e3c1c3775d4f25d21c4b5df1f68f014c32bb64ca652786d4a577576e",),
    ('plan/phase2-execution/integration.md', 'budget'): ("df9f273d4e3f7922d66b943cc2eca3966db252992471550dc8ffcaa8a4d26cef",),
    ('plan/phase2-execution/audit-round-4/qa.md', 'budget'): ("60b79a9e086eb56139fd7a5f60838316e90e553e34dee46e12516e68fbb12b0d", "37864f18b4852b7c6685a20d2b7c5324d92c2a45a95d60d09316dc1704aca628"),
    ('plan/phase2-execution/audit-round-4/seo-perf.md', 'budget'): ("f177b0b512cf947e46cd76f2d7268400794d7e10f8a008a5ffd035e018a2d052", "37ca90ef36c14625b6456c0ba413b5fcddea4d8a69322f2eac469100d5be4fec", "ee1df9b78cc54c4b7b98c294df5234286aaf0a2ca45a931147c8e9bd908ced08", "e5264eb5a6370ca2de49528837cc0116b72ca96c390e9421efc59b6c66322fbe", "e10d22166e6d2c4277212232329757d167d05a5c5ef6ad64db692eb2a7c8b3d7", "dd8769772859b049f02210a52fe6cba14159af8b2829106ea46121e949be14ad"),
    ('plan/phase2-execution/audit-round-4/wp-woo.md', 'budget'): ("9de186aae020bcf8aa8c5346a3b8eef77b5a277287ce7194c72ecafefe29c419",),
    ('plan/00-discovery-and-architecture/08-decisions-risks-and-traceability.md', 'budget'): ("8910e3f2bdcc239e47396c9c71621faaaa6c388bf0670ddfdf4488f263097c42", "229eb21e54b411ac0dc1b3272fc1325ca1fd5483a5376323bc8b5070950c30a1", "5ab81c60cbc9f5c3940ab790f9c63fc9050be78fd7344b84ff82f8b94ffbe627"),
    ('plan/phase6-execution/audit-round-2/seo-perf.md', 'budget'): ("a0c29496b16b13a233ee67d75d4414b6c18bab992593028a4c75b70517268940",),
    ('plan/gate-records/G1.md', 'budget'): ("d0eee40b896331f8dd6f8a82318813861be0043a4dbb213b799bad6d23345dc3", "c8bea1a5fc852f3411c4e61754f8f10dc89e6d582b1ed8b02a8ea3cd4cc2b446"),
    ('plan/phase1-execution/task-ledger.md', 'budget'): ("34896458bc59c6ee725c86847e81dae8263b3b1d1c285f5c6843070b5141f1be", "152c42cdfc839c6be1536431dc2edfaf6a38d7181a0e7d6dc95e4c8a6d6948ae", "2f77e24378b807e994d0171970a2f457ce814e115e24721f9cda368fa3cceb2d"),
    ('plan/phase1-execution/closure-font-decisions-2026-12-17.md', 'budget'): ("cec4bda3e152542c4ed8cbf85493f8ec290ba2f3f07d797599aaf92d8252e4af", "84c8530a69c7b6411aa95c9c8b8ba23e6cbda1ca9a0a955e42f7e26d8d8e16a1"),
    ('plan/phase2-execution/fix-round-3/E-integration.md', 'budget'): ("0db5abe5dd034fdfd690dfbc31ddd8fc04df5218506ac3496bca77dda83a4769",),
    ('plan/phase1-execution/closure-e2e-fix-h.md', 'budget'): ("68f8232b325523c4e58c20b7bad12795fe2d01bdd307082b3eb66e5b17dc9335",),
    ('plan/gate-records/G2.md', 'budget'): ("4a254c781350459f3bdc4bc28e0a67200f3eed761d011a4f92371a9cbc28ec05", "36bc94dadf14fd713c33c70e0937316b67c3efce39825f58f440ab42bb3ebca9"),
    ('plan/phase2-execution/audit-round-5/merchant.md', 'budget'): ("323cacb5a78dacb45ad6c5bb811f19711c76ea23581f4f17a7c377221c65a96c",),
    ('plan/phase2-execution/audit-round-5/seo-perf.md', 'budget'): ("24790fe6adce7076cd440d68c2cdf52d42509fbafcd026258dbbe36346879b82",),
    ('plan/phase2-execution/audit-round-5/ux-ui.md', 'budget'): ("c3937850353b338ea3863e2e6d34c1a2f21c1d39f7929e513c66280a6ecfae27",),
    ('plan/phase2-execution/fix-round-5/C.md', 'budget'): ("9e9e6931256cc2fcd0b235ee7353c71b79ec1bb175a1f185d359020161727799",),
    ('plan/phase2-execution/fix-round-5/C.md', 'cell-count-549'): ("e38fd60e7ff421f9751c04223a6e3258239c2d2ece379df4fab9af4a6230eb26",),
    ('plan/phase2-execution/audit-round-6/qa.md', 'cell-count-549'): ("fbed3b78c1734e505379613ad2f6c99c009848f4e90a29998d99dbaf8636456a",),
    ('plan/phase2-execution/audit-round-6/qa.md', 'budget'): ("0126cce66193033d09c320ceb919ae951826f2cfb4a5775eb1af8220239936ca",),
    ('plan/phase2-execution/audit-round-6/seo-perf.md', 'budget'): ("41b06da2a822aeabce8f903f3c39b26f20f6552603dbf787af00d4fb78fd9b98",),
    ('plan/phase2-execution/audit-round-6/ux-ui.md', 'cell-count-549'): ("24aee32a45dc3a5638d52cf25a90bb65aa86a31d65b2d87ca07c137e5aba9103", "fec093bcaae4b5d6ceb85fc691eea744097256ad96a4ba660123c8a3c20844c1"),
    ('plan/phase2-execution/audit-round-6/wp-woo.md', 'cell-count-549'): ("f8e9172b061eefcaee2af225e183c6b16d26047f20b5cee3cce15ea5d9cb9728",),
    ('plan/phase2-execution/fix-round-6/E-integration.md', 'budget'): ("e90ecc69a1fb86844cd39793f7fc6dae66504b5eadbd45c3ff45cfdbbdb31eb8",),
    ('plan/phase2-execution/fix-round-9/A.md', 'limit-cap'): ("917d42aa3552113c532aec61edcf4b66e1904371bf880e32f09857e956c1c4f9",),
    ('plan/phase2-execution/fix-round-9/B.md', 'limit-cap'): ("9df2912d7af592c369d438ee8ae954048e79a55b02d73229e9ecd5f21921527f",),
    ('plan/phase3-execution/audit-round-1/merchant-advocate.md', 'budget'): ("5ccbf8ad02c76e98a863bc074c50eb7df2ac4de35811625531d0905c142dd4bb",),
    ('plan/phase3-execution/audit-round-1/qa-test.md', 'budget'): ("9bb9dd0dfa15235241df6d56721fa3a76b5804b9ee4cd34a1c6a10010fabbd01",),
    ('plan/phase3-execution/audit-round-1/seo-performance.md', 'budget'): ("e6321dfbf8798e521d2fab52848afeb17626173903fcbbbe0d398f020dfb6c1f", "e464d4c3b26dc82f01d17f39c99374751876d6afcc8e23a9cac08a24ef145671"),
    ('plan/phase3-execution/audit-round-1/wp-woo-senior.md', 'budget'): ("1c3e9a8e5318ea78da4394f0c4fa8a83cdda7758033d97862c6b60ef95d389ba",),
    ('plan/phase3-execution/fix-round-1/E.md', 'budget'): ("bc255e6d3a328034a525f0e6edbca000d88fa11ebca62c603c924424ff52813b",),
    ('plan/phase3-execution/audit-round-2/merchant-advocate.md', 'budget'): ("d97f00545728aaf061f7d95b9940514f9afd7542b6c3806c33135c72ca139b32",),
    ('plan/phase3-execution/audit-round-2/seo-performance.md', 'budget'): ("18dba0042ce564cf52f3ac7c4bdd139aaf034b8571c2683cc1cf9ec5e1f124cc", "1dc7b9d445d20d942e2290418f76d1f31ed3005f9b7d0a76ac7dadf66954e3b4", "4a7ac48f4836a8bfafdc41e836f68694fb75267ea18c98b99361930742783258", "83808ccf8c21c5440ed0663ce5ff07a23d7fd88c6c9187da71755b463089cbdb", "d88ed569cc158a06170e403aa20310e9f56641c8b9b91a3e15acdabefb2d931f", "b4f2472a78d446eaf37cbe2b41596d0a17c0cbef4b6f36720538b5e0d6d5fd91", "41a64b23624532228809fe7428002367fa93a87d7a8969038add4e2813ef3cc4"),
    ('plan/phase3-execution/fix-round-1/E-integration.md', 'budget'): ("0de9c8c7be5842823d4f300d80a113cb46051f0b2c36a1bab7e5b533cdd1f589",),
    ('plan/phase3-execution/fix-round-2/B.md', 'budget'): ("854a869a0c3545698d830f4bdaf8453f8a80b5f26437be8e32a0875725e5bcc4", "2266241bfdbdb51e8e795e20ffa172900d2aac63252f177a2722123852376ae2", "8a9ca1fd0915cf6249d08ba25e8487ec90999df79a2ade65a2bf1fd2f8aef973", "d00018bef13c8513b618f0e57c50af319a1de8838723892e32e33bc8e3a547c4", "639233a9295f1039e69b1241edb6d106d6d59a64b21cca1c2dc240d8634dd419", "90069a71d330abf6af769db71e4c12c1e2cdabba40f0fa6df824acb3cf8b057f", "0b23e920463d5ab24bb50f85df2841f90f688b44c8b5b4af92289c41f2e31320", "d68e6c0da309a2785847e98c1c083394785c97b5dae1eedd443161dc3500d962", "df2b9543e51022f9947c44da1ce78e375c7519aa641ff81a7e6c3cc2060f3a81", "606e9215a86839453a76d4d779c194204a56dece4c10261d4be1fc59eaf2a463"),
    ('plan/phase3-execution/fix-round-1/D.md', 'canonical-sequence'): ("749ca2142cba7dd3bf828123a6d128773215baa52c0b0ea0d0cd80c918bb7e66", "bde3aa642f0e912121e091f713d0f2ec922f3514c719d6fb90610768cbace1e9", "ef3fa02f67ab6eae09a68c955fe9472c2d1c97614902f35ebe8199513d657746"),
    ('plan/phase3-execution/audit-round-3/merchant-advocate.md', 'budget'): ("9e59895f90d07a74464040623c4533cc6f6d582698c9470a2cb22c9249bc3dd7", "0f256f1a9be0ef2eefcde5e595d3392d3a0659be1ea7b08edc5c411b21a48678"),
    ('plan/phase3-execution/audit-round-3/qa-test.md', 'budget'): ("4cc73f3ee2537762cb4271d3c3b5fd924e4cb973b88b6587bb3184800e99c6a6",),
    ('plan/phase3-execution/audit-round-3/seo-performance.md', 'budget'): ("64f84b668e809bb060a7647c7dd67cc19fcbab9508f2178c5645de670abfe5a2", "a723320f4377f5999f4ee060cc9828186c43e8ebafdaf15b937bf62430f0fc5b", "e4a92cf633fdeda475e0bca31c704a19cb36062907259ffec63917bca01ef411", "80d92e163dac7dad5fdcf5d2bf0665566f31c593f05b6e49eb90e64cb9bae160", "48c5fc6ad553507ebc8875b86ef95e5eb4f7a17213302639034277fbeed48083", "ad57736ba02b593d9146a2ce73cb5eb9cbfd678009e26465ebedbc4e84b9e0ed", "9c9f7f49e42e7e5f6743eccb2b642d538bb54034653a10b85ab3fd5b3476b200", "11416330c72aa1af334dbc2658cb8fb3580e09cb041ab996a3271561a1637ced"),
    ('plan/phase3-execution/audit-round-4/merchant-advocate.md', 'budget'): ("4a1d6cece9bb9cf237d8f3310f7f1dc129800ec014989599a26bd19fa6aa35d9",),
    ('plan/phase3-execution/audit-round-4/pm-atomic.md', 'budget'): ("510134f582ce3cc43bd96b5fab9207ee851b3aa8d10c1e5d6967fe25e8bc13be",),
    ('plan/phase3-execution/audit-round-4/qa-test.md', 'budget'): ("19619cd6fab4467c6b03ad2757620bbb12589f9839cae20a2630cf2b22fcb47e",),
    ('plan/phase3-execution/audit-round-4/seo-performance.md', 'budget'): ("344f3bad0742699c63526c8775866ea8c9c12febe7eb57940c82c7a37f5dc24c", "cb8de75a592e83666e9b133fd0d676008f66f13e18db1016f66682b7cba8071a", "15bfcef5c2d61dedad78eae252c8489d1a6f89ea241c5d9e9674d7c99ec1b0ac"),
    ('plan/phase3-execution/audit-round-4/ux-ui.md', 'rate-value'): ("cf10896e781632709153072da5576c33c81dfcf2049f566f4e5866e59bc2f54f",),
    ('plan/phase3-execution/audit-round-5/seo-performance.md', 'rate-value'): ("6adf7789006c7caf8df9805fe78597fdc10fb0a3d31236f9e5d14b7538dcb092",),
    ('plan/phase3-execution/audit-round-5/ux-ui.md', 'rate-value'): ("1e2a31d81fbd7df3d4c75c6b2316c04abf03b419c65dc562e94c7d0e5edda754",),
    ('plan/phase3-execution/fix-round-3/FLAKY.md', 'rate-value'): ("1fd6c281aa8f8587f35cd3dbad901e497b67f36c0d2f04f088e6b5a63ff8eabc",),
    ('plan/phase3-execution/fix-round-3/STATUS.md', 'budget'): ("63b0c203dc73b51e86aa2b3786ffb4e552fdb570a1455a6f9c9715c4c0eca126",),
    ('plan/phase3-execution/fix-round-4/STATUS.md', 'rate-value'): ("43e5f95f8ef7d194a32eddedd1a0476795ea7c5b50706588d53875ac4a3a0ce7",),
    ('plan/phase4-execution/audit-round-2/seo-performance.md', 'budget'): ("9160c9c5ace35a8961506f716090520dc48a9eb10d1647de3541f3eacce194b2",),
    ('plan/phase5-execution/C.md', 'budget'): ("c3a50517930b2681316d9f5a84aeadfb69baca9b9b126ca406d994412295a457",),
    ('plan/phase5-execution/audit-round-2/qa-test.md', 'budget'): ("d4afb99b6c961f8eb731f8b41f4da58c8f7d7372353443b41f0c3b2c5ef06c05",),
    ('plan/phase5-execution/audit-round-2/seo-performance.md', 'per_page-cap'): ("056f96d96f9dbd3694007ae9d887fb6f2642880889c4a37289c4b1fca78aac49",),
    ('plan/phase5-execution/audit-round-3/merchant-advocate.md', 'budget'): ("f4b17ab87978555664af03fad71a795cdf9bc0e91aa73d04848ca4a0fc2852dd",),
    ('plan/phase5-execution/audit-round-3/pm-atomic.md', 'budget'): ("e4ae5c807bbaaf6503b82bb0caaa9bb97639ca9d21b190cd50a6e4fe2d4fcb89",),
    ('plan/phase5-execution/audit-round-3/qa-test.md', 'budget'): ("5fb2536d55cb6c596cf979c8272caa58e3d89dd9cc52b7307f9ec5d1a63ba1f2",),
    ('plan/phase5-execution/audit-round-3/software-architect.md', 'budget'): ("2fb12a73930c1073a2593cfdba5571dcc72d0feea5d6ff859706262cefe4742f",),
    ('plan/phase5-execution/audit-round-3/wp-woo-senior.md', 'budget'): ("c7593183eb0d618f377d899833e5e51b2ed2130b677b145d18636907540ad8bc",),
    ('plan/phase5-execution/fix-round-2/STATUS.md', 'budget'): ("eb6ea7cbce02fdea156ee5f4857d27b32a2e76b4723a2fd077434c3edabcff04", "0e2c331a894e774fbb902ecedc35e57282cc89bba6e1088e4d4e4b6149494148"),
    ('plan/phase6-execution/E-integration.md', 'per_page-cap'): ("55d8b0bef72e0ee081e00a939e40563103ef08b9d1025cc1a1dd939dca77d83d",),
    ('plan/phase6-execution/audit-round-1/qa-test.md', 'per_page-cap'): ("5475434e90362394cc2753afb43a14ad2aac93b5229ce910c765091fd153c505",),
    ('plan/phase6-execution/audit-round-1/seo-performance.md', 'budget'): ("19fe17b58642bdb0d179b849b0077e0e20614f529af8765e5b73abe09140a7cd", "da3ae5dd32ca3625f410d240f1744f599cf8d6be057534e66423fb29015ce2ad"),
    ('plan/phase6-execution/audit-round-3/pm.md', 'per_page-cap'): ("d891a5d1e94332e4c70088089c40a3b22610796481fa6a059d5e624465309319",),
    ('plan/phase6-execution/audit-round-3/qa.md', 'per_page-cap'): ("cd464333d63edcdd712daf8b598a7ec9d335f408b7db0fe657cec40d081c5f59",),
    ('plan/phase6-execution/audit-round-3/synthesis.md', 'per_page-cap'): ("83b991b1a1f827b4bd4ad66d9f20720d8d2f4a37b8e602982522bd1e1fc843a9",),
    ('plan/phase6-execution/audit-round-3/seo-perf.md', 'budget'): ("96122e2d2e6c9bac41141422a02fc31720df1d8b29d72e62ce162c8194586928",),
    ('plan/phase6-execution/audit-round-3/wp-woo.md', 'budget'): ("cc8fa5345e82103880071c21d9ab82332723125f3bae7e83b955b2614327a98a", "44090ec141c2ed82feec9ae0476bdb07f828e601d22640e20bbd733d5c8a9428", "2dd003ec32407ab8ec29a87266a0647976c227aa8013c5c33dd9707d2ddab086"),
    ('plan/phase6-execution/audit-round-4/pm.md', 'budget'): ("dddbf5d422f6db2562db39307e506f15dfc68819bc5d514db4cda650d89840b6",),
    ('plan/phase6-execution/audit-round-4/seo-perf.md', 'budget'): ("37ada8725f32a50d6c05bfacbab1dc561b7eebe0ded08ebb874ac53c1a1edcb4",),
    ('plan/phase6-execution/audit-round-4/wp-woo.md', 'budget'): ("f75de6fddda055cf5614049a9978b85a40bb28c18bbd45b90bcbde7ebebd8f2a",),
}
ALLOW_NEGATION_LINE_HASHES = {
    'plan/00-discovery-and-architecture/04-contracts-and-data-model.md': ("9a35e6c3f71240966b74e56adaefd931708d83c66e9436188e5e92930e08d894", "ebdb238021201a9d18e951ae2a533b3544bfd1c9df1c1c43ba8bd04417d8bbd7", "e7a8aa5170def558b58f50d6965a04a0db5c6586621fbdeff8654f6add13c6ec", "b4e0a0d8fb67024508703dfaebb1a28e67ccbdf75f5a96962955bd86f4ce1aca", "15c2dba653935ad90b00199c676b1f08fbf639db623e02b5ea7c3e3e2844f334", "01a72b3b21b01e2eae6f1a6719d9a16fa3a3773250571f0a3791dee3d6fa7414", "478527940ab5d00615277a176be3d7c49e5747849450335e5323d8a6b62e979f", "c468ae2f82298d157e8b91affc8d0fce8bd560b3fbe1de86ec84ed15bf33a5a6", "80bbcd60b1f5895bb51b4c01bb0222199c5a71f47bea662472b87db2d5bbf67c", "80ac4e069fa161a3af1d76f076fae53c13037408c52ded2f5eac3da930b63505"),
    'plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md': ("9df915bfa5912812d19bc179f4486ef5eda275dcb16e8e7b9ebf6c67277b7670", "5deb8d58cdb1ef3e7bcdf3010acfac02991014a2f409166c4e5362f07ee334b0", "6ec2555316e8f7532fdbc6b68707a9fd12355840dfe854739da1846d1121d073", "f5e47f96d365d3c13342c152301b75f09764c044638dcfb0670b5af4b6541e40", "8c53c5bd09b926ac4abe10fb328558b562453fc74c81f82977a2fd81859a474b"),
}
# END allowlist-line-hashes
# نگاشت حاکم اسلاگ صفحه/حالت manifest بصری (دور اصلاح ۳): کلیدها ستون
# «صفحه» و «حالت» ماتریس plan/00/page-state-matrix.md هستند (نرمال‌شده:
# بی‌نیم‌فاصله/فاصله/بک‌تیک و با ارقام لاتین) و مقدار اسلاگ قطعی همان
# سلول است؛ page/state هر اسلاگ دلخواهی نیست و از همین نگاشت می‌آید.
def _slug_key(s):
    return fa2en(str(s)).replace("‌", "").replace(" ", "").replace("`", "").lower()
PAGE_SLUGS = {
    "خانه": "home", "هدر/فوتر": "header-footer", "فروشگاه/دسته": "shop-category",
    "تکمحصول": "product", "قیمتروزانه": "daily-price",
    "مقایسه/علاقهمندی": "compare-wishlist",
    "سبد/ثبتسفارش/پیگیری/حساب": "cart-checkout-tracing-account",
    "مجله/مقاله": "magazine-article", "خدمات/404": "services-404",
    "حالتهایسراسری": "global", "همهدستهبندیها": "categories",
    "هدر/مگامنو/جستجو": "header-megamenu-search",
    "ناوبری/فیلتر/جستجویموبایل": "mobile-nav-filter-search",
}
STATE_SLUGS = {
    "پیشفرض": "default", "هیرواسلاید2": "hero-slide-2",
    "ریلاسکرولشده": "rail-scrolled", "empty(بدونمحصول)": "empty-no-product",
    "بدونمقاله": "no-article", "شمارندهسبد/مقایسهپر": "counters-full",
    "شبکهای": "grid", "فهرستی.as-list": "list", "فیلترفعال": "filter-active",
    "مرتبسازیمحبوبیت": "sort-popularity", "مرتبسازیتازهترین": "sort-date",
    "مرتبسازیارزانترین": "sort-price", "مرتبسازیگرانترین": "sort-price-desc",
    "بدوننتیجه": "no-results", "صفحه2": "page-2", "گالری/زوم": "gallery-zoom",
    "متغیرانتخابشده": "variation-selected", "استعلامی": "inquiry",
    "ناموجود": "out-of-stock", "بدونتصویر(fallback+برچسب)": "no-image",
    "مشخصاتباز": "specs-open", "پر": "full", "خالی": "empty",
    "جستجویتابل": "table-search", "جستجویجدول": "table-search",
    "مقایسه0محصول": "compare-0", "مقایسه1محصول": "compare-1",
    "مقایسه4محصول": "compare-4", "فقطتفاوتها": "diff-only",
    "مودالانتخابگر": "picker-modal", "trayشناور": "tray-floating",
    "سبدخالی": "cart-empty", "سبدپر": "cart-full",
    "خطایفرمثبتسفارش": "checkout-form-error", "موفقیتjm...": "success",
    "پیگیرییافت": "tracing-found", "پیگیرینیافت": "tracing-not-found",
    "فهرست+فیلترموضوع": "list-topic-filter", "مقالهباtoc": "article-toc",
    "فونت15": "font-15", "فونت22": "font-22", "faqباز": "faq-open",
    "تماس": "contact", "مجوزها": "licenses", "قوانین": "terms",
    "404": "not-found", "آفلاین": "offline", "خطایشبکه": "network-error",
    "نانسمنقضی(nonce_expired)": "nonce-expired",
    "بازگشتناموفقدرگاه": "gateway-return-failed", "toastخطا": "toast-error",
    "اسکلتونبارگذاری": "skeleton-loading", "ورود": "login",
    "ثبتنام": "register", "بازیابیرمز": "lost-password",
    "برگه" + "دستهبندیها" + "با" + "گوی" + "و" + "زیرگروه": "categories-orbs",
    "مگامنوبازبخش1": "megamenu-1", "مگامنوبازبخش2": "megamenu-2",
    "مگامنوبازبخش3": "megamenu-3", "مگامنوبازبخش4": "megamenu-4",
    "مگامنوبازبخش5": "megamenu-5",
    "پیشنهاد/نتیجهجستجودسکتاپ": "search-suggest-desktop",
    "خطایجستجویدسکتاپ": "search-error-desktop",
    "خالیجستجویدسکتاپ": "search-empty-desktop",
    "دراورباز": "drawer-open", "شیتفیلترباز": "filter-sheet-open",
    "پیشنهادجستجویموبایل": "search-suggest-mobile",
    "خطایجستجویموبایل": "search-error-mobile",
    "خالیجستجویموبایل": "search-empty-mobile",
}
def visual_page_state(page_fa, state_fa):
    """(page, state) حاکم از ستون‌های ماتریس صفحه/حالت؛ None اگر نگاشت نیست."""
    page = PAGE_SLUGS.get(_slug_key(page_fa))
    state = STATE_SLUGS.get(_slug_key(state_fa))
    return (page, state) if page and state else None
# مقادیر حاکم سلول manifest (00/06 §5، دور اصلاح ۳): آفست اسکرول و
# lazy/sticky مقدار آزاد نیستند و از همین قاعده می‌آیند.
VISUAL_SCROLL_PAD = (80, 64)  # (top, bottom) برای لنگر نام‌دار؛ top یعنی (0, 0)
def visual_cell_governing(anchor, width):
    return {
        "lazy_load_trigger": "none" if anchor == "top" else "scroll-into-view",
        "sticky_state": "sticky-header+mobile-bottom-bar" if width <= 959 else "sticky-header",
        "scroll_pad_top": 0 if anchor == "top" else VISUAL_SCROLL_PAD[0],
        "scroll_pad_bottom": 0 if anchor == "top" else VISUAL_SCROLL_PAD[1],
    }
GOVERNING_CAP = "plan/02-phase-2-classic-admin-dashboard-and-metaboxes/01-classic-theme-options-panel.md"
DOC06 = "plan/00-discovery-and-architecture/06-test-strategy-and-fixtures.md"

def main():
    ap = argparse.ArgumentParser(); ap.add_argument("--root", default=".")
    root = Path(ap.parse_args().root).resolve(); plan = root / "plan"
    tasks, orphans, mism, files = parse_tasks(plan)
    by_id = {}
    for t in tasks:
        if t["id"] in by_id: fail("۱-شناسه", f"شناسه تکراری {t['id']}")
        by_id[t["id"]] = t
    readme = (plan / "README.md").read_text(encoding="utf-8")
    doc08_text = (plan / "00-discovery-and-architecture/08-decisions-risks-and-traceability.md").read_text(encoding="utf-8")
    EXP = dict(EXPECTED); EXP.update(parse_readme_expected(readme, doc08_text))

    # ===== مقابله ۳: شمار سلول و مرز بلوک =====
    for o in orphans: fail("۳-بلوک", f"ردیف تسک یتیم بیرون بلوک هدر: {o}")
    for mm in mism: fail("۳-سلول", mm)
    info("۳-بلوک/سلول", f"{fa_num(len(tasks))} ردیف تسک در بلوک هدر خودش، {fa_num(len(orphans))} یتیم، {fa_num(len(mism))} ناهم‌شمار")

    # ===== مقابله ۱: شمارش، پیوستگی، جمع برآورد =====
    if len(tasks) != EXP["total_tasks"]:
        fail("۱-شمارش", f"جمع تسک {len(tasks)} ≠ {EXP['total_tasks']} (README §۱۱)")
    per_phase = Counter(t["phase"] for t in tasks)
    for ph in range(9):
        nums = sorted(t["num"] for t in tasks if t["phase"] == ph)
        if nums != list(range(1, len(nums) + 1)):
            fail("۱-پیوستگی", f"فاز {ph}: شماره‌ها پیوسته نیستند: {nums}")
    info("۱-شمارش", "تسک هر فاز: " + "، ".join(f"فاز {fa_num(p)}={fa_num(per_phase[p])}" for p in range(9)))

    for t in tasks:  # مقابله ۴: سقف اتمیک
        if t["estimate"] is None: fail("۴-برآورد", f"{t['id']}: برآورد بی‌عدد «{t['estimate_raw']}»")
        elif t["estimate"] > 1.0 + 1e-9: fail("۴-برآورد", f"{t['id']}: برآورد {t['estimate']} > ۱٫۰ روز-نفر")
        if not re.fullmatch(r"[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?(?:\s*روز-نفر)?", t["estimate_raw"].strip()):
            fail("۴-برآورد", f"{t['id']}: واحد برآورد غیر از «روز-نفر» یا قالب نامعتبر «{t['estimate_raw']}»")
    est = lambda ts: round(sum(t["estimate"] or 0 for t in ts), 3)
    p0 = [t for t in tasks if t["phase"] == 0]
    contract = [t for t in p0 if t["type"].strip("` ") == "contract"]
    probe = [t for t in p0 if t["type"].strip("` ") in ("probe", "spike")]
    other0 = [t for t in p0 if t not in contract and t not in probe]
    if other0: fail("۱-نوع فاز۰", f"تسک فاز ۰ بدون برچسب contract/probe/spike: {[t['id'] for t in other0]}")
    def cmp(label, got, want):
        if got != want: fail("۱-جمع", f"{label}: پارس‌شده {got} ≠ README §۱۱ {want}")
        else: info("۱-جمع", f"{label} = {fa_num(got[1]) if isinstance(got,tuple) else fa_num(got)} ✓")
    cmp("contract فاز ۰ (شمار، روز-نفر)", (len(contract), est(contract)), EXP["contract"])
    cmp("probe/spike فاز ۰", (len(probe), est(probe)), EXP["probe_spike"])
    for ph, want in EXP["probe_by_owner"].items():
        got = est([t for t in probe if num(t["owner_phase"]) == ph])
        if got != want: fail("۱-جمع", f"probe/spike فاز مالک {ph}: {got} ≠ {want}")
    if any(num(t["owner_phase"]) == 7 for t in probe):
        fail("۱-جمع", "probe/spike با فاز مالک ۷ هست (README §۵: عمداً نیست)")
    impl = [t for t in tasks if t["phase"] >= 1]
    for ph, want in EXP["impl"].items():
        ts = [t for t in impl if t["phase"] == ph]
        cmp(f"پیاده‌سازی فاز {fa_num(ph)}", (len(ts), est(ts)), want)
    cmp("جمع پیاده‌سازی", est(impl), EXP["impl_total"])
    grand = round(est(contract) + est(probe) + est(impl), 3)
    cmp("جمع کل پروژه", grand, EXP["grand_total"])
    buffer = round(grand * 0.15, 2)
    cmp("بافر ۱۵٪", buffer, EXP["buffer"])
    cmp("جمع با بافر", round(grand + buffer, 2), EXP["with_buffer"])
    for token in ("۲۵۴٫۷۵", "۲۹۲٫۹۶", "۳۸٫۲۱", "۲۰۸٫۲۵"):
        if token not in readme: fail("۱-جمع", f"عدد {token} در README §۱۱ پیدا نشد (رانش سند)")

    # ===== وابستگی‌ها، یال نرم/سخت، چرخه، CPM (مقابله ۱ و ۷) =====
    hard, soft, gate_deps = [], [], []
    for t in tasks:
        ids, gates, errs = dep_refs(t["dep"])
        for e in errs: fail("۱-وابستگی", f"{t['id']}: {e} («{t['dep']}»)")
        for g in gates: gate_deps.append((g, t["id"]))
        for pid in ids:
            if pid not in by_id:
                fail("۱-وابستگی", f"{t['id']}: ارجاع به شناسه تعریف‌نشده {pid}"); continue
            pre = by_id[pid]
            def _cg(x):
                m = re.search(r"G([0-8])", x["close_gate"]); return int(m.group(1)) if m else None
            is_soft = (t["phase"] == 0 and t["type"].strip("` ") == "contract" and _cg(t) == 0
                       and pre["phase"] == 0 and pre["type"].strip("` ") in ("probe", "spike")
                       and _cg(pre) is not None and 1 <= _cg(pre) <= 8)
            (soft if is_soft else hard).append((pid, t["id"]))
    info("۷-یال نرم", f"{fa_num(len(soft))} یال نرم (contract وابسته به probe/spike): " +
         "، ".join(f"{a}←{b}" for a, b in sorted(soft)))
    if len(soft) != EXP["edges_soft"]:
        fail("۷-یال نرم", f"یال نرم {len(soft)} ≠ ۳۰ (README §۵)")
    if len(hard) != EXP["edges_hard"]:
        fail("۱-گراف", f"یال سخت {len(hard)} ≠ {EXP['edges_hard']} (README §۱۱)")
    if len(hard) + len(soft) != EXP["edges_total"]:
        fail("۱-گراف", f"جمع یال {len(hard)+len(soft)} ≠ {EXP['edges_total']}")
    if len(gate_deps) != EXP["gate_edges"]:
        fail("۱-گراف", f"یال گیت {len(gate_deps)} ≠ {EXP['gate_edges']}")
    info("۱-گراف", f"یال سخت {fa_num(len(hard))} + نرم {fa_num(len(soft))} + گیت {fa_num(len(gate_deps))}")
    # ترتیب گیت بستن یال سخت
    def close_gate(t):
        if t["phase"] == 0:
            m = re.search(r"G([0-8])", t["close_gate"]); return int(m.group(1)) if m else None
        return t["phase"]
    for a, b in hard:
        ga, gb = close_gate(by_id[a]), close_gate(by_id[b])
        if ga is not None and gb is not None and gb < ga:
            fail("۷-ترتیب گیت", f"یال سخت {a}(G{ga})←{b}(G{gb}): وابسته زودتر از پیش‌نیاز بسته می‌شود")
    weight = {t["id"]: t["estimate"] or 0 for t in tasks}
    cpm, chain = longest_path([t["id"] for t in tasks], hard, weight)
    if cpm is None: fail("۱-چرخه", f"چرخه یال سخت میان: {chain}")
    else:
        info("۱-CPM سخت", f"{fa_num(round(cpm,3))} روز-نفر: " + " ← ".join(chain))
        if round(cpm, 3) != EXP["cpm_hard"]:
            fail("۱-CPM", f"CPM سخت {round(cpm,3)} ≠ {EXP['cpm_hard']} (README §۱۱)")
    # CPM گیت‌گسترش‌یافته: گیت Gk پس از تسک‌های حیاتی فاز k (G0: contractها و
    # probe/spike بسته‌شونده در G0 اگر هست) و پیش‌نیاز تسک‌های وابسته به Gk
    gnodes = [t["id"] for t in tasks] + [f"G{k}" for k in range(9)]
    gedges = list(hard) + [(g, tid) for g, tid in gate_deps]
    for k in range(9):
        crit = [t["id"] for t in tasks if (k == 0 and t["phase"] == 0 and t["type"].strip("` ") == "contract")
                or (k >= 1 and t["phase"] == k and "حیاتی" in t["priority"])]
        gedges += [(c, f"G{k}") for c in crit]
    gcpm, gchain = longest_path(gnodes, gedges, weight)
    if gcpm is None: fail("۱-چرخه", f"چرخه در گراف گیت‌گسترش‌یافته: {gchain}")
    else:
        info("۱-CPM گیت‌گسترش‌یافته", f"{fa_num(round(gcpm,3))} روز-نفر: " + " ← ".join(gchain))
        if round(gcpm, 3) != EXP["cpm_gate"]:
            fail("۱-CPM", f"CPM گیت‌گسترش‌یافته {round(gcpm,3)} ≠ {EXP['cpm_gate']} (README §۱۱)")

    # ===== مقابله ۵: مالک، اولویت، تریاژ =====
    for t in impl:
        if t["owner"].strip() not in CANON_OWNERS:
            fail("۵-مالک", f"{t['id']}: مالک بیرون کانن شش‌نقشی «{t['owner']}»")
        if t["priority"].strip() not in ("حیاتی لانچ", "قابل تعویق"):
            fail("۵-اولویت", f"{t['id']}: اولویت نامعتبر «{t['priority']}»")
    crit = [t for t in impl if t["priority"].strip() == "حیاتی لانچ"]
    defer = [t for t in impl if t["priority"].strip() == "قابل تعویق"]
    cmp("حیاتی لانچ", (len(crit), est(crit)), EXP["critical"])
    cmp("قابل تعویق", (len(defer), est(defer)), EXP["deferrable"])
    for ph, want in EXP["deferrable_by_phase"].items():
        got = len([t for t in defer if t["phase"] == ph])
        if got != want: fail("۵-تریاژ", f"قابل‌تعویق فاز {ph}: {got} ≠ {want}")
        if got == 0: fail("۵-تریاژ", f"فاز {ph} تمام‌حیاتی است")
    defer_ids = {t["id"] for t in defer}
    for a, b in hard:
        if a in defer_ids and by_id[b]["priority"].strip() == "حیاتی لانچ":
            fail("۵-تریاژ", f"قابل‌تعویق {a} پیش‌نیاز حیاتی {b} است")
    if "*" in "".join(t["files"] for t in tasks):
        for t in tasks:
            if "*" in t["files"]: fail("۸-wildcard", f"{t['id']}: wildcard در ستون فایل «{t['files']}»")

    # ===== مقابله ۲: ردیابی 00/08 §4 =====
    doc08 = (plan / "00-discovery-and-architecture/08-decisions-risks-and-traceability.md").read_text(encoding="utf-8")
    sec4 = doc08.split("## ۴. ماتریس ردیابی")[1].split("قاعده: نیازمندی جدید")[0]
    rows = [split_row(l) for l in sec4.splitlines() if l.startswith("|")]
    rows = [r for r in rows if len(r) == 6 and r[0] not in ("نیازمندی",) and not is_sep(r)]
    if len(rows) != EXP["trace_rows"]:
        fail("۲-ردیابی", f"ردیف ردیابی {len(rows)} ≠ {EXP['trace_rows']} (ADR-020)")
    mentions, max_row, longest = [], 0, {2: 0, 3: 0}
    for r in rows:
        row_ids = []
        for col in (2, 3):
            ids = [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(r[col])]
            row_ids += ids
            # بلندترین بازه پیوسته یک فاز در این ستون
            byph = defaultdict(list)
            for i in ids: byph[int(i[4])].append(int(i[-2:]))
            for ns in byph.values():
                ns = sorted(set(ns)); run = best = 1
                for x, y in zip(ns, ns[1:]):
                    run = run + 1 if y == x + 1 else 1; best = max(best, run)
                longest[col] = max(longest[col], best)
                if best >= 8 and re.search(r"بخش\s*[0-9۰-۹]|^همه|^کل", r[0]):
                    fail("۲-ردیابی", f"بازه {best}تایی زیر عنوان کلی «{r[0]}»")
        mentions += row_ids; max_row = max(max_row, len(row_ids))
        if len(row_ids) > 11: fail("۲-ردیابی", f"ردیف «{r[0]}» {len(row_ids)} شناسه > ۱۱ (سقف معنایی اصلاح دور ۲)")
    mc = Counter(mentions)
    missing = [i for i in by_id if mc[i] == 0]; dup = [i for i, c in mc.items() if c > 1]
    undef = [i for i in mc if i not in by_id]
    if missing: fail("۲-ردیابی", f"بدون ردیف ردیابی ({len(missing)}): {missing[:10]}")
    if dup: fail("۲-ردیابی", f"ذکر تکراری در ردیابی: {dup[:10]}")
    if undef: fail("۲-ردیابی", f"شناسه تعریف‌نشده در ردیابی: {undef}")
    if len(mentions) > 1.15 * len(tasks):
        fail("۲-ردیابی", f"ذکر {len(mentions)} > ۱٫۱۵ برابر تسک‌ها")
    info("۲-ردیابی", f"{fa_num(len(rows))} ردیف، {fa_num(len(mentions))} ذکر برای {fa_num(len(tasks))} تسک، "
         f"پوشش {fa_num(len(tasks)-len(missing))}/{fa_num(len(tasks))}، پهن‌ترین ردیف {fa_num(max_row)}، "
         f"بلندترین بازه ستون قرارداد {fa_num(longest[2])} و پیاده‌سازی {fa_num(longest[3])}")

    # گیت بستن کنار هر شناسه فاز ۰ در ماتریس = ستون گیت بستن جدول تسک و داخل ستون گیت ردیف
    for r in rows:
        for tid, g in re.findall(r"(JS-P0-T[0-9]{2}) \(G([0-8])(?:؛|\))", r[2]):
            want = close_gate(by_id[tid]) if tid in by_id else None
            if want is None or int(g) != want:
                fail("۲-گیت ماتریس", f"{tid}: گیت کنار شناسه G{g} ≠ گیت بستن جدول تسک G{want}")
            if f"G{g}" not in r[5]:
                fail("۲-گیت ماتریس", f"{tid}: G{g} در ستون گیت ردیف «{r[0]}» نیست ({r[5]})")
        for tid in [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(r[2]) if a == "0"]:
            if not re.search(re.escape(tid) + r" \(G[0-8](?:؛ اجرا [^)]+)?\)", r[2]):
                fail("۲-گیت ماتریس", f"{tid}: گیت بستن کنار شناسه در ماتریس نیست")
    info("۲-گیت ماتریس", "گیت بستن هر ۷۴ تسک فاز ۰ کنار شناسه در ماتریس با جدول تسک و ستون گیت ردیف مقابله شد")
    # ستون گیت هر ردیف دقیقاً مجموعه گیت‌های همان ردیف است (نه اضافی، نه گمشده)
    ANN_EXEC = {"JS-P0-T18": {1}, "JS-P0-T26": {1, 8}, "JS-P0-T40": {3, 6},
                "JS-P0-T48": {8}, "JS-P0-T73": {1}}
    for r in rows:
        want = set()
        for tid in [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(r[2])]:
            if tid in by_id: want.add(close_gate(by_id[tid]))
            m_ann = re.search(re.escape(tid) + r" \(G[0-8]؛ اجرا ((?:G[0-8]/)*G[0-8])\)", r[2])
            if tid in ANN_EXEC:
                if not m_ann:
                    fail("۲-گیت ماتریس", f"{tid}: حاشیه گیت اجرا در ردیف «{r[0]}» نیست")
                elif {int(x[1]) for x in m_ann.group(1).split("/")} != ANN_EXEC[tid]:
                    fail("۲-گیت ماتریس", f"{tid}: گیت اجرای حاشیه {m_ann.group(1)} ≠ {sorted(ANN_EXEC[tid])}")
                want |= ANN_EXEC[tid]
        for tid in [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(r[3])]:
            if tid in by_id: want.add(by_id[tid]["phase"])
        got = {int(g) for g in re.findall(r"G([0-8])", r[5])}
        if got != want:
            fail("۲-گیت ماتریس", f"ردیف «{r[0]}»: ستون گیت {sorted(got)} ≠ مجموعه گیت تسک‌های ردیف {sorted(want)}")
    info("۲-گیت ماتریس", "ستون گیت هر ردیف دقیقاً مجموعه گیت بستن فاز ۰ و گیت فاز پیاده‌سازی و گیت اجرای پنج تسک تعویقی/اجرای باز است")
    # هر probe/spike دقیقاً یک ردیف در جدول ورودی سند فاز مالکش دارد (پارس جدول،
    # نه substring): نوع/برآورد/وابستگی/گیت با جدول تسک یکی و نقطه ورود گره‌خورده
    # به دست‌کم یک تسک پیاده‌سازی همان فاز است (اصلاح دور ۲، ممیزی PM بند ۲)
    entry_rows = []
    for f in files:
        m = re.match(r"plan/(0[1-8])-", str(f.relative_to(root)))
        if not m: continue
        fphase = int(m.group(1)); in_entry = False
        for ln, line in enumerate(f.read_text(encoding="utf-8").splitlines(), 1):
            if line.startswith("## ") and "تسک‌های ورودی فاز ۰" in line: in_entry = True; continue
            if in_entry and line.startswith("## "): in_entry = False
            if not in_entry or not line.lstrip().startswith("|"): continue
            cells = split_row(line)
            if len(cells) != 7 or cells[0] in ("تسک ورودی", "—") or is_sep(cells): continue
            mm = ID_RE.search(cells[0])
            if mm: entry_rows.append((fphase, str(f.relative_to(root)), ln, cells))
    seen_entry = Counter()
    entry_links = []
    for fphase, rel, ln, cells in entry_rows:
        tid = f"JS-P{ID_RE.search(cells[0]).group(1)}-T{ID_RE.search(cells[0]).group(2)}"
        seen_entry[tid] += 1
        tsk = by_id.get(tid)
        if tsk is None:
            fail("۲-جدول ورودی", f"{rel}:{ln} شناسه تعریف‌نشده {tid}"); continue
        owner = int(num(tsk["owner_phase"]) or 0)
        if fphase != owner:
            fail("۲-جدول ورودی", f"{tid}: ردیف در سند فاز {fphase} است نه فاز مالک {owner}")
        if cells[1].strip("` ") != tsk["type"].strip("` "):
            fail("۲-جدول ورودی", f"{tid}: نوع ردیف «{cells[1]}» ≠ جدول تسک «{tsk['type']}»")
        if num(cells[2]) != tsk["estimate"]:
            fail("۲-جدول ورودی", f"{tid}: برآورد ردیف «{cells[2]}» ≠ جدول تسک {tsk['estimate']}")
        if cells[5].strip() != tsk["close_gate"].strip():
            fail("۲-جدول ورودی", f"{tid}: گیت ردیف «{cells[5]}» ≠ جدول تسک «{tsk['close_gate']}»")
        dep_row = {f"JS-P{a}-T{b}" for a, b in ID_RE.findall(cells[3])}
        dep_task = {f"JS-P{a}-T{b}" for a, b in ID_RE.findall(tsk["dep"])}
        if dep_row != dep_task:
            fail("۲-جدول ورودی", f"{tid}: وابستگی ردیف {sorted(dep_row)} ≠ جدول تسک {sorted(dep_task)}")
        tied = [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(cells[6])
                if int(a) == fphase and f"JS-P{a}-T{b}" in by_id]
        if not tied:
            fail("۲-جدول ورودی", f"{tid}: نقطه ورود هیچ تسک پیاده‌سازی فاز {fphase} را نام نمی‌برد («{cells[6][:60]}»)")
        if "ابتدای فاز، پیش از تسک‌های وابسته" in cells[6]:
            fail("۲-جدول ورودی", f"{tid}: نقطه ورود قالب عمومی قدیمی است، نه گره‌خورده به تسک همان فاز")
        # مقابله متقابل نقطه ورود (اصلاح دور ۳، ممیزی PM بند ۲): هر پیوند
        # «پیش‌نیاز شروع/بستن» باید عیناً یال سخت ستون وابستگی تسک مقصد باشد
        # تا ترتیب اجرا و CPM از گراف خوانده شود، نه از متن جدول ورودی.
        for seg in re.finditer(r"پیش‌نیاز\s+(شروع|بستن)\s+([^؛]+)", cells[6]):
            kind, rest = seg.group(1), seg.group(2)
            parts = re.split(r"\s+و\s+(شروع|بستن)\s+", rest)
            chunks = [(kind, parts[0])] + [(parts[i], parts[i+1]) for i in range(1, len(parts), 2)]
            for knd, chunk in chunks:
                for a, b in ID_RE.findall(chunk):
                    dest = f"JS-P{a}-T{b}"
                    if int(a) != fphase or dest not in by_id: continue
                    entry_links.append((tid, knd, dest))
                    dest_deps = {f"JS-P{x}-T{y}" for x, y in ID_RE.findall(by_id[dest]["dep"])}
                    if tid not in dest_deps:
                        fail("۲-جدول ورودی", f"{tid}: پیش‌نیاز {knd} {dest} در ستون وابستگی {dest} نیست "
                                              "(پیوند نقطه ورود بیرون گراف است)")
    for tsk in probe:
        if seen_entry[tsk["id"]] != 1:
            fail("۲-جدول ورودی", f"{tsk['id']}: {seen_entry[tsk['id']]} ردیف در جدول ورودی فاز مالک دارد (باید دقیقاً ۱)")
    # جهت عکس: هر یال سخت probe/spike فاز ۰ به تسک پیاده‌سازی باید پیوند
    # اعلام‌شده جدول ورودی باشد؛ یال اعلام‌نشده یا پیوند تکراری شکست است.
    declared = Counter((p, d) for p, _, d in entry_links)
    for (p, d), c in declared.items():
        if c > 1: fail("۲-جدول ورودی", f"پیوند نقطه ورود {p}←{d} {c} بار اعلام شده است")
    probe_owner = {t["id"]: int(num(t["owner_phase"]) or 0) for t in probe}
    for a, b in hard:
        # فقط یال به تسک همان فاز مالک probe پیوند نقطه ورود است؛ یال
        # بین‌فازی دیرتر (مثل JS-P0-T19←JS-P3-T29) وابستگی عادی گراف است.
        if a in probe_owner and by_id[b]["phase"] == probe_owner[a] and (a, b) not in declared:
            fail("۲-جدول ورودی", f"یال سخت {a}←{b} در جدول ورودی اعلام نشده است")
    # معنای شروع «پیش‌نیاز بستن» (اصلاح دور ۴، ممیزی PM بند ۲): جمله معافیت
    # بند ① DoR برای شروع اسکلت مقصد باید در متن حاکم README §۵ باشد تا
    # حکم شروع یک جمله یگانه بماند و با حذفش ابهام برنگردد.
    readme5 = (plan / "README.md").read_text(encoding="utf-8")
    for phrase in ("«پیش‌نیاز بستن» از بند ① DoR فقط برای شروع اسکلت/بخش افزایشی مقصد مستثناست",
                   "شروع اسکلت هر ۵۲ مقصد پیش از بستن probe/spike مجاز و نقض DoR نیست",
                   "«پیش‌نیاز شروع» هیچ معافیتی ندارد"):
        if phrase not in readme5:
            fail("۲-جدول ورودی", f"جمله معافیت شروع «پیش‌نیاز بستن» در README §۵ نیست: «{phrase}»")
    n_start = sum(1 for _, k, _ in entry_links if k == "شروع")
    info("۲-جدول ورودی", f"{fa_num(len(entry_rows))} ردیف جدول ورودی پارس شد؛ هر {fa_num(len(probe))} تسک probe/spike "
         "دقیقاً یک ردیف در فاز مالکش با نوع/برآورد/وابستگی/گیت برابر جدول تسک و نقطه ورود گره‌خورده به تسک همان فاز دارد؛ "
         f"{fa_num(len(entry_links))} پیوند نقطه ورود ({fa_num(n_start)} پیش‌نیاز شروع و "
         f"{fa_num(len(entry_links)-n_start)} پیش‌نیاز بستن) عیناً در ستون وابستگی تسک مقصد نشسته و "
         "مقابله متقابل هر دو جهت سبز است")

    # ===== اصلاح دور ۲: راستی‌آزمایی و لنگر شاهد ۳۶ contract در رکورد G0 =====
    g0_path = plan / "gate-records/G0.md"
    g0_rows = []
    if g0_path.exists():
        for line in g0_path.read_text(encoding="utf-8").splitlines():
            m = re.match(r"\| `(JS-P0-T[0-9]{2})` \(G0[^)]*\) \|", line)
            if m: g0_rows.append((m.group(1), split_row(line)))
    if {r[0] for r in g0_rows} != {t["id"] for t in contract} or len(g0_rows) != len(contract):
        fail("۹-G0", f"جدول وضعیت G0 {len(g0_rows)} ردیف دارد و مجموعه‌اش ۳۶ contract نیست")
    for tid, cells in g0_rows:
        if len(cells) != 5:
            fail("۹-G0", f"{tid}: ردیف G0 {len(cells)} سلول دارد نه ۵"); continue
        ev = re.search(r"`(plan/phase0-execution/[A-Za-z0-9_.-]+\.md) (§[^`]+)`", cells[3])
        if not ev:
            fail("۹-G0", f"{tid}: شاهد لنگر بخش ندارد («{cells[3][:60]}»)"); continue
        ev_path = root / ev.group(1); anchor = ev.group(2)[1:].strip()
        if not ev_path.exists():
            fail("۹-G0", f"{tid}: فایل شاهد {ev.group(1)} وجود ندارد")
        elif not any(l.startswith("#") and anchor in l for l in ev_path.read_text(encoding="utf-8").splitlines()):
            fail("۹-G0", f"{tid}: لنگر «{anchor}» در تیترهای {ev.group(1)} نیست")
        ver_ids = [f"JS-P{a}-T{b}" for a, b in ID_RE.findall(cells[4])]
        if not ver_ids or any(v not in by_id for v in ver_ids):
            fail("۹-G0", f"{tid}: راستی‌آزمایی شناسه تسک معتبر ندارد («{cells[4][:60]}»)")
        if not re.search(r"G[0-8]", cells[4]):
            fail("۹-G0", f"{tid}: راستی‌آزمایی گیت ندارد")
        if "تسک پیاده‌سازی فاز مالک" in cells[4]:
            fail("۹-G0", f"{tid}: راستی‌آزمایی قالب عمومی بی‌شناسه است")
    info("۹-G0", f"هر {fa_num(len(g0_rows))} ردیف contract رکورد G0 شاهد با لنگر بخش موجود و راستی‌آزمایی با شناسه تسک و گیت دارد")

    # ===== اصلاح دور ۲: زیرخروجی و نقطه وارسی هر تسک ۱٫۰ در سند مالکش =====
    umbrella = [t for t in p0 if t["estimate"] == 1.0]
    for tsk in umbrella:
        doc = (root / tsk["file"]).read_text(encoding="utf-8")
        sec_u = doc.split("## زیرخروجی و نقطه وارسی تسک‌های ۱٫۰")[1].split("## تسک‌های اتمی")[0] \
            if "## زیرخروجی و نقطه وارسی تسک‌های ۱٫۰" in doc else ""
        row_u = [split_row(l) for l in sec_u.splitlines()
                 if l.startswith(f"| **{tsk['id']}** |")]
        if len(row_u) != 1 or len(row_u[0]) != 4 or not all(row_u[0][1:]) or "نصف" not in row_u[0][3]:
            fail("۹-چتری", f"{tsk['id']}: ردیف زیرخروجی/نقطه وارسی نصف سقف در سند مالکش ({tsk['file']}) نیست یا ناقص است")
    info("۹-چتری", f"هر {fa_num(len(umbrella))} تسک ۱٫۰ فاز ۰ در سند مالکش دو زیرخروجی و نقطه وارسی نصف سقف دارد")

    # ===== اصلاح دور ۲: خروجی و پذیرش spike = تصمیم، نه کد تولیدی =====
    spikes = [t for t in p0 if t["type"].strip("` ") == "spike"]
    for tsk in spikes:
        files_cell, acc_cell = tsk["cells"][2], tsk["cells"][3]
        if not re.search(r"ADR|قرارداد|دفتر شواهد|چک‌لیست|رکورد تمرین|تصمیم", files_cell):
            fail("۹-spike", f"{tsk['id']}: خروجی ردیف تسک تصمیم نیست («{files_cell[:60]}»)")
        if not re.search(r"ADR|قرارداد|تصمیم|رکورد|چک‌لیست", acc_cell):
            fail("۹-spike", f"{tsk['id']}: پذیرش ردیف تسک به خروجی تصمیم گره نخورده است")
        doc = (root / tsk["file"]).read_text(encoding="utf-8")
        tbl = [split_row(l) for l in doc.splitlines()
               if l.startswith(f"| `{tsk['id']}` (G")]
        if len(tbl) != 1 or not re.search(r"[0-9۰-۹]", tbl[0][2] + tbl[0][3]):
            fail("۹-spike", f"{tsk['id']}: جدول spike سند مالکش با شاهد عددی قبولی/رد نیست")
    t63 = by_id.get("JS-P0-T63")
    if t63 and "۱۲۰ دقیقه" not in t63["cells"][3]:
        fail("۹-spike", "JS-P0-T63: طول عددی پنجره فریز (۱۲۰ دقیقه) در پذیرش قفل نیست")
    info("۹-spike", f"هر {fa_num(len(spikes))} spike خروجی و پذیرش تصمیم‌محور و شاهد عددی دارد؛ پنجره JS-P0-T63 عددی است")

    # ===== اصلاح دور ۲: tasks.json کهنه نیست (مقابله سلول‌به‌سلول با جدول تسک) =====
    tj_path = plan / "phase0-execution/tasks.json"
    if not tj_path.exists():
        fail("۹-tasks.json", "tasks.json وجود ندارد")
    else:
        try:
            tj = json.loads(tj_path.read_text(encoding="utf-8"))
        except Exception as e:
            tj = None; fail("۹-tasks.json", f"JSON نامعتبر ({e})")
        if isinstance(tj, dict):
            if set(tj) != {t["id"] for t in p0}:
                fail("۹-tasks.json", f"کلیدهای tasks.json با {len(p0)} تسک فاز ۰ یکی نیست")
            stale = [t["id"] for t in p0
                     if tj.get(t["id"], {}).get("file") != t["file"]
                     or tj.get(t["id"], {}).get("cells") != t["cells"]]
            if stale:
                fail("۹-tasks.json", f"tasks.json کهنه است؛ سلول ناهماهنگ: {stale[:10]} "
                     "(بازتولید: python3 plan/phase0-execution/make-tasks-json.py)")
            else:
                info("۹-tasks.json", f"tasks.json با هر {fa_num(len(p0))} ردیف جدول تسک فاز ۰ سلول‌به‌سلول یکی است")

    # شمارش ردیف ماتریس capability فاز ۲ §7.1 از خود جدول
    doc_p2 = (plan / "02-phase-2-classic-admin-dashboard-and-metaboxes/01-classic-theme-options-panel.md").read_text(encoding="utf-8")
    sec71 = doc_p2.split("### ۷.۱")[1].split("**قابلیت‌های فیلدی")[0]
    cap_rows = [l for l in sec71.splitlines() if l.startswith("|") and "---" not in l and "اقدام |" not in l]
    if len(cap_rows) != 35:
        fail("۲-ماتریس capability", f"ردیف اقدام §7.1 برابر {len(cap_rows)} است نه ۳۵")
    # عدد متن هر دو سند امضا هم با شمار جدول مقابله می‌شود (نه فقط عدد ثابت):
    # اگر متن امضا دوباره ۳۴ شود، همین مقابله قرمز می‌شود.
    for signoff_rel, pat in (
        ("phase0-execution/threat-model-signoff.md", r"جدول §7\.1 دارای ([0-9۰-۹]+) ردیف اقدام"),
        ("phase0-execution/security-merchant.md", r"تست مثبت/منفی هر ([0-9۰-۹]+) ردیف"),
    ):
        signoff_text = (plan / signoff_rel).read_text(encoding="utf-8")
        m_cnt = re.search(pat, signoff_text)
        if not m_cnt:
            fail("۲-ماتریس capability", f"عدد ردیف ماتریس در متن {signoff_rel} پیدا نشد")
        elif int(fa2en(m_cnt.group(1))) != len(cap_rows):
            fail("۲-ماتریس capability",
                 f"عدد متن {signoff_rel} ({m_cnt.group(1)}) با شمار جدول §7.1 ({len(cap_rows)}) یکی نیست")
    info("۲-ماتریس capability", f"ماتریس فاز ۲ §7.1 دارای {fa_num(len(cap_rows))} ردیف اقدام است (شمارش از خود جدول و مقابله عدد متن هر دو سند امضا)")

    # ===== مقابله ۶: بازشماری سلول بصری از 00/01 §4 =====
    doc01 = (plan / "00-discovery-and-architecture/01-reference-audit-and-assets.md").read_text(encoding="utf-8")
    sec = doc01.split("## ۴. ماتریس صفحه/حالت")[1].split("## ۵.")[0]
    counts = Counter(); anchors = {}
    for line in sec.splitlines():
        if not line.startswith("|"): continue
        cells = split_row(line)
        if len(cells) != 4: continue
        m = re.findall(r"V-([ADM])(\d{2})", cells[0])
        if not m: continue
        paren = re.search(r"\(([0-9۰-۹]+)", cells[0])
        lo, hi = int(m[0][1]), int(m[-1][1]); kind = m[0][0]
        span = hi - lo + 1
        names = [x for x in cells[2].split("،") if x.strip()]
        anch = [x.strip().strip("`") for x in cells[3].split("،") if x.strip()]
        if not (span == len(names) == len(anch) and paren and int(fa2en(paren.group(1))) == span):
            fail("۶-بصری", f"ردیف {cells[0]}: بازه {span}، پرانتز {paren.group(1) if paren else '—'}، "
                           f"نام‌ها {len(names)}، لنگرها {len(anch)} برابر نیستند")
        counts[kind] += span
        for i, a in enumerate(anch): anchors[f"V-{kind}{lo+i:02d}"] = a
    cells_total = counts["A"] * 9 + counts["D"] * 3 + counts["M"] * 6
    info("۶-بصری", f"A={fa_num(counts['A'])}×۹ + D={fa_num(counts['D'])}×۳ + M={fa_num(counts['M'])}×۶ "
         f"= {fa_num(cells_total)} سلول، {fa_num(len(anchors))} لنگر برشمرده")
    if (counts["A"], counts["D"], counts["M"]) != (57, 8, 5) or cells_total != EXP["visual_cells"]:
        fail("۶-بصری", f"شمارش سلول {cells_total} ≠ ۵۶۷ (README §۲.۱)")
    # ماتریس صفحه/حالت حاکم manifest است (دور اصلاح ۳): page/state و لنگر و
    # anchor_selector هر شناسه از plan/00/page-state-matrix.md می‌آید و با
    # فهرست لنگر 00/01 §4 مقابله می‌شود؛ نگاشت اسلاگ ناقص خودش شکست است.
    matrix = {}
    matrix_path = plan / "00/page-state-matrix.md"
    if matrix_path.exists():
        for line in matrix_path.read_text(encoding="utf-8").splitlines():
            if not line.startswith("| `V-"):
                continue
            cells_m = split_row(line)
            if len(cells_m) != 9:
                continue
            cid_m = cells_m[0].strip("` ")
            slug_pair = visual_page_state(cells_m[1], cells_m[2])
            if slug_pair is None:
                fail("۶-manifest", f"{cid_m}: صفحه/حالت «{cells_m[1]} / {cells_m[2]}» "
                     "در نگاشت اسلاگ حاکم نیست")
                continue
            matrix[cid_m] = {"page": slug_pair[0], "state": slug_pair[1],
                             "anchor": cells_m[3].strip("` "),
                             "anchor_selector": cells_m[4].strip("` ")}
    if set(matrix) != set(anchors):
        fail("۶-manifest", f"ماتریس صفحه/حالت {len(matrix)} شناسه دارد ولی فهرست "
             f"00/01 §4 {len(anchors)} شناسه؛ مجموعه‌ها یکی نیستند")
    for cid_m, row_m in matrix.items():
        if cid_m in anchors and row_m["anchor"] != anchors[cid_m]:
            fail("۶-manifest", f"{cid_m}: لنگر ماتریس {row_m['anchor']} ≠ "
                 f"لنگر برشمرده 00/01 §4 {anchors[cid_m]}")
    # نسخه مرورگر حاکم از قفل ابزار 00/06 §2 پارس می‌شود، نه رشته آزاد سلول.
    doc06_text = (plan / "00-discovery-and-architecture/"
                  "06-test-strategy-and-fixtures.md").read_text(encoding="utf-8")
    browser_m = re.search(r"Chrome for Testing ‏`([0-9.]+)`", doc06_text)
    governing_browser = browser_m.group(1) if browser_m else None
    if not governing_browser:
        fail("۶-manifest", "نسخه Chromium قفل‌شده در 00/06 §2 پیدا نشد")
    # مسیر قطعی manifest (دور اصلاح ۲): فقط tests/visual/manifest.json؛
    # manifest با نام/مسیر دیگر از اعتبارسنجی فرار نمی‌کند، خودش شکست است.
    # دور اصلاح ۳: manifest سرگردان بیرون tests/ هم گرفته می‌شود (به‌جز
    # مانیفست دارایی و فیکسچر که manifest بصری نیستند).
    CANON_MANIFEST = "tests/visual/manifest.json"
    LEGIT_MANIFESTS = {CANON_MANIFEST, "plan/00/assets-manifest.json",
                       "fixtures/manifest.json"}
    stray = []
    import os as _os
    for dirpath, dirnames, filenames in _os.walk(root):
        dirnames[:] = [d for d in dirnames if d not in
                       ("node_modules", "vendor", ".git", "refrence",
                        "__pycache__", "coverage")]
        for fn in filenames:
            if not fn.endswith(".json"):
                continue
            q = Path(dirpath) / fn
            rel_q = str(q.relative_to(root))
            if rel_q in LEGIT_MANIFESTS:
                continue
            if fn == "manifest.json" or ("manifest" in fn and "visual" in fn) \
                    or "visual" in q.parts:
                stray.append(q)
    stray = sorted(set(stray))
    for q in stray:
        fail("۶-manifest", f"{q.relative_to(root)}: manifest بصری فقط در مسیر قطعی {CANON_MANIFEST} معتبر است")
    manifest = [root / CANON_MANIFEST] if (root / CANON_MANIFEST).exists() else []
    if not manifest and not stray:
        warn("۶-manifest", "manifest بصری هنوز وجود ندارد (مالک JS-P0-T05؛ تولید baseline پس از اسپایک فونت G1 و تکمیل G4، ورودی رندر قالب هنوز نیست)؛ "
                           "مقابله لنگر داخل نام فایل و anchor_selector فعلاً ناممکن است، نه پاس‌شده")
    WIDTHS = {"A": [1440, 1160, 960, 959, 730, 650, 390, 364, 320],
              "D": [1440, 1160, 960], "M": [959, 730, 650, 390, 364, 320]}
    # اسکیمای کامل هر سلول (00/06 §5): هیچ فیلدی اختیاری نیست.
    CELL_FIELDS = {"id", "page", "state", "anchor", "anchor_selector", "width",
                   "file", "template_hash", "reference_hash", "fixture_hash",
                   "browser_version", "dpr", "lazy_load_trigger", "sticky_state",
                   "scroll_pad_top", "scroll_pad_bottom"}
    SHA256 = re.compile(r"^[0-9a-f]{64}$")
    SLUG = re.compile(r"^[a-z0-9][a-z0-9-]*$")
    expected_cells = {(cid, w) for cid in anchors for w in WIDTHS[cid[2]]}
    for mf in manifest:
        rel_m = str(mf.relative_to(root))
        try:
            data = json.loads(mf.read_text(encoding="utf-8"))
        except Exception as e:
            fail("۶-manifest", f"{rel_m}: JSON نامعتبر ({e})"); continue
        cells = data.get("cells") if isinstance(data, dict) else data
        if not isinstance(cells, list):
            fail("۶-manifest", f"{rel_m}: فیلد cells فهرست نیست"); continue
        if len(cells) != EXP["visual_cells"]:
            fail("۶-manifest", f"{rel_m}: شمار سلول {len(cells)} ≠ ۵۶۷ (manifest خالی/کم‌سلول قرمز است)")
        seen, selectors, filenames, bad = set(), {}, {}, 0
        uniform = {}
        for c in cells:
            if not isinstance(c, dict): bad += 1; continue
            cid, anch, sel = c.get("id"), c.get("anchor"), c.get("anchor_selector")
            width, fname = c.get("width"), str(c.get("file") or "")
            problems = []
            missing = CELL_FIELDS - set(c)
            extra = set(c) - CELL_FIELDS
            if missing: problems.append(f"فیلد گمشده اسکیما: {sorted(missing)}")
            if extra: problems.append(f"فیلد بیرون اسکیما: {sorted(extra)}")
            if cid not in anchors: problems.append(f"شناسه ناشناخته {cid}")
            elif anch != anchors[cid]: problems.append(f"لنگر {anch} ≠ برشمرده {anchors[cid]}")
            gov = matrix.get(cid) if isinstance(cid, str) else None
            if gov is None:
                problems.append(f"شناسه {cid} در ماتریس صفحه/حالت حاکم نیست")
            else:
                for f in ("page", "state"):
                    if c.get(f) != gov[f]:
                        problems.append(f"{f} برابر {c.get(f)!r} است نه مقدار حاکم ماتریس {gov[f]!r}")
                if sel != gov["anchor_selector"]:
                    problems.append(f"anchor_selector برابر {sel!r} است نه سلکتور حاکم ماتریس {gov['anchor_selector']!r}")
            if not (isinstance(sel, str) and sel.strip()): problems.append("anchor_selector خالی")
            elif cid in selectors and selectors[cid] != sel:
                problems.append("anchor_selector متفاوت به‌ازای عرض همان شناسه")
            else: selectors[cid] = sel
            if anch == "top" and sel != "body":
                problems.append("لنگر top باید anchor_selector=body با اسکرول صفر باشد")
            kind = cid[2] if isinstance(cid, str) and len(cid) > 2 else "?"
            if width not in WIDTHS.get(kind, []): problems.append(f"عرض {width} بیرون ماتریس {kind}")
            if (cid, width) in seen: problems.append("سلول تکراری شناسه+عرض")
            seen.add((cid, width))
            want_name = f"{c.get('page')}--{c.get('state')}--{anch}--{width}.png"
            if fname != want_name:
                problems.append(f"نام فایل {fname} ≠ قالب قطعی {want_name}")
            if fname in filenames:
                problems.append(f"نام فایل تکراری {fname} (۵۶۷ سلول = ۵۶۷ فایل)")
            filenames[fname] = cid
            for f in ("template_hash", "reference_hash", "fixture_hash"):
                if not (isinstance(c.get(f), str) and SHA256.match(c[f])):
                    problems.append(f"{f} هش sha256 معتبر نیست")
            if c.get("dpr") != 1: problems.append(f"dpr برابر {c.get('dpr')} است نه 1")
            if governing_browser and c.get("browser_version") != governing_browser:
                problems.append(f"browser_version برابر {c.get('browser_version')!r} است "
                                f"نه Chromium قفل‌شده 00/06 §2 ({governing_browser})")
            if isinstance(width, int) and isinstance(anch, str):
                for f, want_v in visual_cell_governing(anch, width).items():
                    if c.get(f) != want_v:
                        problems.append(f"{f} برابر {c.get(f)!r} است نه مقدار حاکم 00/06 §5 ({want_v!r})")
            for f in ("template_hash", "reference_hash", "fixture_hash",
                      "browser_version", "dpr"):
                if f in uniform and uniform[f] != c.get(f):
                    problems.append(f"{f} میان سلول‌ها یکدست نیست")
                else: uniform[f] = c.get(f)
            if problems:
                bad += 1
                if bad <= 10: fail("۶-manifest", f"{rel_m} {cid}: " + "؛ ".join(problems))
        if seen != expected_cells:
            fail("۶-manifest", f"{rel_m}: مجموعه شناسه+عرض کامل نیست؛ گمشده "
                 f"{sorted(expected_cells - seen)[:5]} و اضافه {sorted(seen - expected_cells)[:5]}")
        if len(filenames) != len(cells):
            fail("۶-manifest", f"{rel_m}: {len(cells)} سلول ولی {len(filenames)} نام فایل یکتا (۵۶۷ سلول = ۵۶۷ فایل)")
        # وجود واقعی فایل روی دیسک (دور اصلاح ۳): نام یکتا کافی نیست؛ هر
        # سلول فایل PNG غیرخالی خودش را در tests/visual/ دارد و فایل
        # اضافه بیرون manifest هم شکست است (۵۶۷ سلول = ۵۶۷ فایل واقعی).
        manifest_dir = mf.parent
        on_disk = {q.name for q in manifest_dir.glob("*.png")} \
            if manifest_dir.exists() else set()
        missing_files = sorted(set(filenames) - on_disk)
        extra_files = sorted(on_disk - set(filenames))
        if missing_files:
            fail("۶-manifest", f"{rel_m}: {len(missing_files)} فایل baseline روی دیسک نیست "
                 f"(نخستین: {missing_files[:5]})")
        if extra_files:
            fail("۶-manifest", f"{rel_m}: {len(extra_files)} فایل PNG بیرون manifest در "
                 f"tests/visual/ هست (نخستین: {extra_files[:5]})")
        bad_png = []
        for fname in sorted(set(filenames) & on_disk):
            fp = manifest_dir / fname
            try:
                head = fp.read_bytes()[:8]
            except OSError:
                head = b""
            if head != b"\x89PNG\r\n\x1a\n" or fp.stat().st_size <= 8:
                bad_png.append(fname)
        if bad_png:
            fail("۶-manifest", f"{rel_m}: {len(bad_png)} فایل baseline PNG معتبر غیرخالی نیست "
                 f"(نخستین: {bad_png[:5]})")
        if bad > 10: fail("۶-manifest", f"{rel_m}: {bad} سلول نامعتبر (فقط ۱۰ تای اول چاپ شد)")
        if len(cells) == EXP["visual_cells"] and not bad and seen == expected_cells \
                and not missing_files and not extra_files and not bad_png:
            info("۶-manifest", f"{rel_m}: ۵۶۷ سلول = ۵۶۷ فایل واقعی روی دیسک، اسکیمای کامل 00/06 §5 "
                 "(page/state و سلکتور از ماتریس حاکم، سه هش، Chromium قفل‌شده، DPR=1، "
                 "lazy/sticky/آفست اسکرول حاکم) مقابله شد")

    # ===== ADR و ریسک (JS-P0-T69 و T72) =====
    adr_rows = {}
    for line in doc08.splitlines():
        m = re.match(r"\| (ADR-(\d{3})) \|", line)
        if m:
            cells = split_row(line)
            if len(cells) >= 3: adr_rows[m.group(1)] = cells[2]
    adr_max = max((int(k[-3:]) for k in adr_rows), default=21)
    for n in range(1, adr_max + 1):
        k = f"ADR-{n:03d}"
        if k not in adr_rows: fail("ADR", f"{k} در 00/08 §۲ نیست"); continue
        st = adr_rows[k]
        if "پیشنهادی" in st or re.search(r"(?<!ن)باز(?![\w])", st):
            fail("ADR", f"{k}: وضعیت باز/پیشنهادی «{st[:60]}»")
        elif "پذیرفته" not in st and "جایگزین‌شده" not in st:
            fail("ADR", f"{k}: وضعیت نامشخص «{st[:60]}»")
    # جایگزین‌شده جزئی (فقط بند نام‌برده، بقیه حکم‌ها حاکم) با جایگزین‌شده
    # کامل یکی نیست (اصلاح دور ۵، ممیزی معمار): ADR-020/021 فقط بند CPM
    # جزئی جایگزین شده‌اند و خروجی نباید آن‌ها را کامل جایگزین‌شده بشمارد.
    adr_full, adr_partial = [], []
    for k, v in adr_rows.items():
        if "جایگزین‌شده جزئی" in v:
            m_clause = re.search(r"(بند [^؛|]+?) جایگزین‌شده جزئی", v)
            adr_partial.append(k + (f" (فقط {m_clause.group(1).strip()})" if m_clause else ""))
        elif "جایگزین‌شده" in v and "پذیرفته" not in v:
            adr_full.append(k)
        elif "جایگزین‌شده" in v:
            adr_partial.append(k)
    info("ADR", f"{fa_num(len(adr_rows))} ADR (001 تا {adr_max:03d})؛ جایگزین‌شده کامل: " +
         ("، ".join(adr_full) or "هیچ") + "؛ جایگزین‌شده جزئی (بقیه حکم‌ها حاکم): " +
         ("، ".join(adr_partial) or "هیچ") + "؛ باز: صفر" if not FAIL else
         f"{fa_num(len(adr_rows))} ADR بررسی شد")
    if "ADR-001 تا ADR-020" in doc08:
        warn("ADR", "پذیرش JS-P0-T69 هنوز «ADR-001 تا ADR-020» می‌گوید ولی ADR-021 هم هست؛ متن تسک باید به‌روز شود")
    risk_sec = doc08.split("## ۳. ریسک‌رجیستر")[1].split("## ۴.")[0]
    risks = []
    for line in risk_sec.splitlines():
        m = re.match(r"\| (R-\d{2}) \|", line)
        if m:
            cells = split_row(line)
            score = num(cells[2].split("=")[-1]) if len(cells) > 2 else None
            risks.append((m.group(1), score, cells[4] if len(cells) > 4 else ""))
    hi = [r for r in risks if (r[1] or 0) >= 12]
    for rid, score, owner in hi:
        if not owner.strip(): fail("ریسک", f"{rid} (امتیاز {score}) مالک ندارد")
    info("ریسک", f"{fa_num(len(risks))} ریسک، {fa_num(len(hi))} ریسک ≥۱۲ همه مالک‌دار: " +
         "، ".join(f"{r[0]}({fa_num(r[1])}، {r[2]})" for r in hi))

    # ===== مقابله ۸: grep متن‌های بازنده =====
    loser_literals = ["aggregate_cap_exceeded", "coupon_over_cap", "stock_unavailable",
        "quantity_limit", "permission_denied", "session_expired", "order_not_found",
        "src/Contracts/ProductCardDTO.php", "/catalog/search", "/catalog/query",
        "/catalog/compare", "/orders/track", "/archive/fragment", "نفر-روز",
        "price_state", "CatalogSearchDTO", "active_filters", "brand:{id"]
    DOC03 = "plan/00-discovery-and-architecture/03-routing-permalinks-and-system-pages.md"
    def pattern_region(rel, lines):
        """بازه معاف فقط فهرست الگوهای 00/06 §7 بند ۸ است، نه کل سند (دور اصلاح ۲):
        حکم بازنده‌ای که بیرون فهرست الگوها در خود 00/06 بنشیند قرمز است."""
        if rel != DOC06: return set()
        a = next((i for i, l in enumerate(lines, 1) if "**grep متن‌های بازنده" in l), None)
        b = next((i for i, l in enumerate(lines, 1) if l.startswith("## تسک‌های اتمی")), len(lines) + 1)
        return set(range(a, b)) if a else set()
    def doc03_sec5(rel, lines):
        if rel != DOC03: return set()
        a = next((i for i, l in enumerate(lines, 1) if l.startswith("## ۵.")), None)
        b = next((i for i, l in enumerate(lines, 1) if l.startswith("## تسک‌های اتمی")), len(lines) + 1)
        return set(range(a, b)) if a else set()
    # allowlist موردی نفی صریح سند حاکم: (فایل، الگو) -> (دلیل، locator)؛
    # اثرانگشت هش خط کامل در ALLOW_NEGATION_LINE_HASHES است.
    allow = {}
    for pat in ("/catalog/search", "/catalog/query", "/catalog/compare", "/orders/track", "/archive/fragment",
                "permission_denied", "session_expired", "order_not_found", "internal_error"):
        allow[("plan/00-discovery-and-architecture/04-contracts-and-data-model.md", pat)] = \
            ("جمله نفی صریح 00/04 §5", "باطل")
    allow[("plan/00-discovery-and-architecture/02-wordpress-dynamic-architecture.md",
           "src/Contracts/ProductCardDTO.php")] = ("جمله نفی صریح درخت 00/02 §3", "باطل")
    def allowed(rel, name, line):
        ent = ALLOW8.get((rel, name)) or allow.get((rel, name))
        if not ent: return False
        _reason, fingerprint = ent
        if not fingerprint: return False
        fps = fingerprint if isinstance(fingerprint, tuple) else (fingerprint,)
        if not any(fp in line for fp in fps): return False
        # Full-line hash fingerprint (audit r3 QA): the substring above is
        # only a locator; exemption requires this exact line's sha256.
        digest = hashlib.sha256(line.strip().encode("utf-8")).hexdigest()
        hashes = ALLOW8_LINE_HASHES.get((rel, name))
        if hashes is None:
            hashes = ALLOW_NEGATION_LINE_HASHES.get(rel, ())
        return digest in hashes
    exec_reports = sorted(q for q in (plan / "phase0-execution").glob("*.md")
                          if q.name != "plan-consistency-output.md")
    grep_files = files + exec_reports
    hits = 0
    def hit(rel, ln, name, extra="", line=""):
        nonlocal hits
        if allowed(rel, name, line): return
        fail("۸-بازنده", f"{rel}:{ln} «{name}»{extra}"); hits += 1
    # بودجه: نشان متریک ذاتی سقف است؛ نشان حجم (gzip/فونت/تصویر/JSON-LD/بک‌فیل)
    # فقط با واژه سقف برخورد است تا اندازه‌گیری موجودی رفرنس بودجه شمرده نشود.
    BUDGET_MARK = re.compile(r"LCP|TBT|CLS|TTFB|INP|p95|کوئری DB|سقف کوئری|درخواست بار اول")
    BUDGET_SIZE_MARK = re.compile(r"gzip|وزن کل|وزن تصویر|تصویر LCP|JSON-LD|فونت|بک‌فیل")
    # مقادیر حاکم README §۷ برای مقابله عددِ همراه ارجاع (دور اصلاح ۳ و ۴):
    # ارجاع README §۷ معافیت کور نیست و عدد باید عین مقدار حاکمِ همان
    # متریک باشد، نه هر مقدار هم‌واحد جدول (دور ۴: «LCP برابر ۴۰۰ms» که
    # سقف TTFB است و «فونت ۲۰KB» که سقف JS است هر دو قرمزند). واحدهای
    # KiB/MiB و seconds/milliseconds هم شناخته و نرمال می‌شوند.
    sec7 = readme.split("## ۷.")[1].split("## ۸.")[0] if "## ۷." in readme else ""
    # اصلاح دور ۶ (ممیزی QA): واحد حجمی به بزرگی حروف حساس نیست («20kB»
    # فرار می‌کرد) و متریک انگلیسی کامل «JavaScript» هم نشان JS است
    # («JavaScript bundle cap: twenty kilobytes» فرار می‌کرد)؛ طرح
    # کوچک‌نویس `javascript:` نشان متریک نیست تا متن مشروع طرح URL
    # برخورد بودجه نشود و واحد لاتین چسبیده به حرف دیگر واحد نیست
    # («kbps» نرخ است نه سقف حجمی)؛ «256gb» بازنده هم بی‌نشان متریک
    # نزدیک برخورد نیست.
    JS_TOKEN = r"(?:JS|JavaScript|Javascript|JAVASCRIPT|javascript(?!:))"
    SIZE_UNIT = (r"(?:(?i:KiB|MiB|GiB|KB|MB|GB|kilobytes?|megabytes?|"
                 r"gigabytes?|bytes?)(?![A-Za-z])|"
                 r"کیلوبایت|مگابایت|گیگابایت|بایت)")
    BUDGET_UNIT = (r"(?:milliseconds?|seconds?|secs?|ms|"
                   r"(?i:KiB|MiB|GiB|KB|MB|GB)|٪|%|"
                   r"(?i:kilobytes?|megabytes?|gigabytes?)|"
                   r"کیلوبایت|مگابایت|گیگابایت|"
                   r"میلی‌ثانیه|ثانیه|دقیقه|بایت|(?i:bytes?)|"
                   r"(?<![A-Za-z])B(?![A-Za-z])|"
                   r"(?<![A-Za-z])s(?![A-Za-z]))(?![A-Za-z])")
    NUMU = r"([0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?)\s*(" + BUDGET_UNIT + r")"
    def norm_budget(value, unit):
        u = unit.lower()
        if u in ("میلی‌ثانیه", "millisecond", "milliseconds"): return (value, "ms")
        if u in ("ثانیه", "second", "seconds", "sec", "secs"): return (value, "s")
        if u in ("kib", "kb", "kilobyte", "kilobytes", "کیلوبایت"):
            return (value, "KB")
        if u in ("mib", "mb", "megabyte", "megabytes", "مگابایت"):
            return (value, "MB")
        if u in ("gib", "gigabyte", "gigabytes", "گیگابایت"):
            return (value * 1024, "MB")
        if u == "gb": return (value, "GB")
        if u in ("بایت", "byte", "bytes", "b"): return (value / 1024, "KB")
        if unit == "٪": return (value, "%")
        return (value, unit)
    def budget_value_ok(value, unit, allowed):
        v, u = norm_budget(value, unit)
        if (v, u) in allowed: return True
        conv = {("ms", "s"): v / 1000, ("s", "ms"): v * 1000,
                ("KB", "MB"): v / 1024, ("MB", "KB"): v * 1024,
                ("دقیقه", "s"): v * 60, ("s", "دقیقه"): v / 60}
        return any((conv[(u, au)], au) in allowed
                   for _av, au in allowed if (u, au) in conv)
    GOVERNING_BUDGET = set()
    for _v, _u in re.findall(NUMU, sec7):
        GOVERNING_BUDGET.add(norm_budget(float(fa2en(_v)), _u))
    def governing_budget_ok(value, unit):
        return budget_value_ok(value, unit, GOVERNING_BUDGET)
    # جدول حاکم متریک‌به‌متریک از خود §۷ پارس می‌شود (نه عدد دستی در کد):
    METRIC_BUDGET = defaultdict(set)
    def add_metric(metric, text):
        for _v, _u in re.findall(NUMU, text or ""):
            METRIC_BUDGET[metric].add(norm_budget(float(fa2en(_v)), _u))
    def add_metric_unitless(metric, text):
        m = re.search(r"([0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?)", text or "")
        if m: METRIC_BUDGET[metric].add((float(fa2en(m.group(1))), ""))
    # مقابله بودجه مسیرمحور (اصلاح دور ۵، ممیزی SEO): عدد همراه ارجاع و نام
    # مسیر فقط با سقف همان ردیف مسیر سنجیده می‌شود؛ «JS خانه ۲۲KB» سقف
    # فروشگاه است و برای خانه قرمز است، هرچند در جدول §۷ هست.
    ROUTE_KEYWORDS = [
        ("خانه", ("خانه",)), ("فروشگاه", ("فروشگاه",)),
        ("تک‌محصول", ("تک‌محصول", "تک محصول")), ("مقایسه", ("مقایسه",)),
        ("مجله", ("مجله", "مقاله", "خدمات")),
        ("قیمت روزانه", ("قیمت روزانه", "همه دسته‌ها", "فرود برند", "نتیجه جستجو")),
        ("سبد", ("سبد", "ثبت سفارش", "پیگیری")),
        ("پنل", ("پنل کلاسیک", "پنل")),
    ]
    ROUTE_BUDGET = []  # [(keywords, {metric: {(value, unit)}})]
    for _line in sec7.splitlines():
        if not _line.lstrip().startswith("|"): continue
        _cells = split_row(_line)
        if is_sep(_cells): continue
        if len(_cells) >= 7 and "LCP" not in _cells[1]:
            _route = defaultdict(set)
            def _radd(metric, text, _route=_route):
                for _v, _u in re.findall(NUMU, text or ""):
                    _route[metric].add(norm_budget(float(fa2en(_v)), _u))
            _radd("LCP", _cells[1]); _radd("TBT", _cells[2])
            _mcls = re.search(r"([0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?)", _cells[3])
            if _mcls: _route["CLS"].add((float(fa2en(_mcls.group(1))), ""))
            _radd("JS", _cells[4]); _radd("CSS", _cells[5])
            for _m in re.finditer(r"TTFB[^؛|]*?" + NUMU, _cells[6]):
                _route["TTFB"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            for _m in re.finditer(r"DB\s*≤\s*([0-9۰-۹]+)\s*کوئری", _cells[6]):
                _route["DB"].add((float(fa2en(_m.group(1))), "کوئری"))
            for _m in re.finditer(r"DB[^؛|]*?" + NUMU, _cells[6]):
                _route["DB-time"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            for _m in re.finditer(r"وزن کل[^؛|]*?" + NUMU, _cells[6]):
                _route["total-weight"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            for _prefix, _kws in ROUTE_KEYWORDS:
                if _cells[0].startswith(_prefix):
                    ROUTE_BUDGET.append((_kws, dict(_route))); break
            add_metric("LCP", _cells[1]); add_metric("TBT", _cells[2])
            add_metric_unitless("CLS", _cells[3])
            add_metric("JS", _cells[4]); add_metric("CSS", _cells[5])
            _extra = _cells[6]
            for _m in re.finditer(r"TTFB[^؛|]*?" + NUMU, _extra):
                METRIC_BUDGET["TTFB"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            for _m in re.finditer(r"DB\s*≤\s*([0-9۰-۹]+)\s*کوئری", _extra):
                METRIC_BUDGET["DB"].add((float(fa2en(_m.group(1))), "کوئری"))
            for _m in re.finditer(r"DB[^؛|]*?" + NUMU, _extra):
                METRIC_BUDGET["DB-time"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            for _m in re.finditer(r"وزن کل[^؛|]*?" + NUMU, _extra):
                METRIC_BUDGET["total-weight"].add(norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
        elif len(_cells) == 3:
            _name, _cap = _cells[0], _cells[1]
            if "INP" in _name: add_metric("INP", _cap)
            if "LCP میدانی" in _name:
                _parts = _cap.split("/")
                add_metric("LCP", _parts[0])
                if len(_parts) > 1: add_metric_unitless("CLS", _parts[1])
            if "درخواست بار اول" in _name: add_metric_unitless("requests", _cap)
            if "وزن تصویر" in _name:
                for _label, _metric in (("تصویر LCP", "image-lcp"),
                                        ("مجموع تصاویر", "images-total"),
                                        ("JSON-LD", "JSON-LD")):
                    for _m in re.finditer(re.escape(_label) + r"[^؛|]*?" + NUMU, _cap):
                        METRIC_BUDGET[_metric].add(
                            norm_budget(float(fa2en(_m.group(1))), _m.group(2)))
            if "TTFB میدانی" in _name: add_metric("TTFB", _cap)
            if "p95" in _cap:
                add_metric("p95", _cap)
                if _name.startswith("REST"): add_metric("p95-rest", _cap)
            if "بک‌فیل" in _name: add_metric("backfill", _cap)
            if "فونت" in _name: add_metric("font", _cap)
    METRIC_MENTION = [
        (r"تصویر LCP", "image-lcp"),
        (r"مجموع تصاویر|تصاویر هر (?:ریل|گالری)", "images-total"),
        (r"JSON-LD", "JSON-LD"), (r"فونت", "font"), (r"LCP", "LCP"),
        (r"JS\s*/\s*CSS", ("JS", "CSS")),
        (r"(?<![A-Za-z])" + JS_TOKEN + r"(?![A-Za-z])", "JS"),
        (r"(?<![A-Za-z])CSS(?![A-Za-z])", "CSS"),
        (r"TTFB", "TTFB"), (r"TBT", "TBT"), (r"CLS", "CLS"), (r"INP", "INP"),
        (r"(?<![A-Za-z])DB(?![A-Za-z])|کوئری", "DB"),
        (r"وزن کل", "total-weight"), (r"بک‌فیل", "backfill"),
        (r"درخواست بار اول", "requests"), (r"p95", "p95"),
        (r"gzip", ("JS", "CSS")),
    ]
    def metric_budget_ok_at(seg, pos, value, unit):
        """عدد همراه ارجاع فقط با سقف متریک نزدیک خودش سنجیده می‌شود."""
        mentions = []
        for pat, metric in METRIC_MENTION:
            for m in re.finditer(pat, seg):
                mentions.append((m.start(), m.end(), metric))
        mentions.sort(key=lambda t: (t[0], -(t[1] - t[0])))
        kept, occupied = [], []
        for a, b, metric in mentions:
            if any(a < ob and oa < b for oa, ob in occupied): continue
            kept.append((a, b, metric)); occupied.append((a, b))
        if not kept:
            return governing_budget_ok(value, unit)
        # نشان پیش از عدد مالک آن است («بک‌فیل ≤۵ دقیقه و p95 …» عدد مال
        # بک‌فیل است نه p95 بعدی)؛ فقط اگر نشان پیشینی نیست، نزدیک‌ترین
        # نشان پس از عدد («۴۰۰ms برای TTFB») گرفته می‌شود.
        preceding = [t for t in kept if t[1] <= pos]
        if preceding:
            _a, _b, metric = max(preceding, key=lambda t: t[1])
        else:
            _a, _b, metric = min(kept, key=lambda t: t[0])
        metrics = metric if isinstance(metric, tuple) else (metric,)
        if "p95" in metrics and "REST" in seg:
            metrics = ("p95-rest",)
        # مسیر نام‌برده در همان بند، سقف را به ردیف همان مسیر می‌بندد؛
        # چند مسیر در یک بند مبهم است و مقابله متریک‌محور کلی می‌ماند.
        route_rows = [row for kws, row in ROUTE_BUDGET
                      if any(kw in seg for kw in kws)]
        for m in metrics:
            key = "DB-time" if m == "DB" and norm_budget(value, unit)[1] == "ms" else m
            if len(route_rows) == 1 and route_rows[0].get(key):
                if budget_value_ok(value, unit, route_rows[0][key]):
                    return True
                continue
            if budget_value_ok(value, unit, METRIC_BUDGET.get(key, set())):
                return True
        return False
    BUDGET_NUM = re.compile(r"[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*" + BUDGET_UNIT)
    CAP_WORD = re.compile(r"سقف|حداکثر|≤|برابر|بیش از|زیر|تا\s|maximum|at most")
    RATE_OK = {"دقیقه": {10, 20, 30, 60, 120}, "ساعت": {3, 5, 10, 50}}
    VIS_WIDTHS = {1440, 1160, 960, 959, 730, 650, 390, 364, 320}
    def strip_ids(seg):
        seg = ID_RE.sub("", seg)
        seg = re.sub(r"§\s*[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?", "", seg)
        seg = re.sub(r"(?<![A-Za-z0-9])G[0-8](?![0-9])", "", seg)
        return seg
    # عدد واژه‌ای + واحد واژه‌ای هم بازچاپ بودجه است (اصلاح دور ۵، ممیزی QA:
    # «حداکثر بیست کیلوبایت» و «20 kilobytes» فرار می‌کردند). عدد فارسی
    # مرکب («بیست‌وپنج»، «یک‌صد و بیست») و انگلیسی («twenty-five») پارس
    # می‌شود تا با ارجاع README §۷ هم متریک‌محور سنجیده شود، نه معاف کور.
    FA_WORD_NUM = {"صفر": 0, "یک": 1, "دو": 2, "سه": 3, "چهار": 4, "پنج": 5,
                   "شش": 6, "هفت": 7, "هشت": 8, "نه": 9, "ده": 10,
                   "یازده": 11, "دوازده": 12, "سیزده": 13, "چهارده": 14,
                   "پانزده": 15, "شانزده": 16, "هفده": 17, "هجده": 18,
                   "نوزده": 19, "بیست": 20, "سی": 30, "چهل": 40, "پنجاه": 50,
                   "شصت": 60, "هفتاد": 70, "هشتاد": 80, "نود": 90,
                   "صد": 100, "یک‌صد": 100, "دویست": 200, "سیصد": 300,
                   "چهارصد": 400, "پانصد": 500, "ششصد": 600, "هفتصد": 700,
                   "هشتصد": 800, "نهصد": 900, "هزار": 1000}
    EN_WORD_NUM = {"zero": 0, "one": 1, "two": 2, "three": 3, "four": 4,
                   "five": 5, "six": 6, "seven": 7, "eight": 8, "nine": 9,
                   "ten": 10, "eleven": 11, "twelve": 12, "thirteen": 13,
                   "fourteen": 14, "fifteen": 15, "sixteen": 16,
                   "seventeen": 17, "eighteen": 18, "nineteen": 19,
                   "twenty": 20, "thirty": 30, "forty": 40, "fifty": 50,
                   "sixty": 60, "seventy": 70, "eighty": 80, "ninety": 90,
                   "hundred": 100, "thousand": 1000}
    SIZE_UNIT_WORD = (r"کیلوبایت|مگابایت|گیگابایت|بایت|"
                      r"(?i:kilobytes?|megabytes?|gigabytes?|bytes?)"
                      r"(?![A-Za-z])")
    def _word_num_value(tokens, table):
        total, current = 0, 0
        for tok in tokens:
            if tok not in table: return None
            v = table[tok]
            if v == 1000:
                total += (current or 1) * 1000; current = 0
            elif v == 100:
                current = (current or 1) * 100
            else:
                current += v
        return total + current
    def word_budget_numbers(seg):
        """[(pos, value, unit)] عدد واژه‌ای چسبیده به واحد حجمی واژه‌ای."""
        out = []
        if not re.search(SIZE_UNIT_WORD, seg): return out
        for m in re.finditer(SIZE_UNIT_WORD, seg):
            before = seg[:m.start()].rstrip()
            fa_tokens = [t for t in re.split(r"[\s‌]+", before)
                         if t and t != "و"][-4:]
            # فقط دنباله پایانیِ همه‌واژه‌عددی شمرده می‌شود
            run = []
            for tok in reversed(fa_tokens):
                if tok in FA_WORD_NUM: run.append(tok)
                else: break
            if run:
                run.reverse()
                # «و» میان اجزا باید واقعاً در متن باشد یا نیم‌فاصله؛
                # دنباله بدون پیوند («بیست پنج کیلوبایت») عدد مرکب نیست
                phrase = before[before.rfind(run[0]):]
                if len(run) == 1 or re.search(r"و|‌", phrase):
                    val = _word_num_value(run, FA_WORD_NUM)
                    if val is not None:
                        out.append((before.rfind(run[0]), float(val), m.group()))
                        continue
            en_tokens = [t.lower() for t in re.split(r"[\s-]+", before)
                         if t and t.lower() != "and"][-4:]
            run = []
            for tok in reversed(en_tokens):
                if tok in EN_WORD_NUM: run.append(tok)
                else: break
            if run:
                run.reverse()
                val = _word_num_value(run, EN_WORD_NUM)
                if val is not None:
                    out.append((m.start(), float(val), m.group()))
        return out
    for f in grep_files:
        rel = str(f.relative_to(root))
        section = ""
        doc_lines = f.read_text(encoding="utf-8").splitlines()
        exempt = pattern_region(rel, doc_lines)
        for ln, line in enumerate(doc_lines, 1):
            if line.startswith("## "): section = line[3:].strip()
            # لاگ ضربان حکم حاکم نیست (اصلاح دور ۵): بخش Heartbeat در
            # BUILD-STATE و کل WATCHDOG-LOG از grep بیرون‌اند، همان دلیل
            # بیرون‌بودنشان از هش؛ نقل عدد اندازه‌گیری در لاگ بازچاپ بودجه
            # نیست. بخش وضعیت BUILD-STATE داخل grep می‌ماند.
            if rel == "plan/WATCHDOG-LOG.md": continue
            if rel == "plan/BUILD-STATE.md" and section == "Heartbeat": continue
            in_pattern_list = ln in exempt
            if not in_pattern_list:
                for pat in loser_literals:
                    if pat in line and not allowed(rel, pat, line):
                        fail("۸-بازنده", f"{rel}:{ln} «{pat}»"); hits += 1
                if re.search(r"(?<![A-Za-z0-9_])internal_error(?![A-Za-z0-9_])", line) \
                   and not allowed(rel, "internal_error", line):
                    fail("۸-بازنده", f"{rel}:{ln} «internal_error»"); hits += 1
            if re.search(r"JS-P[0-8]-T[0-9]{2}[a-z]\b", line):
                fail("۸-بازنده", f"{rel}:{ln} پسوند حرفی شناسه تسک"); hits += 1
            # coupon_cap_exceeded: فقط شکل‌های مجاز 00/06 §7
            if "coupon_cap_exceeded" in line and not in_pattern_list:
                ok_form = bool(re.search(r"details\.reason\s*=\s*'?seller_cap'?|details:\{reason:'seller_cap'\}|reason:'seller_cap'", line))
                distinction = ("seller_cap" in line and "coupon_invalid" in line and "aggregate_cap" in line
                               and any(w in line for w in ("هرگز", "نیست", "فقط `coupon_invalid`", "معتبر نیست")))
                ok_allow = (allowed(rel, "coupon_cap_exceeded", line)
                            or (rel.endswith("08-phase-8-optimization-security-and-qa/02-performance-security-and-qa-checklist.md")
                                and ("خودش (REST)" in line or "JS-P8-T37" in line))
                            or (rel.endswith("08-decisions-risks-and-traceability.md")
                                and any(a in line for a in ("ADR-014", "ADR-020", "ADR-021")))
                            or "کد ذخیره کوپن بالای سقف فروشنده فقط `coupon_cap_exceeded` حاکم است" in line)
                aggregate_attributed = any(
                    "coupon_cap_exceeded" in seg and "aggregate_cap" in seg
                    and "coupon_invalid" not in seg
                    and not any(w in seg for w in ("هرگز", "نیست", "معتبر نیست", "نمی‌شود"))
                    for seg in re.split(r"؛|\.\s", line))
                if aggregate_attributed or not (ok_form or distinction or ok_allow):
                    fail("۸-بازنده", f"{rel}:{ln} coupon_cap_exceeded بیرون شکل‌های مجاز 00/06 §7"); hits += 1
            if re.search(r"سلول|baseline|manifest|ماتریس", line):
                for n in re.findall(r"([0-9۰-۹]{3})\s*سلول", line):
                    v = int(fa2en(n))
                    if v != 567 and not allowed(rel, f"cell-subtotal-{v}", line) \
                       and not allowed(rel, f"cell-count-{v}", line):
                        fail("۸-سلول", f"{rel}:{ln} شمارش سلول {n} ≠ ۵۶۷"); hits += 1
            # الگوهای معنایی: نفی فقط در همان بند الگو معاف می‌کند
            if not in_pattern_list:
                for name, pat in SEMANTIC8:
                    found = False
                    for seg in semantic_clauses(line):
                        for m in re.finditer(pat, seg):
                            if name == "sms-v1-channel" and "نبود پیامک" in seg:
                                continue
                            # نفی فقط گره‌خورده به خود الگو معاف می‌کند (دور اصلاح ۳)
                            if negated_for_match(seg, m):
                                continue
                            hit(rel, ln, name, line=line); found = True; break
                        if found: break
            if "ماتریس capability" in line and not in_pattern_list and "ماتریس capability دوم" not in line:
                hit(rel, ln, "capability-matrix-mention", " (ماتریس یگانه فقط فاز ۲ §7.1 است)", line)
            if rel != GOVERNING_CAP and not in_pattern_list:
                if re.match(r"#{2,4}\s.*ماتریس (?:نقش|قابلیت|دسترسی|capability)", line):
                    hit(rel, ln, "capability-second-matrix", " (تیتر ماتریس بیرون فاز ۲ §7.1)", line)
                if line.lstrip().startswith("|") and ln < len(doc_lines) \
                        and is_sep(split_row(doc_lines[ln])):
                    hdr = " ".join(split_row(line))
                    if (any(w in hdr for w in ("نقش", "role")) and
                            any(w in hdr for w in ("capability", "قابلیت", "دسترسی"))):
                        hit(rel, ln, "capability-second-matrix", " (هدر جدول نقش/capability بیرون فاز ۲ §7.1)", line)
            # بودجه بیرون README §۷: ارجاع README §۷ فقط همان بند را معاف می‌کند،
            # نه کل خط؛ واحد فارسی/بایت/B و عدد بی‌واحد با واژه سقف و عدد در
            # بند/خط مجاور هم گرفته می‌شود.
            in_readme7 = rel == "plan/README.md" and section.startswith("۷.")
            if not in_readme7 and not in_pattern_list:
                def near(mark_spans, num_spans, dist=60):
                    return any(abs(a - b) <= dist for a, _ in mark_spans
                               for b, _ in num_spans)
                def seg_budget_hit(seg):
                    if "/csp-report" in seg or "/rum" in seg: return False
                    if re.match(r"\|\s*`/(?:rum|csp-report)`", line): return False
                    if "README §۷" in seg or "README §7" in seg:
                        # ارجاع با عدد: عدد باید عین سقف حاکم همان متریک باشد
                        # (دور ۴، نه هر مقدار هم‌واحد جدول §۷)
                        if BUDGET_MARK.search(seg) or BUDGET_SIZE_MARK.search(seg) \
                                or re.search(JS_TOKEN + r"|CSS|DB", seg):
                            for nm in re.finditer(NUMU, seg):
                                if not metric_budget_ok_at(
                                        seg, nm.start(),
                                        float(fa2en(nm.group(1))), nm.group(2)):
                                    return True
                            for _pos, _val, _unit in word_budget_numbers(seg):
                                if not metric_budget_ok_at(seg, _pos, _val, _unit):
                                    return True
                            # شمارش بی‌واحد متریک‌دار هم با ارجاع سنجیده می‌شود:
                            # DB کوئری، CLS و درخواست بار اول
                            for pat, metric, unit in (
                                    (r"([0-9۰-۹]+)\s*کوئری", "DB", "کوئری"),
                                    (r"CLS[^؛|]{0,20}?(?:≤|برابر|حداکثر|=|:)\s*([0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?)", "CLS", ""),
                                    (r"درخواست بار اول[^؛|]{0,20}?(?:≤|برابر|حداکثر|=|:)\s*([0-9۰-۹]+)", "requests", "")):
                                for nm in re.finditer(pat, seg):
                                    if not budget_value_ok(
                                            float(fa2en(nm.group(1))), unit,
                                            METRIC_BUDGET.get(metric, set())):
                                        return True
                        return False
                    # قالب‌های صریح JS/CSS و DB: ≤ و «حداکثر»/maximum هر دو
                    # (دور ۴: فرم حداکثر پیش‌تر فرار می‌کرد) و KiB/MiB
                    capform = r"(?:≤|<=|حداکثر|سقف|maximum|max\.?|at most)"
                    sizeunit = SIZE_UNIT
                    if re.search(
                            r"(?:" + JS_TOKEN + r"|CSS)[^\n؛|]{0,25}" + capform +
                            r"\s*[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*" + sizeunit +
                            r"|" + capform +
                            r"\s*[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*" + sizeunit +
                            r"[^\n؛|]{0,25}(?:" + JS_TOKEN + r"|CSS)"
                            r"|DB[^\n؛|]{0,20}" + capform + r"\s*[0-9۰-۹]+\s*کوئری"
                            r"|" + capform + r"\s*[0-9۰-۹]+\s*کوئری[^\n؛|]{0,20}DB"
                            r"|[0-9۰-۹]+\s*کوئری\s*DB", seg):
                        return True
                    # نشان JS/CSS با عدد حجمی نزدیک، با یا بدون واژه سقف و
                    # با هر فاصله‌ای میان حداکثر و متریک، بازچاپ بودجه است
                    # (اصلاح دور ۵: «حداکثر وزن JS قالب 20KB»، «JS budget
                    # is 20 kilobytes» و «JS قالب ≤ 20000 bytes»).
                    js_marks = [m.span() for m in re.finditer(
                        r"(?<![A-Za-z])(?:" + JS_TOKEN + r"|CSS)(?![A-Za-z])",
                        seg)]
                    size_nums = [m.span() for m in re.finditer(
                        r"[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*" + sizeunit, seg)]
                    if js_marks and size_nums and near(js_marks, size_nums):
                        return True
                    word_nums = word_budget_numbers(seg)
                    if word_nums and (js_marks or BUDGET_MARK.search(seg)
                                      or BUDGET_SIZE_MARK.search(seg)
                                      or CAP_WORD.search(seg)):
                        return True
                    marks = [m.span() for m in BUDGET_MARK.finditer(seg)]
                    if CAP_WORD.search(seg):
                        marks += [m.span() for m in BUDGET_SIZE_MARK.finditer(seg)]
                    # نشان حجم با عدد KB/MB/KiB بدون واژه سقف هم بازچاپ است
                    # («فونت 999KB است»)؛ اندازه‌گیری بایتی موجودی برخورد نیست.
                    size_marks = [m.span() for m in BUDGET_SIZE_MARK.finditer(seg)]
                    # فقط واحد کیلو/مگا/گیگا (مخفف یا واژه‌ای، بی‌حساسیت
                    # حروف)؛ بایت/bytes موجودی رفرنس برخورد نیست.
                    kb_nums = [m.span() for m in re.finditer(
                        r"[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*"
                        r"(?:(?i:KiB|MiB|GiB|KB|MB|GB|kilobytes?|"
                        r"megabytes?|gigabytes?)(?![A-Za-z])|"
                        r"کیلوبایت|مگابایت|گیگابایت)", seg)]
                    if size_marks and kb_nums and near(size_marks, kb_nums):
                        return True
                    if not marks: return False
                    nums = [m.span() for m in BUDGET_NUM.finditer(seg)]
                    if nums and near(marks, nums): return True
                    # عدد بی‌واحد با واژه سقف نزدیک نشان: «LCP حداکثر ۹۹۹۹»
                    cap_nums = [m.span() for m in re.finditer(
                        r"(?:سقف|حداکثر|≤|برابر)\s*\*?\*?[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?",
                        strip_ids(seg))]
                    metric_marks = [m.span() for m in BUDGET_MARK.finditer(seg)]
                    return bool(cap_nums and metric_marks
                                and near(metric_marks, cap_nums))
                budget_hit = any(seg_budget_hit(t)
                                 for _a, _b, t in clauses(line))
                if not budget_hit:
                    # جداکردن با «؛» نشان را از عدد جدا نمی‌کند (دور ۴):
                    # «فونت قالب؛ 999KB است» همان بازچاپ بودجه است. فقط
                    # وقتی نشان و عدد واقعاً دو سوی نقطه‌ویرگول‌اند بند
                    # مجاور به هم چسبانده می‌شود، نه هر دو بند خط.
                    def has_mark(x):
                        return bool(BUDGET_MARK.search(x)
                                    or BUDGET_SIZE_MARK.search(x)
                                    or re.search(JS_TOKEN + r"|CSS|DB", x))
                    def has_num(x):
                        return bool(BUDGET_NUM.search(x)
                                    or word_budget_numbers(x)
                                    or re.search(r"[0-9۰-۹]+\s*کوئری", x))
                    clause_texts = re.split(r"[؛;]", line)
                    for i in range(len(clause_texts) - 1):
                        a, b = clause_texts[i], clause_texts[i + 1]
                        # فقط بندهای کوتاهِ نشان/عدد («فونت قالب؛ 999KB
                        # است») چسبانده می‌شوند؛ بند بلند موجودی/تاریخی که
                        # عددش مال موضوع دیگری است برخورد نیست.
                        if len(a.strip()) > 64 or len(b.strip()) > 64:
                            continue
                        if (has_mark(a) and not has_num(a) and has_num(b)) or \
                           (has_num(a) and has_mark(b) and not has_num(b)):
                            if seg_budget_hit(a + " " + b):
                                budget_hit = True; break
                if not budget_hit:
                    # نشان و واژه سقف در این خط، عدد با واحد در خط بعدی
                    if (BUDGET_MARK.search(line) or BUDGET_SIZE_MARK.search(line)) \
                            and CAP_WORD.search(line) and not BUDGET_NUM.search(line) \
                            and "README §۷" not in line and ln < len(doc_lines) \
                            and re.match(r"\s*(?:عدد|سقف|حداکثر|≤|=)?\s*\*?\*?[0-9۰-۹]+(?:[٫.][0-9۰-۹]+)?\s*(?:ms|seconds?|ثانیه|میلی‌ثانیه|"
                                         + SIZE_UNIT + r")(?![A-Za-z])",
                                         doc_lines[ln]):
                        budget_hit = True
                if budget_hit:
                    hit(rel, ln, "budget", " (عدد بودجه بیرون README §۷)", line)
            # سقف per_page فقط ۲۴/۶۰ و limit هدر حداکثر ۱۲: قالب‌های عبارت‌بندی
            # لنگردار به خود پارامتر (عدد پیش/پس از پارامتر، «حداکثر آن»،
            # «سقف صفحه‌بندی ۹۹۹ برای per_page»)؛ عدد نامرتبط بند برخورد نیست.
            if not in_pattern_list:
                NUM = r"([0-9۰-۹]+)"
                pp_pats = [
                    r"per_page`?\s*(?:=|:|≤|<)\s*" + NUM,
                    r"per_page`?\s+(?:حداکثر|سقف|پیش‌فرض|فقط|برابر)(?:\s+آن)?\s*(?:=|:|≤)?\s*" + NUM,
                    r"per_page`?\s+" + NUM + r"\b",
                    r"(?:سقف|حداکثر)\s+(?:صفحه‌بندی\s+)?" + NUM + r"\s+(?:برای\s+)?`?per_page",
                    r"(?:سقف|حداکثر)\s*`?per_page`?[^؛|0-9۰-۹]{0,15}" + NUM,
                    NUM + r"\s*(?:برای|مقدار)\s*`?per_page",
                    r"per_page`?[^\n؛|]{0,20}سقف\s*\*?\*?" + NUM,
                ]
                seen_pp = set()
                for pat in pp_pats:
                    for nm in re.finditer(pat, line):
                        v = int(fa2en(nm.group(1)))
                        if v not in (24, 60) and v not in seen_pp:
                            seen_pp.add(v)
                            hit(rel, ln, "per_page-cap", f" (مقدار {nm.group(1)} غیر از ۲۴/۶۰)", line)
                lim_pats = [
                    r"(?<![A-Za-z_-])limit`?\s*(?:=|:|≤|<)\s*" + NUM,
                    r"(?<![A-Za-z_-])limit`?\s+(?:هدر\s*)?(?:حداکثر|سقف|پیش‌فرض|برابر)(?:\s+آن)?\s*(?:=|:|≤)?\s*" + NUM,
                    r"(?:سقف|حداکثر)\s+(?:هدر\s+)?" + NUM + r"\s+(?:برای\s+)?`?limit(?![A-Za-z_-])",
                    r"(?:سقف|حداکثر)\s*`?limit`?[^؛|0-9۰-۹]{0,15}" + NUM,
                    NUM + r"\s*(?:برای|مقدار)\s*`?limit(?![A-Za-z_-])",
                ]
                seen_lim = set()
                for pat in lim_pats:
                    for nm in re.finditer(pat, line):
                        v = int(fa2en(nm.group(1)))
                        if 12 < v and v not in seen_lim:
                            seen_lim.add(v)
                            hit(rel, ln, "limit-cap", f" (مقدار {nm.group(1)} بیش از ۱۲)", line)
            # نرخ غیر از 00/04 §5.4: «۹۹۹/دقیقه»، «۹۹۹ در دقیقه»، «۹۹۹ در هر ساعت»، 999/min
            if not in_pattern_list:
                rate_pats = [r"([0-9۰-۹]+)\s*/\s*(دقیقه|ساعت)",
                             r"([0-9۰-۹]+)\s+(?:در(?:\s+هر)?|بر)\s+(دقیقه|ساعت)",
                             r"([0-9۰-۹]+)\s+(?:بار|مرتبه)\s+(?:در(?:\s+هر)?|بر)\s+(دقیقه|ساعت)",
                             r"([0-9۰-۹]+)\s+(?:بار|مرتبه)\s*/\s*(دقیقه|ساعت)"]
                for pat in rate_pats:
                    for nm in re.finditer(pat, line):
                        if int(fa2en(nm.group(1))) not in RATE_OK[nm.group(2)]:
                            hit(rel, ln, "rate-value", f" ({nm.group(1)}/{nm.group(2)} بیرون 00/04 §5.4)", line)
                for nm in re.finditer(r"([0-9۰-۹]+)\s*/\s*(min|hour|hr)\b", line):
                    period = "دقیقه" if nm.group(2) == "min" else "ساعت"
                    if int(fa2en(nm.group(1))) not in RATE_OK[period]:
                        hit(rel, ln, "rate-value", f" ({nm.group(1)}/{nm.group(2)} بیرون 00/04 §5.4)", line)
            for nm in re.finditer(r"جمع‌آورنده(?:‌اش)?\s*(?:تسک جدا\s*|تسک\s*)?`?(JS-P[0-8]-T[0-9]{2})", line):
                if nm.group(1) != "JS-P8-T45" and not in_pattern_list:
                    hit(rel, ln, "rum-collector-task", f" ({nm.group(1)})", line)
            for nm in re.finditer(r"(?:تعداد )?نسخه پشتیبان[^\n]{0,45}?([0-9۰-۹]+)\s*نسخه", line):
                if int(fa2en(nm.group(1))) != 5 and not in_pattern_list:
                    hit(rel, ln, "option-backup-version", f" ({nm.group(1)})", line)
            # عرض بصری بیرون نه عرض README §۲.۱: «عرض ۹۹۹»، «999px»، «width=999»
            if not in_pattern_list:
                for _a, _b, seg in clauses(line):
                    if not re.search(r"اسکرین‌شات|baseline|manifest|سلول بصری|viewport", seg):
                        continue
                    for nm in re.finditer(r"عرض\s*(?:اسکرین‌شات|baseline|manifest|viewport)?\s*(?:برابر|:|=)?\s*\*?\*?([0-9۰-۹]{3,4})\b|width\s*[=:]?\s*([0-9۰-۹]{3,4})\b|(?:اسکرین‌شات|baseline|viewport)[^؛|]{0,60}?([0-9۰-۹]{3,4})\s*px|([0-9۰-۹]{3,4})\s*px[^؛|]{0,40}?(?:اسکرین‌شات|baseline)", seg):
                        v = int(fa2en(next(g for g in nm.groups() if g)))
                        if v not in VIS_WIDTHS:
                            hit(rel, ln, "visual-width", f" (عرض {v} بیرون ماتریس README §۲.۱)", line)
    # توالی canonical بیرون 00/03 §5 و فهرست الگوهای 00/06 §7 بند ۸
    keys = r"(?:s|brand|attr_storage|attr_ram|attr_color|attr_\{slug\}|min_price|max_price|in_stock|inquiry|orderby|per_page|view)"
    canon_re = re.compile(keys + r"(?:\s*[,،]\s*" + keys + r"){3,}")
    for f in grep_files:
        rel = str(f.relative_to(root))
        doc_lines = f.read_text(encoding="utf-8").splitlines()
        exempt = pattern_region(rel, doc_lines) | doc03_sec5(rel, doc_lines)
        section = ""
        for ln, line in enumerate(doc_lines, 1):
            if line.startswith("## "): section = line[3:].strip()
            if rel == "plan/WATCHDOG-LOG.md": continue
            if rel == "plan/BUILD-STATE.md" and section == "Heartbeat": continue
            if ln in exempt: continue
            if canon_re.search(line) and not allowed(rel, "canonical-sequence", line):
                fail("۸-canonical", f"{rel}:{ln} توالی کلید canonical بیرون 00/03 §5"); hits += 1
    # مانیفست JSON هم در دامنه بودجه است: عدد سقف بایتی در JSON بازچاپ README §۷ است
    json_files = sorted(plan.rglob("*.json")) if plan.exists() else []
    for jf in json_files:
        rel_j = str(jf.relative_to(root))
        for ln, line in enumerate(jf.read_text(encoding="utf-8").splitlines(), 1):
            if re.search(r'"[^"]*(?:budget|_cap_|^cap_|_max_|^max_|_limit_|^limit_|max_served)[^"]*"\s*:\s*[0-9]', line):
                fail("۸-بازنده", f"{rel_j}:{ln} «budget-json» (عدد سقف در JSON بیرون README §۷)"); hits += 1
    info("۸-بازنده", f"{fa_num(len(loser_literals)+3)} الگوی لفظی/regex + {fa_num(len(SEMANTIC8))} الگوی معنایی قطعی "
         f"+ بودجه/per_page/limit/نرخ/عرض بصری/capability روی {fa_num(len(grep_files))} سند و "
         f"{fa_num(len(json_files))} فایل JSON "
         f"({fa_num(len(files))} سند پلن + {fa_num(len(exec_reports))} گزارش اجرای فاز ۰)؛ برخورد نامجاز: {fa_num(hits)}؛ "
         f"allowlist موردی: {fa_num(len(ALLOW8))} مدخل فایل+الگو+هش خط کامل+دلیل")

    # ===== گزارش =====
    print("# خروجی plan-consistency (00/06 §7 — JS-P0-T73)\n")
    now = datetime.datetime.now(datetime.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")
    try:
        head = subprocess.run(["git", "-C", str(root), "rev-parse", "HEAD"],
                              capture_output=True, text=True, timeout=10).stdout.strip() or "نامشخص"
        dirty = subprocess.run(["git", "-C", str(root), "status", "--porcelain"],
                               capture_output=True, text=True, timeout=10).stdout.strip()
        tree = f"{head} ({'dirty: درخت کاری تغییر کامیت‌نشده دارد' if dirty else 'clean'})"
    except Exception:
        tree = "نامشخص (git در دسترس نیست)"
    # هش محتوای درخت بررسی‌شده: بازتولیدپذیر از خود فایل‌ها، نه از HEAD.
    # دامنه هش (اصلاح دور ۵، ممیزی معمار/PM) = فایل‌های grep مقابله ۸ +
    # JSONهای پلن + خود این اسکریپت + فایل‌های ابزار که نتیجه CI را تعیین
    # می‌کنند (workflow و اسکریپت‌های بسته‌ساز/مشتق/پوشش و .distignore و
    # تست‌ها و اصل‌های assets-src و lockfileها و کانفیگ ابزار) تا شاهد
    # بسته‌سازی و CI هم به هش گره بخورد. خروجی تولیدی و زیرپوشه‌های
    # ممیزی/اصلاح فاز ۰ بیرون‌اند تا نوشتن خروجی هش را عوض نکند؛
    # گزارش‌های ممیزی/اصلاح فاز ۱ و ۲ داخل دامنه grep و هش‌اند. لاگ ضربان
    # (WATCHDOG-LOG و بخش Heartbeat در BUILD-STATE) بیرون هش است: هر
    # ۱۰ دقیقه عوض می‌شود و حکم حاکم نیست؛ بخش وضعیت BUILD-STATE داخل
    # هش می‌ماند. grep مقابله ۸ روی هر دو فایل سر جایش است.
    tooling = []
    for pat in (".github/workflows/*.yml", "scripts/*.mjs",
                "tests/**/*.py", "tests/**/*.mjs", "tests/**/*.php",
                "assets-src/**/*"):
        tooling += [q for q in root.glob(pat) if q.is_file()
                    and "__pycache__" not in q.parts]
    for rel_t in ("wp-content/themes/jaamstore/.distignore", "package.json",
                  "package-lock.json", "composer.json", "composer.lock",
                  "phpunit.xml.dist", "playwright.config.mjs",
                  "vitest.config.mjs", ".npmrc", ".gitignore"):
        if (root / rel_t).is_file(): tooling.append(root / rel_t)
    digest = hashlib.sha256()
    hashed = sorted((set(grep_files) | set(json_files) | set(tooling))
                    - {root / "plan/WATCHDOG-LOG.md"},
                    key=lambda q: str(q.relative_to(root)))
    for q in hashed:
        digest.update(str(q.relative_to(root)).encode("utf-8")); digest.update(b"\0")
        data = q.read_bytes()
        if q == root / "plan/BUILD-STATE.md":
            data = data.split("## Heartbeat".encode("utf-8"))[0]
        digest.update(data); digest.update(b"\0")
    digest.update(b"plan/phase0-execution/plan-consistency.py\0")
    digest.update(Path(__file__).read_bytes()); digest.update(b"\0")
    print(f"تاریخ اجرا (UTC): {now}؛ هش محتوای درخت بررسی‌شده (sha256 مسیر نسبی و بایت "
          f"{fa_num(len(hashed) + 1)} فایل دامنه grep و JSON پلن و ابزار "
          f"(workflow و اسکریپت‌ها و .distignore و تست‌ها و assets-src و lockfileها) "
          f"و خود اسکریپت؛ خروجی تولیدی و زیرپوشه‌های ممیزی/اصلاح فاز ۰ و لاگ ضربان "
          f"(WATCHDOG-LOG و بخش Heartbeat در BUILD-STATE) بیرون‌اند): "
          f"`{digest.hexdigest()}`؛ هش HEAD گیت فقط برای ارجاع: `{tree}`\n")
    print(f"دامنه: {fa_num(len(files))} سند پلن برای پارس تسک و {fa_num(len(grep_files))} سند برای grep مقابله ۸ "
          f"(اسناد پلن شامل گزارش‌های ممیزی/اصلاح فاز ۱ و ۲ + گزارش‌های سطح بالای اجرای فاز ۰؛ به‌جز `reviews/` و زیرپوشه‌های ممیزی/اصلاح فاز ۰ و خروجی تولیدی)؛ "
          f"{fa_num(len(tasks))} تسک پارس شد.\n")
    print("## یافته‌ها (شواهد)\n")
    for c, m in INFO: print(f"- **{c}**: {m}")
    print("\n## هشدارها (ناموجود/ناقص، نه پاس)\n")
    for c, m in WARN: print(f"- **{c}**: {m}")
    print("\n## شکست‌ها\n")
    if FAIL:
        for c, m in FAIL: print(f"- **{c}**: {m}")
    else:
        print("- هیچ‌کدام. همه مقابله‌های پیاده‌شده سبزند.")
    print(f"\n**حکم: {'قرمز' if FAIL else 'سبز'}** ({fa_num(len(FAIL))} شکست، {fa_num(len(WARN))} هشدار)")
    return 1 if FAIL else 0

if __name__ == "__main__":
    sys.exit(main())
