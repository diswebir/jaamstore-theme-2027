#!/usr/bin/env python3
"""Phase 3 live probe (in-repo replacement for the lost /tmp script).

Run ONLY by the serial integrator on the test WordPress, under the
/tmp/jaam-live-owner marker protocol with a DB backup taken first and
restored after (see plan/phase3-execution/live-probe-2026-12-18.md).
Builder E did not run this against live WP.

Env:
  JAAM_LIVE_BASE          e.g. http://127.0.0.1:8080 (required)
  JAAM_LIVE_USER/PASS     admin credentials (required for authed checks)
  JAAM_LIVE_SELLER_USER/PASS  seller-role credentials (optional)
  JAAM_LIVE_INQUIRY_ID    inquiry-price product id with stored price
  JAAM_LIVE_NORMAL_ID     normal purchasable product id
  JAAM_LIVE_WP_CLI        wp-cli binary + JAAM_LIVE_WP_PATH for
                          schema/table/backfill checks (optional)

Default mode is read-only. --mutate additionally runs cart/checkout/
409/batch and the hook-matrix mutations on a throwaway product it
creates and deletes itself. Every check prints PASS/FAIL/SKIP with a
reason; exit code is non-zero iff any FAIL. SKIP is not evidence.

Fix round 2 (builder E) scenarios — audit-round-2 qa/wp-woo/merchant/
seo remaining live evidence. Run explicitly:
  --scenario NAME (repeatable) | --all-scenarios
  --list / --list-json prints the registry without touching WP.
Mutating scenarios need --mutate; destructive ones (theme switch,
table drop, migration fault, uninstall callback, 752 seed) also need
--destructive AND env JAAM_LIVE_ALLOW_DESTRUCTIVE=1 AND wp-cli env,
on top of the integrator DB-backup/marker protocol. Every scenario
asserts numbers (counts/status/prices) and restores what it changed
in a finally block; SKIP always carries the exact limitation.
Extra env: JAAM_LIVE_FIXTURE (products.json path; default repo
fixture), JAAM_LIVE_THEME (default jaamstore),
JAAM_LIVE_DEGRADE_THEME (default twentytwentyfive),
JAAM_LIVE_MULTISITE_BASE/USER/PASS/INQUIRY_ID (separate throwaway
multisite install; without it the multisite scenario is an explicit
SKIP, never a fake pass).

Schema-version note: get_option returns the STRING '4' from the DB;
the 2026-12-18 probe compared it to int 4 and false-failed. This
script normalizes with str(...).strip() before comparing.
"""
import argparse
import base64
import json
import os
import re
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.parse
import urllib.request
from http.cookiejar import CookieJar

RESULTS = []


def record(name, ok, detail=""):
    status = "SKIP" if ok is None else ("PASS" if ok else "FAIL")
    RESULTS.append((name, status, detail))
    print(f"[{status}] {name}" + (f" — {detail}" if detail else ""))


class Client:
    def __init__(self, base):
        self.base = base.rstrip("/")
        self.jar = CookieJar()
        self.opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar))
        self.nonce = None

    def request(self, method, path, data=None, headers=None, form=False):
        url = path if path.startswith("http") else self.base + path
        body = None
        hdrs = dict(headers or {})
        if data is not None:
            if form:
                body = urllib.parse.urlencode(data).encode()
                hdrs.setdefault("Content-Type",
                                "application/x-www-form-urlencoded")
            else:
                body = json.dumps(data).encode()
                hdrs.setdefault("Content-Type", "application/json")
        if self.nonce:
            hdrs.setdefault("X-WP-Nonce", self.nonce)
        req = urllib.request.Request(url, data=body, headers=hdrs,
                                     method=method)
        try:
            with self.opener.open(req, timeout=30) as resp:
                raw = resp.read().decode("utf-8", "replace")
                return resp.status, dict(resp.headers), raw
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), e.read().decode("utf-8", "replace")

    def request_noredirect(self, method, path):
        """One hop only: return (status, headers, raw) un-followed."""
        class NoRedirect(urllib.request.HTTPRedirectHandler):
            def redirect_request(self, *a, **k):
                return None
        opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(self.jar), NoRedirect)
        url = path if path.startswith("http") else self.base + path
        req = urllib.request.Request(url, method=method)
        try:
            with opener.open(req, timeout=30) as resp:
                return resp.status, dict(resp.headers), \
                    resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, dict(e.headers), \
                e.read().decode("utf-8", "replace")

    def post_form_pairs(self, path, pairs):
        """POST urlencoded form with repeated keys (post[]=...)."""
        body = urllib.parse.urlencode(pairs).encode()
        req = urllib.request.Request(
            self.base + path, data=body, method="POST",
            headers={"Content-Type":
                     "application/x-www-form-urlencoded"})
        try:
            with self.opener.open(req, timeout=60) as resp:
                return resp.status, resp.read().decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            return e.code, e.read().decode("utf-8", "replace")

    def json(self, method, path, data=None, headers=None):
        status, hdrs, raw = self.request(method, path, data, headers)
        try:
            return status, hdrs, json.loads(raw)
        except json.JSONDecodeError:
            return status, hdrs, raw

    def login(self, user, password):
        self.request("GET", "/wp-login.php")
        status, _, _ = self.request(
            "POST", "/wp-login.php",
            {"log": user, "pwd": password, "wp-submit": "Log In",
             "redirect_to": "/wp-admin/", "testcookie": "1"}, form=True)
        # REST nonce via core admin-ajax rest-nonce (wpApiSettings
        # is not enqueued on every admin screen).
        _, _, raw = self.request(
            "GET", "/wp-admin/admin-ajax.php?action=rest-nonce")
        raw = raw.strip()
        self.nonce = raw if re.fullmatch(r"[a-f0-9]{10}", raw) else None
        return status in (200, 302) and self.nonce is not None


def price_leaks(node, path="$"):
    """Yield paths of price-ish keys carrying a non-null value."""
    if isinstance(node, dict):
        for k, v in node.items():
            if (re.search(r"price|amount|total", k, re.I)
                    and not isinstance(v, (dict, list))
                    and v not in (None, "", 0, "0", False)):
                yield f"{path}.{k}={v!r}"
            yield from price_leaks(v, f"{path}.{k}")
    elif isinstance(node, list):
        for i, v in enumerate(node):
            yield from price_leaks(v, f"{path}[{i}]")


def wp_eval(code):
    cli = os.environ.get("JAAM_LIVE_WP_CLI")
    path = os.environ.get("JAAM_LIVE_WP_PATH")
    if not cli or not path:
        return None
    out = subprocess.run([cli, f"--path={path}", "eval", code],
                         capture_output=True, text=True, timeout=60)
    return out.stdout.strip() if out.returncode == 0 else None


def wp_configured():
    return bool(os.environ.get("JAAM_LIVE_WP_CLI")
                and os.environ.get("JAAM_LIVE_WP_PATH"))


def wp_cli(args, timeout=120):
    """Run wp-cli; return (returncode, stdout, stderr)."""
    cli = os.environ.get("JAAM_LIVE_WP_CLI", "")
    path = os.environ.get("JAAM_LIVE_WP_PATH", "")
    out = subprocess.run([cli, f"--path={path}"] + args,
                         capture_output=True, text=True, timeout=timeout)
    return out.returncode, out.stdout.strip(), out.stderr.strip()


def wp_eval_json(code, timeout=180):
    """wp eval-file a PHP snippet that echoes one JSON object.

    Returns parsed dict, or {'_error': ...} with rc/stderr tail so a
    scenario FAIL shows the real PHP error instead of a bare None.
    """
    if not wp_configured():
        return {"_error": "JAAM_LIVE_WP_CLI/PATH not set"}
    fd, fname = tempfile.mkstemp(suffix=".php", prefix="jaam-probe-")
    try:
        with os.fdopen(fd, "w") as fh:
            fh.write("<?php\n" + code + "\n")
        rc, out, err = wp_cli(["eval-file", fname], timeout=timeout)
    finally:
        os.unlink(fname)
    if rc != 0:
        return {"_error": f"rc={rc} stderr={err[-1500:]} out={out[-400:]}"}
    for line in reversed(out.splitlines()):
        line = line.strip()
        if line.startswith("{"):
            try:
                return json.loads(line)
            except json.JSONDecodeError:
                pass
    return {"_error": f"no JSON in wp output: {out[-300:]!r}"}


# Shared PHP helpers embedded in scenario snippets. Counts are the
# numeric assertions' source of truth (published vs index rows).
PHP_HELPERS = r"""
function jaam_probe_counts() {
    global $wpdb; $p = $wpdb->prefix;
    $one = static function ($sql) use ($wpdb) {
        $v = $wpdb->get_var($sql);
        return null === $v ? -1 : (int) $v;
    };
    return [
        'published' => $one("SELECT COUNT(*) FROM {$p}posts"
            . " WHERE post_type='product' AND post_status='publish'"),
        'index_rows' => $one("SELECT COUNT(*) FROM {$p}jaam_catalog_index"),
        'token_rows' => $one("SELECT COUNT(*) FROM {$p}jaam_catalog_tokens"),
        'facet_rows' => $one("SELECT COUNT(*) FROM {$p}jaam_catalog_facets"),
        'gen_sum' => $one("SELECT COALESCE(SUM(generation),0)"
            . " FROM {$p}jaam_cache_generations"),
        'schema' => (string) get_option('jaam_schema_version', ''),
    ];
}
function jaam_probe_state() {
    $s = get_option('jaam_catalog_backfill_state', []);
    return is_array($s) ? $s : [];
}
function jaam_probe_state_fresh() {
    // Direct row read: get_option() is stale in this process
    // when the Action Scheduler runner (another process) is the
    // one advancing/completing chunks (no persistent object
    // cache to invalidate across processes).
    global $wpdb;
    $raw = $wpdb->get_var($wpdb->prepare(
        "SELECT option_value FROM {$wpdb->options}"
        . " WHERE BINARY option_name = %s",
        'jaam_catalog_backfill_state'));
    $s = null === $raw ? [] : @unserialize($raw,
        ['allowed_classes' => false]);
    return is_array($s) ? $s : [];
}
function jaam_probe_drain($max = 30) {
    // Run pending singles + backfill chunks synchronously through
    // the real registered hooks (same callbacks Action Scheduler
    // would fire), until finished or the deadline. Attempt-count
    // caps are wrong here: while the AS runner holds the chunk
    // lock (~seconds per 100-product chunk) every synchronous
    // attempt returns 'locked' instantly, so 30 attempts burn in
    // under one chunk and the drain falsely reports incomplete
    // (fix-round-3 flake: revive drain stuck at done=200/760).
    // Poll progress instead; $max is kept for call-site compat
    // and now bounds only consecutive no-progress waits.
    $ran = 0;
    $deadline = time() + 240;
    $lastDone = -1;
    $stalled = 0;
    while (time() < $deadline) {
        do_action('jaam_catalog_index_single');
        $s = jaam_probe_state_fresh();
        if (!empty($s['finished'])) { break; }
        do_action('jaam_catalog_backfill');
        $ran++;
        $s = jaam_probe_state_fresh();
        if (!empty($s['finished'])) { break; }
        $done = (int) ($s['done'] ?? 0);
        if ($done === $lastDone) {
            if (++$stalled > max(60, $max * 4)) { break; }
            usleep(250000);
        } else {
            $stalled = 0;
            $lastDone = $done;
        }
    }
    do_action('jaam_catalog_index_single');
    return $ran;
}
function jaam_probe_out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
}
"""


def counts():
    return wp_eval_json(PHP_HELPERS + "jaam_probe_out(jaam_probe_counts());")


def drain(max_chunks=30):
    return wp_eval_json(
        PHP_HELPERS
        + f"$ran = jaam_probe_drain({int(max_chunks)});"
        + "jaam_probe_out(['chunks' => $ran,"
        + " 'state' => jaam_probe_state(),"
        + " 'counts' => jaam_probe_counts()]);",
        timeout=300)


def run_oracle_checks(anon, inquiry_id, normal_id, stored):
    """Fix round 3 (security T1): guest Store price oracle.

    With the pre-query exclusion, an inquiry product must be
    ABSENT from every price-filtered/sorted/on-sale list at
    every probe value (below/on/above stored price and a full
    31-step binary search), while present unfiltered and a
    normal priced product stays present under the same params.
    """
    if not stored or not str(stored).strip().isdigit():
        record("store price oracle (guest)", None,
               "stored price unreadable (wp-cli env?)")
        return
    price = int(str(stored).strip())
    iid, nid = str(inquiry_id), str(normal_id or "")

    def ids(path):
        s, _, b = anon.json("GET", path)
        got = [str(p.get("id")) for p in b] if isinstance(b, list) else []
        return s, got

    s, got = ids(f"/wp-json/wc/store/v1/products?include={iid}")
    baseline = s == 200 and iid in got
    probes = []
    for x in (max(1, price - 1), price, price + 1):
        _, got = ids("/wp-json/wc/store/v1/products"
                     f"?include={iid}&min_price={x}")
        probes.append(iid in got)
        _, got = ids("/wp-json/wc/store/v1/products"
                     f"?include={iid}&max_price={x}")
        probes.append(iid in got)
    # Binary search on min_price: presence would recover the
    # exact stored price in ~31 requests; must never appear.
    lo, hi, seen = 0, 2 ** 31, 0
    for _ in range(31):
        mid = (lo + hi) // 2
        _, got = ids("/wp-json/wc/store/v1/products"
                     f"?include={iid}&min_price={max(1, mid)}")
        if iid in got:
            seen += 1
            lo = mid + 1
        else:
            hi = mid
    normal_ok = True
    if nid:
        _, got = ids("/wp-json/wc/store/v1/products"
                     f"?include={nid}&min_price=1&orderby=price")
        normal_ok = nid in got
    record("store price oracle min/max+binary (guest)",
           baseline and not any(probes) and seen == 0 and normal_ok,
           f"baseline_present={baseline} probe_present={probes} "
           f"binary_seen={seen}/31 normal_present={normal_ok}")
    both = f"{iid},{nid}" if nid else iid
    _, got = ids("/wp-json/wc/store/v1/products"
                 f"?include={both}&orderby=price&order=asc")
    record("store price oracle orderby=price (guest)",
           iid not in got and (not nid or nid in got),
           f"ids={got}")
    _, got_t = ids("/wp-json/wc/store/v1/products"
                   f"?include={iid}&on_sale=true")
    _, got_f = ids("/wp-json/wc/store/v1/products"
                   f"?include={iid}&on_sale=false")
    record("store price oracle on_sale (guest)",
           iid not in got_t and iid not in got_f,
           f"on_sale_true={got_t} on_sale_false={got_f}")

    # Fix round 4 (U1): HEAD falls back to the GET handler in
    # WP; Woo still counts with the price filter and sets
    # X-WP-Total. Header must read 0 at/below/above the stored
    # price and across a 31-step binary search; normal product
    # and unfiltered baseline stay counted.
    def head_total(path):
        s, hdrs, _ = anon.request("HEAD", path)
        total = hdrs.get("X-WP-Total", hdrs.get("x-wp-total"))
        return s, total

    s, base_total = head_total(
        f"/wp-json/wc/store/v1/products?include={iid}")
    head_probes = []
    for x in (max(1, price - 1), price, price + 1):
        for param in ("min_price", "max_price"):
            _, total = head_total(
                "/wp-json/wc/store/v1/products"
                f"?include={iid}&{param}={x}")
            head_probes.append(total)
    lo, hi, head_seen = 0, 2 ** 31, 0
    for _ in range(31):
        mid = (lo + hi) // 2
        _, total = head_total(
            "/wp-json/wc/store/v1/products"
            f"?include={iid}&min_price={max(1, mid)}")
        if total not in (None, "0"):
            head_seen += 1
            lo = mid + 1
        else:
            hi = mid
    normal_head = None
    if nid:
        _, normal_head = head_total(
            "/wp-json/wc/store/v1/products"
            f"?include={nid}&min_price=1")
    record("store price oracle HEAD X-WP-Total (guest)",
           s == 200 and base_total == "1"
           and all(t == "0" for t in head_probes)
           and head_seen == 0
           and (not nid or normal_head not in (None, "0")),
           f"baseline_total={base_total} probe_totals={head_probes} "
           f"binary_seen={head_seen}/31 normal_total={normal_head}")

    # Fix round 4 (U2): classic archive oracle. Woo reads
    # $_GET min/max_price + orderby=price* on the main query;
    # the inquiry product must be absent from the HTML loop
    # (post-{id} loop class) at every probe value and under
    # price ordering, present unfiltered; normal stays present
    # under the same params.
    def in_loop(path, pid):
        s, _, raw = anon.request("GET", path)
        return s, bool(re.search(rf"\bpost-{pid}\b", raw))

    _, _, single = anon.json(
        "GET", f"/wp-json/wc/store/v1/products/{iid}")
    title = single.get("name", "") if isinstance(single, dict) else ""
    if not title:
        record("classic archive price oracle (guest)", None,
               "inquiry title unreadable via Store API single")
        return
    q = urllib.parse.quote(title)
    s, arch_base = in_loop(f"/shop/?s={q}", iid)
    arch_probes = []
    for x in (max(1, price - 1), price, price + 1):
        for param in ("min_price", "max_price"):
            _, present = in_loop(
                f"/shop/?s={q}&{param}={x}", iid)
            arch_probes.append(present)
    lo, hi, arch_seen = 0, 2 ** 31, 0
    for _ in range(31):
        mid = (lo + hi) // 2
        _, present = in_loop(
            f"/shop/?s={q}&min_price={max(1, mid)}", iid)
        if present:
            arch_seen += 1
            lo = mid + 1
        else:
            hi = mid
    normal_arch = True
    if nid:
        _, _, nsingle = anon.json(
            "GET", f"/wp-json/wc/store/v1/products/{nid}")
        ntitle = nsingle.get("name", "") \
            if isinstance(nsingle, dict) else ""
        if ntitle:
            _, normal_arch = in_loop(
                "/shop/?s=" + urllib.parse.quote(ntitle)
                + "&min_price=1", nid)
    record("classic archive price oracle min/max+binary (guest)",
           s == 200 and arch_base and not any(arch_probes)
           and arch_seen == 0 and normal_arch,
           f"baseline_present={arch_base} "
           f"probe_present={arch_probes} "
           f"binary_seen={arch_seen}/31 normal_present={normal_arch}")
    order_results = {}
    for ordering in ("price", "price-desc"):
        _, present = in_loop(f"/shop/?orderby={ordering}", iid)
        order_results[ordering] = present
    normal_order = True
    if nid:
        _, normal_order = in_loop("/shop/?orderby=price-desc", nid)
    record("classic archive price oracle orderby=price (guest)",
           not any(order_results.values()) and normal_order,
           f"inquiry_present={order_results} "
           f"normal_present={normal_order}")

    # Fix round 5 (V1): classic HTML + JSON-LD must not print
    # the stored inquiry price in any digit shape (raw,
    # grouped Latin/Persian, Persian digits); the inquiry
    # label shows instead and a normal product keeps its
    # price. Shop loop and single product both grepped.
    def price_variants(value):
        grouped = f"{value:,}"
        fa = str.maketrans("0123456789", "۰۱۲۳۴۵۶۷۸۹")
        return {str(value), grouped, grouped.replace(",", " "),
                grouped.replace(",", "٬"),
                str(value).translate(fa),
                grouped.translate(fa).replace(",", "٬")}

    variants = price_variants(price)
    s_shop, _, shop_html = anon.request(
        "GET", f"/shop/?s={q}")
    permalink = single.get("permalink", "") \
        if isinstance(single, dict) else ""
    s_single, _, single_html = (0, {}, "")
    if permalink:
        s_single, _, single_html = anon.request(
            "GET", permalink)
    shop_hits = [v for v in variants if v in shop_html]
    single_hits = [v for v in variants if v in single_html]
    ld_blocks = re.findall(
        r'<script type="application/ld\+json">(.*?)</script>',
        single_html, re.S)
    ld_hits = [v for v in variants
               if any(v in block for block in ld_blocks)]
    record("classic HTML+JSON-LD inquiry price grep (guest)",
           s_shop == 200 and s_single == 200
           and not shop_hits and not single_hits
           and not ld_hits
           and "قیمت استعلامی" in shop_html
           and "قیمت استعلامی" in single_html,
           f"shop_hits={shop_hits} single_hits={single_hits} "
           f"jsonld_blocks={len(ld_blocks)} "
           f"jsonld_hits={ld_hits}")
    if nid:
        nstored = wp_eval(
            f"echo get_post_meta({int(nid)},"
            " '_regular_price', true);")
        nsingle = locals().get("nsingle")
        npermalink = nsingle.get("permalink", "") \
            if isinstance(nsingle, dict) else ""
        normal_html_ok = None
        if nstored and str(nstored).strip().isdigit() \
                and npermalink:
            _, _, nhtml = anon.request("GET", npermalink)
            normal_html_ok = any(
                v in nhtml for v in
                price_variants(int(str(nstored).strip())))
        record("classic HTML normal price present (guest)",
               normal_html_ok,
               f"normal_price_in_single={normal_html_ok}")


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--mutate", action="store_true",
                    help="also run cart/checkout/409/batch/hook mutations")
    ap.add_argument("--list", action="store_true",
                    help="list check groups + scenarios and exit")
    ap.add_argument("--list-json", action="store_true",
                    help="list scenarios as JSON and exit")
    ap.add_argument("--scenario", action="append", default=[],
                    metavar="NAME", help="run one fix-round-2 scenario")
    ap.add_argument("--all-scenarios", action="store_true",
                    help="run every scenario in registry order")
    ap.add_argument("--destructive", action="store_true",
                    help="allow destructive scenarios (also needs "
                         "JAAM_LIVE_ALLOW_DESTRUCTIVE=1 + wp-cli)")
    args = ap.parse_args()
    groups = ["home+schema+tables+backfill", "search probes x6",
              "catalog REST + headers", "rate-limit fail-closed (manual)",
              "Store API single/list inquiry leak", "wc/v3 admin leak",
              "wc/v3 seller leak", "oEmbed leak", "RSS leak",
              "collection-data price_range", "batch leak",
              "cart GET totals leak", "checkout POST + 409 + retry",
              "hook matrix T10-T13 (mutate)", "cache generations bump"]
    if args.list_json:
        print(json.dumps(
            [{"name": n, "mutate": m, "destructive": d}
             for n, m, d in SCENARIO_META], ensure_ascii=False))
        return 0
    if args.list:
        print("\n".join(groups))
        print("-- scenarios (fix round 2) --")
        for name, mutate, destructive in SCENARIO_META:
            flags = ("mutate" if mutate else "read-only") + \
                ("+destructive" if destructive else "")
            print(f"scenario:{name} [{flags}]")
        return 0

    base = os.environ.get("JAAM_LIVE_BASE", "")
    if not base:
        print("JAAM_LIVE_BASE not set; nothing run (not evidence).")
        return 2
    inquiry_id = os.environ.get("JAAM_LIVE_INQUIRY_ID", "")
    normal_id = os.environ.get("JAAM_LIVE_NORMAL_ID", "")
    anon = Client(base)

    status, _, _ = anon.request("GET", "/")
    record("home 200", status == 200, f"status={status}")

    # Schema/tables/backfill via wp-cli when available. Type fix:
    # option values come back as strings; compare normalized strings.
    schema = wp_eval("echo get_option('jaam_schema_version');")
    if schema is None:
        record("schema version", None, "JAAM_LIVE_WP_CLI/PATH not set")
    else:
        record("schema version == '4'", str(schema).strip() == "4",
               f"got {schema!r}")
    tables = wp_eval(
        "global $wpdb; echo implode(',', $wpdb->get_col("
        "\"SHOW TABLES LIKE '{$wpdb->prefix}jaam_%'\"));")
    if tables is None:
        record("jaam tables exist", None, "wp-cli not configured")
    else:
        record("jaam tables exist", "jaam_catalog_index" in tables, tables)

    # Route readiness: after the integrator swaps the theme
    # symlink, long-lived PHP workers keep the OLD theme
    # realpath cached (realpath_cache_ttl=120s), read the old
    # style.css version (0.1.0), and core's theme guard
    # degrades that worker — catalog route answers
    # rest_no_route 404 intermittently (گلکسی probe) until the
    # cache expires. One 200 proves nothing, and neither does
    # a fast streak: stale workers busy with AS/cron requests
    # can miss the streak entirely and serve the next probe
    # (seen live: streak=40 PASS, then پوکو/مک بوک/catalog
    # 404). The only guarantee is time: a realpath entry
    # cached before the swap expires <=120s later, and this
    # readiness phase starts after the swap, so poll until
    # >=125s elapsed AND 40 consecutive namespace 200s (no
    # rate-limit cost), up to 300s. Probes below still assert
    # honestly if it never stabilises.
    ready = 0
    streak = 0
    start = time.time()
    deadline = start + 300
    while time.time() < deadline and not (
            streak >= 40 and time.time() - start >= 125):
        ready, _, _ = anon.request("GET", "/wp-json/jaamstore/v1")
        streak = streak + 1 if ready == 200 else 0
        time.sleep(0.5 if ready != 200 else 1.0)
    record("catalog route ready",
           streak >= 40 and time.time() - start >= 125,
           f"status={ready} streak={streak} "
           f"waited={int(time.time() - start)}s")

    # Six locked search probes (each exactly 1 on the 6-product seed;
    # on a larger catalog assert >=1 and first-hit sanity instead).
    for q in ["iphone17", "ایفون ۱۷", "گلکسی", "samsung", "پوکو", "مک بوک"]:
        path = "/wp-json/jaamstore/v1/catalog?" + urllib.parse.urlencode(
            {"context": "search", "q": q})
        status, hdrs, body = anon.json("GET", path)
        total = (((body or {}).get("data") or {}).get("meta") or {}
                 ).get("total") if isinstance(body, dict) else None
        record(f"search probe {q}", status == 200 and (total or 0) >= 1,
               f"status={status} total={total}")

    status, hdrs, body = anon.json(
        "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
    cc = hdrs.get("Cache-Control", "")
    record("catalog REST + no-store",
           status == 200 and "no-store" in cc,
           f"status={status} cache-control={cc!r}")

    # Inquiry price leak surfaces (need a seeded inquiry product).
    if not inquiry_id:
        for name in ["Store API single", "Store API list", "wc/v3 admin",
                     "oEmbed", "RSS", "collection-data"]:
            record(f"inquiry leak: {name}", None,
                   "JAAM_LIVE_INQUIRY_ID not set")
    else:
        s, _, b = anon.json(
            "GET", f"/wp-json/wc/store/v1/products/{inquiry_id}")
        leaks = list(price_leaks(b)) if isinstance(b, (dict, list)) else []
        record("inquiry leak: Store API single",
               s == 200 and not leaks, "; ".join(leaks[:3]))
        s, _, b = anon.json("GET", "/wp-json/wc/store/v1/products?per_page=100")
        node = next((p for p in b if str(p.get("id")) == inquiry_id), None) \
            if isinstance(b, list) else None
        leaks = list(price_leaks(node)) if node else ["product absent"]
        record("inquiry leak: Store API list", not leaks,
               "; ".join(leaks[:3]))
        # Fix round 3 (qa): semantic asserts, not status-only.
        # Inquiry-only collection: every price-range key null.
        s, _, b = anon.json(
            "GET", "/wp-json/wc/store/v1/products/collection-data"
                   f"?calculate_price_range=true&include={inquiry_id}")
        b = b if isinstance(b, dict) else {}
        range_keys = [k for k in ("price_range", "min_price",
                                  "max_price") if k in b]
        record("collection-data price_range null (inquiry-only)",
               s == 200 and bool(range_keys)
               and all(b[k] is None for k in range_keys),
               f"status={s} keys={ {k: b.get(k) for k in range_keys} }")
        # RSS: grep the stored inquiry price (raw + grouped)
        # in the feed body; SKIP only if price unreadable.
        stored = wp_eval(
            f"echo get_post_meta({int(inquiry_id)},"
            " '_regular_price', true);")
        s, _, raw = anon.request(
            "GET", "/?feed=rss2&post_type=product&posts_per_rss=100")
        if not stored or not str(stored).strip().isdigit():
            record("inquiry leak: RSS price grep", None,
                   "stored price unreadable (wp-cli env?)")
        else:
            price = int(str(stored).strip())
            variants = {str(price), f"{price:,}",
                        f"{price:,}".replace(",", " "),
                        f"{price:,}".replace(",", "٬")}
            hits = [v for v in variants if v in raw]
            record("inquiry leak: RSS price grep",
                   s == 200 and not hits,
                   f"status={s} price_hits={hits}")
        run_oracle_checks(anon, inquiry_id, normal_id, stored)
        s, _, b = anon.json(
            "GET", "/wp-json/oembed/1.0/embed?" + urllib.parse.urlencode(
                {"url": f"{base}/?post_type=product&p={inquiry_id}"}))
        leaks = list(price_leaks(b)) if isinstance(b, (dict, list)) else []
        record("inquiry leak: oEmbed", s in (200, 404) and not leaks,
               f"status={s} " + "; ".join(leaks[:3]))

    # Authenticated surfaces.
    user, password = (os.environ.get("JAAM_LIVE_USER", ""),
                      os.environ.get("JAAM_LIVE_PASS", ""))
    admin = Client(base)
    if not user or not admin.login(user, password):
        record("admin login + wc/v3", None, "JAAM_LIVE_USER/PASS missing/bad")
    elif inquiry_id:
        s, _, b = admin.json(
            "GET", f"/wp-json/wc/v3/products/{inquiry_id}")
        leaks = list(price_leaks(b)) if isinstance(b, (dict, list)) else []
        record("inquiry leak: wc/v3 admin", s == 200 and not leaks,
               f"status={s} " + "; ".join(leaks[:5]))

    seller_user = os.environ.get("JAAM_LIVE_SELLER_USER", "")
    seller = Client(base)
    if not seller_user or not seller.login(
            seller_user, os.environ.get("JAAM_LIVE_SELLER_PASS", "")):
        record("inquiry leak: wc/v3 seller", None,
               "JAAM_LIVE_SELLER_USER/PASS not set")
    elif inquiry_id:
        s, _, b = seller.json(
            "GET", f"/wp-json/wc/v3/products/{inquiry_id}")
        leaks = list(price_leaks(b)) if isinstance(b, (dict, list)) else []
        record("inquiry leak: wc/v3 seller", s == 200 and not leaks,
               f"status={s} " + "; ".join(leaks[:5]))

    if not args.mutate:
        for name in ["batch leak", "cart GET totals", "checkout + 409",
                     "hook matrix T10-T13"]:
            record(name, None, "needs --mutate (integrator, serial)")
    else:
        run_mutations(base, admin, inquiry_id, normal_id)

    wanted = [n for n, _, _ in SCENARIO_META] if args.all_scenarios \
        else args.scenario
    ctx = {"base": base, "admin": admin, "anon": anon,
           "inquiry_id": inquiry_id, "normal_id": normal_id,
           "mutate": args.mutate, "destructive": args.destructive}
    for name in wanted:
        run_scenario(name, ctx)

    fails = [r for r in RESULTS if r[1] == "FAIL"]
    print(f"\n{len(RESULTS) - len(fails)}/{len(RESULTS)} not-failed "
          f"({len(fails)} FAIL, "
          f"{sum(1 for r in RESULTS if r[1] == 'SKIP')} SKIP)")
    return 1 if fails else 0


def run_mutations(base, admin, inquiry_id, normal_id):
    """Cart/checkout/409/batch + hook matrix on throwaway data."""
    shopper = Client(base)
    # Store API POSTs need the cart Nonce header (batch included).
    _, hdrs, _ = shopper.json("GET", "/wp-json/wc/store/v1/cart")
    store_nonce = hdrs.get("Nonce") or hdrs.get("nonce") or ""
    # Batch: inquiry product inside a Store API batch sub-request.
    if inquiry_id:
        s, _, b = shopper.json("POST", "/wp-json/wc/store/v1/batch", {
            "requests": [{"path": "/wc/store/v1/cart/add-item",
                          "method": "POST",
                          "body": {"id": int(inquiry_id), "quantity": 1},
                          "headers": {"Nonce": store_nonce}}]},
            headers={"Nonce": store_nonce})
        leaks = list(price_leaks(b)) if isinstance(b, (dict, list)) else []
        record("inquiry leak: batch", s in (200, 207) and not leaks,
               f"status={s} " + "; ".join(leaks[:3])
               + f" body={str(b)[:180]}")
    else:
        record("inquiry leak: batch", None, "JAAM_LIVE_INQUIRY_ID not set")

    if not normal_id:
        record("cart/checkout/409", None, "JAAM_LIVE_NORMAL_ID not set")
    else:
        # Store API cart needs a nonce header from a cart response.
        s, hdrs, _ = shopper.json("GET", "/wp-json/wc/store/v1/cart")
        nonce = hdrs.get("Nonce") or hdrs.get("nonce") or ""
        s, hdrs, b = shopper.json(
            "POST", "/wp-json/wc/store/v1/cart/add-item",
            {"id": int(normal_id), "quantity": 1},
            headers={"Nonce": nonce})
        record("cart add-item", s in (200, 201),
               f"status={s} body={str(b)[:180]}")
        s, _, b = shopper.json("GET", "/wp-json/wc/store/v1/cart")
        record("cart GET totals", s == 200 and isinstance(b, dict)
               and "totals" in b, f"status={s}")
        # Fix round 3 (qa): REAL checkout. Pick an available
        # payment method from the checkout endpoint itself,
        # place the order, retry the identical POST and prove
        # no duplicate order; then the guard's real 409 path
        # (cart item flipped to inquiry after add).
        payload = {"billing_address": {
            "first_name": "Probe", "last_name": "Probe",
            "address_1": "Probe Street 1", "city": "Isfahan",
            "state": "ESF", "postcode": "8145678901",
            "country": "IR", "email": "probe@example.test",
            "phone": "09120000000"}}
        _, _, checkout_info = shopper.json(
            "GET", "/wp-json/wc/store/v1/checkout")
        # Woo 11.3.2 draft checkout: singular payment_method
        # (session/default gateway); payment_methods is legacy.
        methods = []
        if isinstance(checkout_info, dict):
            if checkout_info.get("payment_method"):
                methods = [checkout_info["payment_method"]]
            else:
                methods = [m.get("id") for m in
                           checkout_info.get("payment_methods", [])
                           if isinstance(m, dict) and m.get("id")]
        if not methods:
            # Draft default can be empty while a gateway is
            # enabled; ask WP directly (integrator wp-cli).
            enabled = wp_eval(
                "$ids=[]; foreach (WC()->payment_gateways"
                "->payment_gateways() as $id=>$gw) {"
                " if ('yes' === $gw->enabled) { $ids[] = $id; } }"
                " echo implode(',', $ids);")
            methods = [m for m in str(enabled or "").split(",") if m]
        if not methods:
            record("checkout real order + retry no-duplicate", None,
                   "no payment method available on test store")
            record("checkout 409 inquiry-item-removed", None,
                   "no payment method available on test store")
        else:
            payload["payment_method"] = methods[0]
            payload["payment_data"] = []
            orders_before = wp_eval(
                "echo wc_orders_count('processing')"
                " + wc_orders_count('pending')"
                " + wc_orders_count('on-hold')"
                " + wc_orders_count('completed');")
            s1, _, b1 = shopper.json(
                "POST", "/wp-json/wc/store/v1/checkout", payload,
                headers={"Nonce": nonce})
            order_id = (b1 or {}).get("order_id") \
                if isinstance(b1, dict) else None
            s2, _, b2 = shopper.json(
                "POST", "/wp-json/wc/store/v1/checkout", payload,
                headers={"Nonce": nonce})
            orders_after = wp_eval(
                "echo wc_orders_count('processing')"
                " + wc_orders_count('pending')"
                " + wc_orders_count('on-hold')"
                " + wc_orders_count('completed');")
            dup_ok = (orders_before is not None
                      and orders_after is not None
                      and int(orders_after) == int(orders_before) + 1)
            record("checkout real order + retry no-duplicate",
                   s1 in (200, 201) and bool(order_id)
                   and s2 in (400, 409) and dup_ok,
                   f"method={methods[0]} first={s1} order_id={order_id} "
                   f"code1={(b1 or {}).get('code') if isinstance(b1, dict) else b1!r} "
                   f"retry={s2} orders {orders_before}->{orders_after}")
            # 409: add normal, flip to inquiry, checkout must
            # 409 with jaam_inquiry_item_removed, no order made.
            shopper2 = Client(base)
            _, hdrs, _ = shopper2.json(
                "GET", "/wp-json/wc/store/v1/cart")
            nonce2 = hdrs.get("Nonce") or hdrs.get("nonce") or ""
            shopper2.json(
                "POST", "/wp-json/wc/store/v1/cart/add-item",
                {"id": int(normal_id), "quantity": 1},
                headers={"Nonce": nonce2})
            # Second purchasable item stays, so checkout reaches
            # the guard 409 instead of woocommerce_rest_cart_empty.
            _, _, extra = admin.json("POST", "/wp-json/wc/v3/products", {
                "name": "JaamProbeCheckoutExtra", "type": "simple",
                "regular_price": "555000", "status": "publish",
                "virtual": True})
            extra_id = extra.get("id") if isinstance(extra, dict) else None
            if extra_id:
                shopper2.json(
                    "POST", "/wp-json/wc/store/v1/cart/add-item",
                    {"id": int(extra_id), "quantity": 1},
                    headers={"Nonce": nonce2})
            flipped = wp_eval(
                f"update_post_meta({int(normal_id)},"
                " '_jaam_price_mode', 'inquiry'); echo 'ok';")
            try:
                s3, _, b3 = shopper2.json(
                    "POST", "/wp-json/wc/store/v1/checkout", payload,
                    headers={"Nonce": nonce2})
                code3 = (b3 or {}).get("code") \
                    if isinstance(b3, dict) else None
                record("checkout 409 inquiry-item-removed",
                       flipped == "ok" and s3 == 409
                       and code3 == "jaam_inquiry_item_removed",
                       f"status={s3} code={code3}")
            finally:
                wp_eval(
                    f"delete_post_meta({int(normal_id)},"
                    " '_jaam_price_mode'); echo 'ok';")
                if extra_id:
                    admin.json(
                        "DELETE",
                        f"/wp-json/wc/v3/products/{extra_id}?force=true")

    # Hook matrix: create -> edit price -> draft -> publish -> trash
    # -> restore -> delete a throwaway product via wc/v3, asserting
    # catalog search visibility flips each time (T10-T13 live rows).
    marker = "JaamProbeHookMatrix"
    s, _, created = admin.json("POST", "/wp-json/wc/v3/products", {
        "name": marker, "type": "simple", "regular_price": "1000",
        "status": "publish"})
    pid = created.get("id") if isinstance(created, dict) else None
    if not pid:
        record("hook matrix create", False, f"status={s} body={created!r:.200}")
        return
    anon = Client(base)

    def searchable(expect=True):
        # Index singles are queued; poll until expectation met
        # or ~15s (negative checks must not pass on stale hits).
        for _ in range(8):
            status, hdrs, b = anon.json(
                "GET", "/wp-json/jaamstore/v1/catalog?" +
                urllib.parse.urlencode(
                    {"context": "search", "q": marker}))
            if status == 429:
                time.sleep(min(15, int(
                    hdrs.get("Retry-After") or 5)) + 1)
                continue
            total = (((b or {}).get("data") or {}).get("meta") or {}
                     ).get("total") if isinstance(b, dict) else None
            if ((total or 0) >= 1) == expect:
                return expect
            time.sleep(2)
        return not expect

    try:
        record("hook: create publish -> searchable", searchable())
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"regular_price": "2000"})
        record("hook: price edit -> still searchable", searchable())
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"status": "draft"})
        record("hook: draft -> not searchable", not searchable(False))
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"status": "publish"})
        record("hook: republish -> searchable", searchable())
    finally:
        admin.json("DELETE",
                   f"/wp-json/wc/v3/products/{pid}?force=true")
    record("hook: delete -> not searchable", not searchable(False))


# ------------------------------------------------------------------
# Fix round 2 scenarios (builder E). Registry order is execution
# order for --all-scenarios: read-only first, destructive last,
# uninstall absolutely last. (name, needs_mutate, destructive)
SCENARIO_META = [
    ("aliases-canonical", False, False),
    ("uppercase-route", False, False),
    ("wpv2-guest", False, False),
    ("bulk-edit", True, False),
    ("csv-import", True, False),
    ("backfill-752-interrupt", True, True),
    ("term-rename-500", True, True),
    ("table-self-heal", True, True),
    ("degrade-theme", True, True),
    ("mysql-rollback", True, True),
    ("multisite", False, False),
    ("uninstall-clean", True, True),
]

# Mirror of AliasRedirects::PAIRS (key, alias, canonical); the unit
# test Phase3Fix2ETest cross-locks this list against the PHP class.
ALIASES = [
    ("blog", "وبلاگ", "blog"),
    ("compare", "مقایسه", "compare"),
    ("wishlist", "لیست-علاقه-مندی", "wishlist"),
    ("faq", "سوالات-متداول", "faq"),
    ("terms", "قوانین-و-مقررات", "terms"),
    ("licenses", "مجوز-ها", "licenses"),
    ("contact", "ارتباط-با-ما", "contact"),
    ("my_account", "my-account", "my_account"),
    ("categories", "product-category", "categories"),
]

INQUIRY_PRICE = "987654321"  # distinctive; must never appear raw


def run_scenario(name, ctx):
    meta = {n: (m, d) for n, m, d in SCENARIO_META}
    if name not in meta:
        record(f"scenario:{name}", False,
               f"unknown scenario; known={sorted(meta)}")
        return
    mutate, destructive = meta[name]
    if mutate and not ctx["mutate"]:
        record(f"scenario:{name}", None, "needs --mutate (integrator)")
        return
    if destructive and not (
            ctx["destructive"]
            and os.environ.get("JAAM_LIVE_ALLOW_DESTRUCTIVE") == "1"
            and wp_configured()):
        record(f"scenario:{name}", None,
               "needs --destructive + JAAM_LIVE_ALLOW_DESTRUCTIVE=1 "
               "+ JAAM_LIVE_WP_CLI/PATH (DB backup first)")
        return
    fn = SCENARIOS[name]
    try:
        fn(ctx)
    except Exception as exc:  # scenario bug must FAIL, not crash run
        record(f"scenario:{name} exception", False, repr(exc)[:300])


def catalog_total(anon, q):
    # Retry 429 rate_limited (probe hammers one IP; the assert
    # is the total, not surviving our own rate limit).
    for attempt in range(6):
        status, hdrs, b = anon.json(
            "GET", "/wp-json/jaamstore/v1/catalog?"
            + urllib.parse.urlencode({"context": "search", "q": q}))
        if status != 429:
            break
        wait = min(15, int(hdrs.get("Retry-After") or 5))
        time.sleep(wait + 1)
    total = (((b or {}).get("data") or {}).get("meta") or {}
             ).get("total") if isinstance(b, dict) else None
    items = ((b or {}).get("data") or {}).get("items") \
        if isinstance(b, dict) else None
    return total, items or []


def ensure_inquiry(ctx):
    """(id, created) — env product or a throwaway inquiry product
    with a distinctive stored price; caller deletes if created."""
    if ctx["inquiry_id"]:
        return int(ctx["inquiry_id"]), False
    s, _, b = ctx["admin"].json("POST", "/wp-json/wc/v3/products", {
        "name": "JaamProbeInquiry", "type": "simple",
        "regular_price": INQUIRY_PRICE, "status": "publish",
        "meta_data": [{"key": "_jaam_price_mode", "value": "inquiry"}]})
    pid = b.get("id") if isinstance(b, dict) else None
    if not pid:
        raise RuntimeError(f"inquiry create failed s={s} {str(b)[:200]}")
    return int(pid), True


def delete_product(admin, pid):
    admin.json("DELETE", f"/wp-json/wc/v3/products/{pid}?force=true")


def leak_count(raw, body):
    n = len(list(price_leaks(body))) \
        if isinstance(body, (dict, list)) else 0
    return n + raw.count(INQUIRY_PRICE)


def sc_aliases_canonical(ctx):
    """All 9 aliases: live resolve() direction + one-hop 301 +
    canonical tag/robots on shop (seo T29 remaining)."""
    anon = ctx["anon"]
    resolved = {}
    if wp_configured():
        out = wp_eval_json(
            "$r = new JaamStoreCore\\Migration\\AliasRedirects();"
            "$o = [];"
            "foreach (array_keys(JaamStoreCore\\Migration\\"
            "AliasRedirects::PAIRS) as $k) { $o[$k] = $r->resolve($k); }"
            "echo json_encode($o, JSON_UNESCAPED_UNICODE) . \"\\n\";")
        if "_error" not in out:
            resolved = out
    active = 0
    for key, alias_default, canonical_default in ALIASES:
        r = resolved.get(key) or {}
        if resolved and not r.get("active"):
            record(f"alias {key}", None,
                   f"collision/inactive: {r.get('collision')}")
            continue
        alias = r.get("alias") or alias_default
        canonical = r.get("canonical") or canonical_default
        path = "/" + urllib.parse.quote(alias) + "/"
        s, hdrs, _ = anon.request_noredirect("GET", path)
        loc = hdrs.get("Location", "")
        loc_path = urllib.parse.unquote(
            urllib.parse.urlparse(loc).path).strip("/")
        ok = s == 301 and loc_path == canonical.strip("/")
        active += 1 if ok else 0
        record(f"alias {key} 301 one-hop", ok,
               f"GET {path} -> {s} Location={loc!r} "
               f"expected=/{canonical}/")
        # Canonical itself must not redirect back to the alias.
        s2, hdrs2, _ = anon.request_noredirect(
            "GET", "/" + urllib.parse.quote(canonical) + "/")
        loc2 = urllib.parse.unquote(urllib.parse.urlparse(
            hdrs2.get("Location", "")).path).strip("/")
        record(f"alias {key} canonical no-loop",
               not (s2 in (301, 302) and loc2 == alias.strip("/")),
               f"GET /{canonical}/ -> {s2} Location="
               f"{hdrs2.get('Location', '')!r} (200=page, 404=no page)")
    record("aliases active count", active >= 1,
           f"active_301={active}/9 resolved_via_wpcli={bool(resolved)}")

    # Canonical tag: exactly one, presentation params canonicalise
    # away, search state is noindex,follow.
    shop = "/shop/"
    if wp_configured():
        got = wp_eval("echo function_exists('wc_get_page_permalink')"
                      " ? wc_get_page_permalink('shop') : '';")
        if got:
            shop = urllib.parse.urlparse(got).path or shop
    for label, suffix, want_noindex in [
            ("plain", "", False),
            # Presentation state canonicalises away AND is
            # noindex,follow per CatalogCanonicalUrl::robots().
            ("presentation", "?orderby=price&per_page=60", True),
            ("search", "?s=" + urllib.parse.quote("گوشی"), True)]:
        s, _, raw = anon.request("GET", shop + suffix)
        tags = re.findall(
            r'<link[^>]+rel=["\']canonical["\'][^>]*>', raw)
        href = ""
        if tags:
            m = re.search(r'href=["\']([^"\']+)', tags[0])
            href = m.group(1) if m else ""
        robots = re.search(
            r'<meta[^>]+name=["\']robots["\'][^>]*content='
            r'["\']([^"\']+)', raw)
        robots = robots.group(1) if robots else ""
        clean = all(p not in href for p in
                    ("orderby", "per_page", "s="))
        record(f"canonical shop {label}",
               s == 200 and len(tags) == 1 and clean
               and (("noindex" in robots) == want_noindex),
               f"status={s} tags={len(tags)} href={href!r} "
               f"robots={robots!r} want_noindex={want_noindex}")


def sc_uppercase_route(ctx):
    """Uppercase REST namespace/route must not bypass the guard:
    either it 404s or it answers identically with zero leak."""
    anon = ctx["anon"]
    pid, created = ensure_inquiry(ctx)
    try:
        s0, _, b0 = anon.json(
            "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
        total0 = (((b0 or {}).get("data") or {}).get("meta") or {}
                  ).get("total") if isinstance(b0, dict) else None
        for path in ["/wp-json/JAAMSTORE/V1/CATALOG?context=catalog",
                     "/wp-json/jaamstore/v1/CATALOG?context=catalog"]:
            s, _, raw = anon.request("GET", path)
            try:
                body = json.loads(raw)
            except json.JSONDecodeError:
                body = raw
            total = (((body or {}).get("data") or {}).get("meta")
                      or {}).get("total") \
                if isinstance(body, dict) else None
            record(f"uppercase route {path.split('?')[0]}",
                   s in (200, 404) and (s == 404 or total == total0)
                   and INQUIRY_PRICE not in raw,
                   f"status={s} total={total} lowercase_total={total0} "
                   f"price_string_hits={raw.count(INQUIRY_PRICE)}")
        s, _, raw = anon.request(
            "GET", f"/wp-json/WC/STORE/V1/products/{pid}")
        try:
            body = json.loads(raw)
        except json.JSONDecodeError:
            body = raw
        record("uppercase Store API inquiry leak",
               s in (200, 404) and leak_count(raw, body) == 0,
               f"status={s} leaks={leak_count(raw, body)}")
        s, hdrs, _ = anon.request_noredirect("GET", "/FAQ/")
        record("uppercase alias slug not duplicate-200",
               s in (301, 302, 404),
               f"GET /FAQ/ -> {s} Location={hdrs.get('Location', '')!r}")
    finally:
        if created:
            delete_product(ctx["admin"], pid)


def sc_wpv2_guest(ctx):
    """Guest wp/v2 product surface: no inquiry price, no price
    meta, no guest write (guard rest_post_dispatch coverage)."""
    anon = ctx["anon"]
    pid, created = ensure_inquiry(ctx)
    try:
        for label, path in [
                ("single", f"/wp-json/wp/v2/product/{pid}"),
                ("list", "/wp-json/wp/v2/product?per_page=100")]:
            s, _, raw = anon.request("GET", path)
            try:
                body = json.loads(raw)
            except json.JSONDecodeError:
                body = raw
            node = body
            if label == "list" and isinstance(body, list):
                node = next((p for p in body
                             if str(p.get("id")) == str(pid)), None)
            leaks = leak_count(raw, node) if node is not None else 0
            meta = (node or {}).get("meta") if isinstance(node, dict) \
                else None
            price_meta = [k for k in (meta or {})
                          if k in ("_price", "_regular_price",
                                   "_sale_price")]
            record(f"wp/v2 guest {label} inquiry leak",
                   s in (200, 401, 403, 404) and leaks == 0
                   and not price_meta,
                   f"status={s} leaks={leaks} price_meta={price_meta} "
                   f"present={node is not None}")
        s, _, raw = anon.request(
            "POST", "/wp-json/wp/v2/product",
            {"title": "JaamProbeGuestWrite", "status": "publish"})
        record("wp/v2 guest write refused", s in (401, 403),
               f"status={s} body={raw[:160]!r}")
    finally:
        if created:
            delete_product(ctx["admin"], pid)


def index_prices(ids):
    """{id: price_min} from the index table via wp-cli, or None."""
    if not wp_configured() or not ids:
        return None
    id_list = ",".join(str(int(i)) for i in ids)
    out = wp_eval_json(
        "global $wpdb; $rows = $wpdb->get_results("
        "\"SELECT product_id, price_min FROM {$wpdb->prefix}"
        f"jaam_catalog_index WHERE product_id IN ({id_list})\", ARRAY_A);"
        "$o = []; foreach ((array) $rows as $r) {"
        " $o[(string) $r['product_id']] = (int) $r['price_min']; }"
        "echo json_encode($o) . \"\\n\";")
    return None if "_error" in out else out


def sc_bulk_edit(ctx):
    """Real WP-admin bulk edit (edit.php form + Woo nonce) on 3
    throwaway products: price+stock must land in Woo AND index.
    This is the merchant's daily path (T10-T13 live row)."""
    admin, anon = ctx["admin"], ctx["anon"]
    ids = []
    try:
        for i in range(3):
            s, _, b = admin.json("POST", "/wp-json/wc/v3/products", {
                "name": f"JaamProbeBulk{i}", "type": "simple",
                "regular_price": "1000", "status": "publish",
                "manage_stock": True, "stock_quantity": 1})
            pid = b.get("id") if isinstance(b, dict) else None
            if not pid:
                record("bulk-edit create", False, f"s={s} {str(b)[:160]}")
                return
            ids.append(int(pid))
        total, _ = catalog_total(anon, "JaamProbeBulk")
        record("bulk-edit pre searchable", total == 3, f"total={total}")

        s, _, raw = admin.request(
            "GET", "/wp-admin/edit.php?post_type=product")
        def input_value(html, name):
            for tag in re.findall(r"<input[^>]*>", html):
                nm = re.search(r'name="([^"]+)"', tag)
                vl = re.search(r'value="([^"]*)"', tag)
                if nm and nm.group(1) == name and vl:
                    return vl.group(1)
            return None
        woo_nonce = input_value(raw, "woocommerce_quick_edit_nonce")
        # The bulk-posts _wpnonce lives in the posts-filter form;
        # the Woo bulk-edit row (with its nonce) is an inline-edit
        # template AFTER that form, moved in by JS in a browser.
        wp_nonce = None
        start = raw.find('id="posts-filter"')
        if start >= 0:
            end = raw.find("</form>", start)
            wp_nonce = input_value(
                raw[start:end if end > 0 else len(raw)], "_wpnonce")
        if s != 200 or not wp_nonce or not woo_nonce:
            record("bulk-edit form nonces", False,
                   f"status={s} wp_nonce={bool(wp_nonce)} "
                   f"woo_nonce={bool(woo_nonce)}")
            return
        pairs = [("post_type", "product"), ("action", "edit"),
                 ("bulk_edit", "Update"),
                 ("_wpnonce", wp_nonce),
                 ("woocommerce_quick_edit_nonce", woo_nonce),
                 ("change_regular_price", "1"),
                 ("_regular_price", "777000"),
                 ("_manage_stock", "yes"), ("change_stock", "1"),
                 ("_stock", "7"), ("_stock_status", "instock"),
                 ("_visibility", "visible")]
        pairs += [("post[]", str(i)) for i in ids]
        s, raw = admin.post_form_pairs("/wp-admin/edit.php", pairs)
        record("bulk-edit POST accepted", s in (200, 302),
               f"status={s}")

        prices, stocks = [], []
        for pid in ids:
            _, _, b = admin.json("GET", f"/wp-json/wc/v3/products/{pid}")
            prices.append(str((b or {}).get("regular_price")))
            stocks.append((b or {}).get("stock_quantity"))
        record("bulk-edit woo price/stock x3",
               prices == ["777000"] * 3 and stocks == [7] * 3,
               f"prices={prices} stocks={stocks}")
        idx = index_prices(ids)
        if idx is None:
            record("bulk-edit index price_min", None,
                   "wp-cli not configured")
        else:
            record("bulk-edit index price_min x3",
                   [idx.get(str(i)) for i in ids] == [777000] * 3,
                   f"index={idx}")
        total, _ = catalog_total(anon, "JaamProbeBulk")
        record("bulk-edit post searchable", total == 3, f"total={total}")
    finally:
        for pid in ids:
            delete_product(admin, pid)
        if ids:
            total, _ = catalog_total(anon, "JaamProbeBulk")
            record("bulk-edit cleanup searchable=0", total == 0,
                   f"total={total}")


def sc_csv_import(ctx):
    """Woo CSV importer class (same code the admin importer runs):
    insert 2 by SKU, then update 1 by SKU; index must follow.
    Limitation: admin upload/mapping UI steps are not driven."""
    if not wp_configured():
        record("csv-import", None, "needs JAAM_LIVE_WP_CLI/PATH")
        return
    anon = ctx["anon"]
    header = "Type,SKU,Name,Published,Regular price,Stock,In stock?\n"
    files = []
    try:
        def write_csv(rows):
            fd, name = tempfile.mkstemp(suffix=".csv",
                                        prefix="jaam-probe-")
            with os.fdopen(fd, "w") as fh:
                fh.write(header + rows)
            files.append(name)
            return name

        def run_import(path, update_existing):
            php = (
                "$admins = get_users(['role' => 'administrator',"
                " 'number' => 1]);"
                "if ($admins) { wp_set_current_user($admins[0]->ID); }"
                "if (!class_exists('WC_Product_CSV_Importer')) {"
                " require_once WC_ABSPATH . 'includes/import/"
                "class-wc-product-csv-importer.php'; }"
                "$imp = new WC_Product_CSV_Importer("
                + json.dumps(path) + ", ["
                "'mapping' => ['Type' => 'type', 'SKU' => 'sku',"
                " 'Name' => 'name', 'Published' => 'published',"
                " 'Regular price' => 'regular_price',"
                " 'Stock' => 'stock_quantity',"
                " 'In stock?' => 'stock_status'],"
                "'update_existing' => " + ("true" if update_existing
                                            else "false")
                + ", 'parse' => true]);"
                "$r = $imp->import();"
                "$ids = [];"
                "foreach (['JAAMPROBE-CSV-1', 'JAAMPROBE-CSV-2'] as $sku) {"
                " $ids[$sku] = (int) wc_get_product_id_by_sku($sku); }"
                "echo json_encode(['imported' => count($r['imported']),"
                " 'updated' => count($r['updated']),"
                " 'failed' => count($r['failed']),"
                " 'skipped' => count($r['skipped']), 'ids' => $ids])"
                " . \"\\n\";")
            return wp_eval_json(php, timeout=300)

        first = run_import(write_csv(
            "simple,JAAMPROBE-CSV-1,JaamProbeCsvOne,1,111000,3,1\n"
            "simple,JAAMPROBE-CSV-2,JaamProbeCsvTwo,1,222000,4,1\n"),
            update_existing=False)
        record("csv-import insert x2",
               first.get("imported") == 2 and first.get("failed") == 0,
               f"result={first}")
        ids = [v for v in (first.get("ids") or {}).values() if v]
        second = run_import(write_csv(
            "simple,JAAMPROBE-CSV-1,JaamProbeCsvOne,1,333000,9,1\n"),
            update_existing=True)
        record("csv-import update-by-sku x1",
               second.get("updated") == 1 and second.get("failed") == 0,
               f"result={second}")
        idx = index_prices(ids)
        want = {}
        if first.get("ids"):
            want = {str(first["ids"]["JAAMPROBE-CSV-1"]): 333000,
                    str(first["ids"]["JAAMPROBE-CSV-2"]): 222000}
        record("csv-import index price_min",
               idx is not None and all(idx.get(k) == v
                                       for k, v in want.items()),
               f"index={idx} want={want}")
        total, _ = catalog_total(anon, "JaamProbeCsv")
        record("csv-import searchable", total == 2, f"total={total}")
    finally:
        out = wp_eval_json(
            "foreach (['JAAMPROBE-CSV-1', 'JAAMPROBE-CSV-2'] as $sku) {"
            " $id = (int) wc_get_product_id_by_sku($sku);"
            " if ($id) { wp_delete_post($id, true); } }"
            "echo json_encode(['cleaned' => true]) . \"\\n\";")
        for name in files:
            if os.path.exists(name):
                os.unlink(name)
        total, _ = catalog_total(ctx["anon"], "JaamProbeCsv")
        record("csv-import cleanup searchable=0", total == 0,
               f"total={total} cleanup={out}")


def fixture_path():
    env = os.environ.get("JAAM_LIVE_FIXTURE", "")
    if env:
        return env
    here = os.path.dirname(os.path.abspath(__file__))
    return os.path.join(here, "..", "fixtures", "reference-752",
                        "products.json")


def seed_752():
    """Insert the 752 fixture products (SKU JAAMPROBE752-{id});
    idempotent. Index hooks are detached in the seed process only,
    so the backfill — not the seed — does the indexing."""
    php = PHP_HELPERS + r"""
foreach (['save_post_product', 'woocommerce_new_product',
          'added_post_meta', 'updated_post_meta'] as $hook) {
    remove_all_actions($hook);
}
$rows = json_decode((string) file_get_contents(__FIXTURE__), true);
$created = 0; $existing = 0; $ids = [];
foreach ((array) $rows as $row) {
    $sku = 'JAAMPROBE752-' . (int) $row['id'];
    $found = (int) wc_get_product_id_by_sku($sku);
    if ($found) { $existing++; $ids[] = $found; continue; }
    $id = wp_insert_post([
        'post_type' => 'product', 'post_status' => 'publish',
        'post_title' => (string) $row['title'],
        'post_name' => 'jaamprobe752-' . (int) $row['id'],
    ], true);
    if (is_wp_error($id) || !$id) { continue; }
    $price = (string) ($row['price'] ?? '1000');
    update_post_meta($id, '_sku', $sku);
    update_post_meta($id, '_regular_price', $price);
    update_post_meta($id, '_price', $price);
    update_post_meta($id, '_stock_status', 'instock');
    update_post_meta($id, '_visibility', 'visible');
    update_post_meta($id, '_manage_stock', 'no');
    wp_set_object_terms($id, 'simple', 'product_type');
    $created++; $ids[] = (int) $id;
}
sort($ids);
jaam_probe_out(['fixture_rows' => count((array) $rows),
    'created' => $created, 'existing' => $existing,
    'seeded' => count($ids), 'first_ids' => array_slice($ids, 0, 3),
    'counts' => jaam_probe_counts()]);
""".replace("__FIXTURE__", json.dumps(fixture_path()))
    return wp_eval_json(php, timeout=600)


def cleanup_752():
    out = wp_eval_json(PHP_HELPERS + r"""
global $wpdb;
$ids = $wpdb->get_col($wpdb->prepare(
    "SELECT post_id FROM {$wpdb->postmeta}"
    . " WHERE meta_key = '_sku' AND meta_value LIKE %s",
    'JAAMPROBE752-%'));
foreach ((array) $ids as $id) { wp_delete_post((int) $id, true); }
jaam_probe_out(['deleted' => count((array) $ids)]);
""", timeout=600)
    drained = drain()
    return out, drained


def sc_backfill_752_interrupt(ctx):
    """752 backfill, killed mid chunk 2 (table lock + SIGKILL of
    the chunk process), then init-revive + drain to completion,
    then a second full pass proving dedupe (zero gen bumps)."""
    seed = seed_752()
    record("backfill752 seed", seed.get("seeded") == 752,
           f"seed={ {k: seed.get(k) for k in ('fixture_rows', 'created', 'existing', 'seeded')} }")
    if seed.get("seeded") != 752:
        cleanup_752()
        return
    try:
        reset = wp_eval_json(PHP_HELPERS + r"""
global $wpdb; $p = $wpdb->prefix;
foreach (['jaam_catalog_index', 'jaam_catalog_tokens',
          'jaam_catalog_facets'] as $t) {
    $wpdb->query("TRUNCATE TABLE {$p}{$t}");
}
delete_option('jaam_catalog_backfill_state');
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('jaam_catalog_backfill', [],
        'jaamstore-catalog');
}
$svc = JaamStoreCore\Catalog\CatalogWiring::service();
$started = $svc ? $svc->restartBackfill() : false;
jaam_probe_out(['started' => $started,
    'state' => jaam_probe_state(), 'counts' => jaam_probe_counts()]);
""")
        record("backfill752 reset+start", reset.get("started") is True
               and (reset.get("counts") or {}).get("index_rows") == 0,
               f"reset={reset}")
        chunk1 = wp_eval_json(PHP_HELPERS + r"""
// Init-revive may hold the chunk lock in this same process;
// expire it so the explicit chunk is the one that runs.
$s = get_option('jaam_catalog_backfill_state', []);
$s['lock_expires'] = time() - 1;
update_option('jaam_catalog_backfill_state', $s, false);
do_action('jaam_catalog_backfill');
jaam_probe_out(['state' => jaam_probe_state(),
    'counts' => jaam_probe_counts()]);
""", timeout=300)
        st1 = chunk1.get("state") or {}
        done1 = int(st1.get("done") or 0)
        cursor1 = int(st1.get("cursor_id") or 0)
        record("backfill752 chunk1 partial",
               25 <= done1 <= 500
               and done1 < (chunk1.get("counts") or {}).get(
                   "published", 0)
               and not st1.get("finished"),
               f"done={done1} cursor={cursor1} state={st1}")

        # Chunk1's lock token persists in state; expire it so
        # chunk2 actually attempts writes (else it no-ops on the
        # held lock and exits before the kill).
        wp_eval_json(
            "$s = get_option('jaam_catalog_backfill_state', []);"
            "$s['lock_expires'] = time() - 1;"
            "update_option('jaam_catalog_backfill_state', $s, false);"
            "echo json_encode(['expired' => true]) . \"\\n\";")
        # Kill chunk 2 mid-flight: hold a WRITE lock on wp_options
        # so the chunk blocks acquiring its state lock,
        # then SIGKILL the chunk process (real crash, not a mock).
        cli = os.environ["JAAM_LIVE_WP_CLI"]
        path = os.environ["JAAM_LIVE_WP_PATH"]
        locker_php = (
            "global $wpdb;"
            "$ok = $wpdb->query(\"LOCK TABLES \""
            " . $wpdb->prefix . \"options WRITE\");"
            "echo $ok === false ? \"LOCK-FAIL\\n\" : \"READY\\n\";"
            "fflush(STDOUT); sleep(45);"
            "$wpdb->query('UNLOCK TABLES');")
        fd, locker_file = tempfile.mkstemp(suffix=".php")
        with os.fdopen(fd, "w") as fh:
            fh.write("<?php\n" + locker_php)
        fd, chunk_file = tempfile.mkstemp(suffix=".php")
        with os.fdopen(fd, "w") as fh:
            fh.write("<?php\ndo_action('jaam_catalog_backfill');\n")
        locker = chunk = None
        killed = False
        try:
            locker = subprocess.Popen(
                [cli, f"--path={path}", "eval-file", locker_file],
                stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
                text=True)
            ready = ""
            deadline = time.time() + 30
            while time.time() < deadline:
                line = locker.stdout.readline()
                if not line:
                    break
                ready += line
                if "READY" in line or "LOCK-FAIL" in line:
                    break
            if "READY" not in ready:
                record("backfill752 chunk2 kill", None,
                       f"table lock unavailable: {ready.strip()!r}; "
                       "crash-state fallback NOT substituted")
                return
            chunk = subprocess.Popen(
                [cli, f"--path={path}", "eval-file", chunk_file],
                stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            time.sleep(5)
            if chunk.poll() is None:
                chunk.kill()
                killed = True
            chunk.wait(timeout=30)
        finally:
            for proc in (chunk, locker):
                if proc and proc.poll() is None:
                    proc.kill()
                    proc.wait(timeout=30)
            os.unlink(locker_file)
            os.unlink(chunk_file)
        record("backfill752 chunk2 killed mid-flight", killed,
               f"killed={killed} (blocked on options WRITE lock)")

        after = wp_eval_json(PHP_HELPERS + r"""
jaam_probe_out(['state' => jaam_probe_state(),
    'counts' => jaam_probe_counts()]);
""")
        st2 = after.get("state") or {}
        # Exact equality is timing-dependent: init-revive in the
        # state-read process may legitimately advance chunks once
        # the lock TTL passes. The crash invariant is monotonic
        # progress with no reset/loss.
        # total tracks the live published count (752 fixture +
        # however many seed products the run created: 760 with
        # inquiry+normal), never a hardcoded fixture sum.
        record("backfill752 crash state preserved",
               int(st2.get("done") or 0) >= done1
               and int(st2.get("cursor_id") or 0) >= cursor1
               and int(st2.get("total") or 0)
               == int((after.get("counts") or {}).get(
                   "published") or 0),
               f"done={st2.get('done')} cursor={st2.get('cursor_id')} "
               f"lock_held={bool(st2.get('lock_token'))} "
               f"done1={done1} cursor1={cursor1}")

        # Simulate lock TTL passage + lost continuation, then a
        # real HTTP hit must revive on init; drain to completion.
        wp_eval_json(PHP_HELPERS + r"""
$s = jaam_probe_state();
$s['lock_expires'] = time() - 1;
update_option('jaam_catalog_backfill_state', $s, false);
if (function_exists('as_unschedule_all_actions')) {
    as_unschedule_all_actions('jaam_catalog_backfill', [],
        'jaamstore-catalog');
}
jaam_probe_out(['expired' => true]);
""")
        s_home, _, _ = ctx["anon"].request("GET", "/")
        drained = drain(max_chunks=30)
        st3 = drained.get("state") or {}
        c3 = drained.get("counts") or {}
        record("backfill752 revive+drain complete",
               s_home == 200 and bool(st3.get("finished"))
               and c3.get("index_rows") == c3.get("published")
               and int(st3.get("done") or 0) >= 752,
               f"home={s_home} done={st3.get('done')} "
               f"index={c3.get('index_rows')} "
               f"published={c3.get('published')} "
               f"tokens={c3.get('token_rows')}")

        # Second full pass: dedupe => same rows, zero gen bumps.
        gen_before = c3.get("gen_sum")
        wp_eval_json(
            "$svc = JaamStoreCore\\Catalog\\CatalogWiring::service();"
            "$svc->restartBackfill();"
            "echo json_encode(['restarted' => true]) . \"\\n\";")
        drained2 = drain(max_chunks=30)
        c4 = drained2.get("counts") or {}
        record("backfill752 second pass dedupe",
               c4.get("index_rows") == c3.get("index_rows")
               and c4.get("gen_sum") == gen_before,
               f"index {c3.get('index_rows')}->{c4.get('index_rows')} "
               f"gen_sum {gen_before}->{c4.get('gen_sum')}")
    finally:
        out, drained = cleanup_752()
        c = drained.get("counts") or {}
        record("backfill752 cleanup",
               out.get("deleted") == 752
               and c.get("index_rows") == c.get("published"),
               f"deleted={out.get('deleted')} index="
               f"{c.get('index_rows')} published={c.get('published')}")


def sc_term_rename_500(ctx):
    """Rename a category term holding 501 products: inline cap
    exceeded => full backfill (cursor reset), facet labels follow."""
    seed = seed_752()
    if seed.get("seeded") != 752:
        record("term-rename seed", False, f"seed={seed}")
        cleanup_752()
        return
    try:
        setup = wp_eval_json(PHP_HELPERS + r"""
global $wpdb;
$old = get_term_by('slug', 'jaam-probe-cat', 'product_cat');
if ($old) { wp_delete_term($old->term_id, 'product_cat'); }
$old = get_term_by('slug', 'jaam-probe-cat-renamed', 'product_cat');
if ($old) { wp_delete_term($old->term_id, 'product_cat'); }
$term = wp_insert_term('JaamProbeCat', 'product_cat',
    ['slug' => 'jaam-probe-cat']);
$term_id = is_wp_error($term) ? 0 : (int) $term['term_id'];
$ids = $wpdb->get_col($wpdb->prepare(
    "SELECT post_id FROM {$wpdb->postmeta}"
    . " WHERE meta_key = '_sku' AND meta_value LIKE %s"
    . " ORDER BY post_id ASC LIMIT 501", 'JAAMPROBE752-%'));
foreach ((array) $ids as $id) {
    wp_set_object_terms((int) $id, [$term_id], 'product_cat', true);
}
jaam_probe_out(['term_id' => $term_id, 'assigned' => count($ids)]);
""", timeout=300)
        term_id = setup.get("term_id") or 0
        record("term-rename setup 501", setup.get("assigned") == 501
               and term_id > 0, f"setup={setup}")
        drain(max_chunks=30)
        renamed = wp_eval_json(PHP_HELPERS + r"""
$term_id = __TERM__;
$r = wp_update_term($term_id, 'product_cat',
    ['name' => 'JaamProbeCatRenamed',
     'slug' => 'jaam-probe-cat-renamed']);
jaam_probe_out(['updated' => !is_wp_error($r),
    'error' => is_wp_error($r) ? $r->get_error_message() : '']);
""".replace("__TERM__", str(int(term_id))))
        # Queue flush happens at that process shutdown; read state now.
        state = wp_eval_json(PHP_HELPERS + r"""
jaam_probe_out(['state' => jaam_probe_state()]);
""")
        st = state.get("state") or {}
        record("term-rename >500 triggers full backfill",
               renamed.get("updated") is True
               and (not st.get("finished")
                    or bool(st.get("restart_requested"))),
               f"renamed={renamed} state_done={st.get('done')} "
               f"cursor={st.get('cursor_id')} "
               f"finished={st.get('finished')} "
               f"restart_requested={st.get('restart_requested')}")
        drained = drain(max_chunks=30)
        facets = wp_eval_json(PHP_HELPERS + r"""
global $wpdb; $p = $wpdb->prefix;
$q = static function ($label) use ($wpdb, $p) {
    return (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}jaam_catalog_facets"
        . " WHERE facet_key = 'category' AND facet_value = %s"
        . " AND facet_label = %s", (string) __TERM__, $label));
};
jaam_probe_out(['new_label' => $q('JaamProbeCatRenamed'),
    'old_label' => $q('JaamProbeCat'),
    'state' => jaam_probe_state(), 'counts' => jaam_probe_counts()]);
""".replace("__TERM__", str(int(term_id))))
        record("term-rename facet labels follow x501",
               facets.get("new_label") == 501
               and facets.get("old_label") == 0
               and bool((facets.get("state") or {}).get("finished")),
               f"facets={facets}")
    finally:
        wp_eval_json(r"""
foreach (['jaam-probe-cat', 'jaam-probe-cat-renamed'] as $slug) {
    $t = get_term_by('slug', $slug, 'product_cat');
    if ($t) { wp_delete_term($t->term_id, 'product_cat'); }
}
echo json_encode(['term_deleted' => true]) . "\n";
""")
        out, drained = cleanup_752()
        c = drained.get("counts") or {}
        record("term-rename cleanup",
               out.get("deleted") == 752
               and c.get("index_rows") == c.get("published"),
               f"deleted={out.get('deleted')} index="
               f"{c.get('index_rows')} published={c.get('published')}")


def sc_table_self_heal(ctx):
    """Drop jaam_catalog_tokens under a healthy stamp ('4'):
    next init must recreate it; backfill refills tokens."""
    before = counts()
    dropped = wp_eval_json(PHP_HELPERS + r"""
global $wpdb;
$wpdb->query("DROP TABLE IF EXISTS {$wpdb->prefix}jaam_catalog_tokens");
$exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',
    $wpdb->prefix . 'jaam_catalog_tokens'));
jaam_probe_out(['dropped' => null === $exists,
    'schema' => (string) get_option('jaam_schema_version', '')]);
""")
    record("table-self-heal drop under healthy stamp",
           dropped.get("dropped") is True
           and dropped.get("schema") == "4",
           f"before_tokens={before.get('token_rows')} {dropped}")
    # Init schema check is throttled to once per 60s by design
    # (CatalogWiring INIT_CHECK_THROTTLE); poll home until the
    # throttle window passes instead of assuming instant heal.
    healed = {}
    s_home = 0
    deadline = time.time() + 90
    while time.time() < deadline:
        s_home, _, _ = ctx["anon"].request("GET", "/")
        healed = wp_eval_json(PHP_HELPERS + r"""
global $wpdb;
$exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',
    $wpdb->prefix . 'jaam_catalog_tokens'));
jaam_probe_out(['exists' => null !== $exists,
    'counts' => jaam_probe_counts()]);
""")
        if healed.get("exists") is True:
            break
        time.sleep(5)
    record("table-self-heal recreated on init",
           s_home == 200 and healed.get("exists") is True
           and (healed.get("counts") or {}).get("schema") == "4",
           f"home={s_home} healed={healed}")
    # Refill: restart backfill so token rows return.
    wp_eval_json(
        "$svc = JaamStoreCore\\Catalog\\CatalogWiring::service();"
        "$svc->restartBackfill();"
        "echo json_encode(['restarted' => true]) . \"\\n\";")
    drained = drain(max_chunks=30)
    c = drained.get("counts") or {}
    total, _ = catalog_total(ctx["anon"], "iphone17")
    record("table-self-heal tokens refilled",
           (c.get("token_rows") or 0) > 0
           and c.get("index_rows") == c.get("published")
           and (total or 0) >= 1,
           f"tokens={c.get('token_rows')} index={c.get('index_rows')} "
           f"published={c.get('published')} search_total={total}")


def sc_degrade_theme(ctx):
    """Real degrade: switch to a foreign theme. Price guard must
    still scrub inquiry prices (Store API + wc/v3 admin), front
    stays 200, catalog route unregistered (404); restore theme."""
    pid, created = ensure_inquiry(ctx)
    theme = os.environ.get("JAAM_LIVE_THEME", "jaamstore")
    foreign = os.environ.get("JAAM_LIVE_DEGRADE_THEME",
                             "twentytwentyfive")
    switched = False
    try:
        rc, out, err = wp_cli(["theme", "activate", foreign])
        switched = rc == 0
        record("degrade theme switch", switched,
               f"activate {foreign} rc={rc} {err[-200:]}")
        if not switched:
            return
        anon = Client(ctx["base"])
        s_home, _, _ = anon.request("GET", "/")
        s, _, raw = anon.request(
            "GET", f"/wp-json/wc/store/v1/products/{pid}")
        try:
            body = json.loads(raw)
        except json.JSONDecodeError:
            body = raw
        record("degrade Store API inquiry leak=0",
               s_home == 200 and s == 200
               and leak_count(raw, body) == 0,
               f"home={s_home} store={s} "
               f"leaks={leak_count(raw, body)}")
        s, _, raw = ctx["admin"].request(
            "GET", f"/wp-json/wc/v3/products/{pid}")
        try:
            body = json.loads(raw)
        except json.JSONDecodeError:
            body = raw
        record("degrade wc/v3 admin inquiry leak=0",
               s == 200 and leak_count(raw, body) == 0,
               f"status={s} leaks={leak_count(raw, body)}")
        s, _, _ = anon.request(
            "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
        record("degrade catalog route absent", s == 404,
               f"status={s} (core degraded, no service registered)")
    finally:
        if switched:
            rc, out, err = wp_cli(["theme", "activate", theme])
            s, _, _ = ctx["anon"].request(
                "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
            record("degrade restore theme + catalog back",
                   rc == 0 and s == 200,
                   f"activate {theme} rc={rc} catalog={s} {err[-160:]}")
        if created:
            delete_product(ctx["admin"], pid)


def sc_mysql_rollback(ctx):
    """Migration fault injection (T08): a VIEW squatting on
    jaam_transient_ledger makes step 004 DDL fail mid-run.
    MySQL DDL implicit-commits, so the contract is: stamp does
    NOT advance, health=failed with backoff, earlier step stays
    recorded, and after repair the run resumes to stamp 4."""
    fault = wp_eval_json(PHP_HELPERS + r"""
global $wpdb; $p = $wpdb->prefix;
$wpdb->query("DROP TABLE IF EXISTS {$p}jaam_cache_generations");
$wpdb->query("DROP TABLE IF EXISTS {$p}jaam_transient_ledger");
$wpdb->query("DELETE FROM {$p}jaam_migrations WHERE migration_id IN"
    . " ('20261218_003_cache_generations',"
    . " '20261218_004_transient_ledger')");
update_option('jaam_schema_version', '2', true);
delete_option('jaam_migration_health');
$wpdb->query("CREATE VIEW {$p}jaam_transient_ledger AS SELECT 1 AS x");
$r = JaamStoreCore\Migration\Registry::run();
jaam_probe_out(['run' => $r,
    'stamp' => (string) get_option('jaam_schema_version', ''),
    'health' => JaamStoreCore\Migration\Registry::health(),
    'migrations' => (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$p}jaam_migrations")]);
""")
    run = fault.get("run") or {}
    health = fault.get("health") or {}
    record("mysql-rollback fault: stamp held, health failed",
           run.get("ok") is False and fault.get("stamp") == "2"
           and health.get("status") == "failed",
           f"run={run} stamp={fault.get('stamp')} health={health} "
           f"migrations={fault.get('migrations')}")
    # A plain request during backoff must not re-run DDL / fatal.
    s_home, _, _ = ctx["anon"].request("GET", "/")
    record("mysql-rollback backoff request safe", s_home == 200,
           f"home={s_home}")
    repair = wp_eval_json(PHP_HELPERS + r"""
global $wpdb; $p = $wpdb->prefix;
$wpdb->query("DROP VIEW IF EXISTS {$p}jaam_transient_ledger");
delete_option('jaam_migration_health');
$r = JaamStoreCore\Migration\Registry::run();
$tables = $wpdb->get_col($wpdb->prepare(
    'SHOW TABLES LIKE %s', $wpdb->esc_like($p . 'jaam_') . '%'));
jaam_probe_out(['run' => $r,
    'stamp' => (string) get_option('jaam_schema_version', ''),
    'health' => JaamStoreCore\Migration\Registry::health(),
    'migrations' => (int) $wpdb->get_var(
        "SELECT COUNT(*) FROM {$p}jaam_migrations"),
    'jaam_tables' => count((array) $tables),
    'counts' => jaam_probe_counts()]);
""")
    run2 = repair.get("run") or {}
    record("mysql-rollback repair resumes to stamp 4",
           run2.get("ok") is True and repair.get("stamp") == "4"
           and (repair.get("health") or {}).get("status") == "ok"
           and repair.get("migrations") == 4,
           f"run={run2} stamp={repair.get('stamp')} "
           f"migrations={repair.get('migrations')} "
           f"tables={repair.get('jaam_tables')}")
    # Generations table was recreated empty; refill index state.
    wp_eval_json(
        "$svc = JaamStoreCore\\Catalog\\CatalogWiring::service();"
        "if ($svc) { $svc->restartBackfill(); }"
        "echo json_encode(['restarted' => (bool) $svc]) . \"\\n\";")
    drained = drain(max_chunks=30)
    c = drained.get("counts") or {}
    record("mysql-rollback catalog healthy after repair",
           c.get("index_rows") == c.get("published")
           and c.get("schema") == "4",
           f"index={c.get('index_rows')} "
           f"published={c.get('published')} schema={c.get('schema')}")


def sc_multisite(ctx):
    """Multisite guard. The single-site test WP must NOT be
    converted in place; without a separate throwaway multisite
    (JAAM_LIVE_MULTISITE_*) this is an explicit SKIP."""
    base = os.environ.get("JAAM_LIVE_MULTISITE_BASE", "")
    if not base:
        is_ms = wp_eval("echo is_multisite() ? '1' : '0';") \
            if wp_configured() else None
        record("multisite guard", None,
               f"current install is_multisite={is_ms}; converting it "
               "in place is not safe — integrator: point "
               "JAAM_LIVE_MULTISITE_BASE/USER/PASS/INQUIRY_ID at a "
               "throwaway multisite with core active + inquiry "
               "product seeded, then re-run --scenario multisite")
        return
    anon = Client(base)
    s_home, _, _ = anon.request("GET", "/")
    record("multisite front stays up", s_home == 200, f"home={s_home}")
    s, _, _ = anon.request(
        "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
    record("multisite catalog route absent", s == 404, f"status={s}")
    inquiry = os.environ.get("JAAM_LIVE_MULTISITE_INQUIRY_ID", "")
    if not inquiry:
        record("multisite inquiry leak", None,
               "JAAM_LIVE_MULTISITE_INQUIRY_ID not set")
    else:
        s, _, raw = anon.request(
            "GET", f"/wp-json/wc/store/v1/products/{inquiry}")
        try:
            body = json.loads(raw)
        except json.JSONDecodeError:
            body = raw
        record("multisite Store API inquiry leak=0",
               s == 200 and leak_count(raw, body) == 0,
               f"status={s} leaks={leak_count(raw, body)}")
    user = os.environ.get("JAAM_LIVE_MULTISITE_USER", "")
    admin = Client(base)
    if not user or not admin.login(
            user, os.environ.get("JAAM_LIVE_MULTISITE_PASS", "")):
        record("multisite self-deactivate on admin hit", None,
               "JAAM_LIVE_MULTISITE_USER/PASS missing/bad")
    else:
        admin.request("GET", "/wp-admin/plugins.php")
        s, _, raw = admin.request(
            "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
        record("multisite self-deactivate on admin hit", s == 404,
               f"catalog after admin hit={s} (plugin deactivated "
               "itself; verify in plugins list)")


def sc_uninstall_clean(ctx):
    """Uninstall callback residue audit + restore. Calls the
    exact register_uninstall_hook callback; `wp plugin uninstall`
    file deletion is NOT exercised (it would delete the linked
    plugin source in the test env)."""
    residue_php = PHP_HELPERS + r"""
global $wpdb; $p = $wpdb->prefix;
$options = ['jaamstore_options', 'jaam_schema_version',
    'jaam_catalog_backfill_state', 'jaam_catalog_pending_single',
    'jaam_catalog_reconcile_report', 'jaam_catalog_brand_warnings',
    'jaam_catalog_brand_warnings_overflow', 'jaam_catalog_index_log',
    'jaam_alias_map_hash', 'jaam_alias_collisions',
    'jaam_alias_disabled', 'jaam_migration_health',
    'jaam_upgrade_lock'];
$in = "'" . implode("','", $options) . "'";
$opt_left = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$p}options WHERE option_name IN ({$in})");
$prefix_left = 0;
foreach (['jaam_cat_', 'jaam_lock_', 'jaam_deg_',
          '_transient_jaam_cat_', '_transient_timeout_jaam_cat_']
        as $prefix) {
    $prefix_left += (int) $wpdb->get_var($wpdb->prepare(
        "SELECT COUNT(*) FROM {$p}options WHERE option_name LIKE %s",
        $wpdb->esc_like($prefix) . '%'));
}
$tables = $wpdb->get_col($wpdb->prepare('SHOW TABLES LIKE %s',
    $wpdb->esc_like($p . 'jaam_') . '%'));
$as_left = -1;
if (function_exists('as_get_scheduled_actions')) {
    $as_left = count(as_get_scheduled_actions(
        ['group' => 'jaamstore-catalog', 'per_page' => 100,
         'status' => 'pending'], 'ids'));
    $as_left += count(as_get_scheduled_actions(
        ['group' => 'jaamstore-orders', 'per_page' => 100,
         'status' => 'pending'], 'ids'));
}
$cron_left = 0;
foreach (['jaam_catalog_backfill', 'jaam_catalog_reconcile',
          'jaam_catalog_index_single', 'jaam_catalog_cache_cleanup']
        as $hook) {
    if (wp_next_scheduled($hook)) { $cron_left++; }
}
$meta_left = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$p}postmeta WHERE meta_key IN"
    . " ('_jaam_price_mode', '_jaam_brand_term_id', '_jaam_brand_key')");
jaam_probe_out(['options_left' => $opt_left,
    'prefix_options_left' => $prefix_left,
    'jaam_tables_left' => count((array) $tables),
    'tables' => array_values((array) $tables),
    'as_pending_left' => $as_left, 'cron_left' => $cron_left,
    'meta_left' => $meta_left]);
"""
    before = wp_eval_json(residue_php)
    # Real uninstall runs with the plugin deactivated; calling
    # the callback while active lets init self-heal recreate
    # schema/options/schedules before the residue read. Mirror
    # WP: deactivate, load the plugin file in a fresh process
    # (plugins_loaded already fired, so no service registers),
    # call the exact callback, read residue, reactivate.
    rc_off, _, err_off = wp_cli(["plugin", "deactivate",
                                 "jaamstore-core"])
    ran = wp_eval_json(
        "require WP_PLUGIN_DIR . '/jaamstore-core/jaamstore-core.php';"
        "jaamstore_core_uninstall();"
        "echo json_encode(['ran' => true]) . \"\\n\";", timeout=300)
    after = wp_eval_json(residue_php)
    rc_on, _, err_on = wp_cli(["plugin", "activate",
                               "jaamstore-core"])
    record("uninstall deactivate/reactivate around callback",
           rc_off == 0 and rc_on == 0,
           f"deactivate_rc={rc_off} {err_off[-160:]} "
           f"activate_rc={rc_on} {err_on[-160:]}")
    record("uninstall residue zero",
           ran.get("ran") is True
           and after.get("options_left") == 0
           and after.get("prefix_options_left") == 0
           and after.get("jaam_tables_left") == 0
           and after.get("as_pending_left") in (0, -1)
           and after.get("cron_left") == 0
           and after.get("meta_left") == 0,
           f"before={before} after={after}")
    # Restore: next init recreates schema; drain backfill.
    s_home, _, _ = ctx["anon"].request("GET", "/")
    wp_eval_json(
        "$svc = JaamStoreCore\\Catalog\\CatalogWiring::service();"
        "if ($svc) { $svc->restartBackfill(); }"
        "echo json_encode(['restarted' => (bool) $svc]) . \"\\n\";")
    drained = drain(max_chunks=30)
    c = drained.get("counts") or {}
    s_cat, _, _ = ctx["anon"].request(
        "GET", "/wp-json/jaamstore/v1/catalog?context=catalog")
    record("uninstall restore schema+catalog",
           s_home == 200 and s_cat == 200 and c.get("schema") == "4"
           and c.get("index_rows") == c.get("published"),
           f"home={s_home} catalog={s_cat} schema={c.get('schema')} "
           f"index={c.get('index_rows')} "
           f"published={c.get('published')} "
           "(panel options/meta were removed by design; DB backup "
           "restore by integrator is the full rollback)")


SCENARIOS = {
    "aliases-canonical": sc_aliases_canonical,
    "uppercase-route": sc_uppercase_route,
    "wpv2-guest": sc_wpv2_guest,
    "bulk-edit": sc_bulk_edit,
    "csv-import": sc_csv_import,
    "backfill-752-interrupt": sc_backfill_752_interrupt,
    "term-rename-500": sc_term_rename_500,
    "table-self-heal": sc_table_self_heal,
    "degrade-theme": sc_degrade_theme,
    "mysql-rollback": sc_mysql_rollback,
    "multisite": sc_multisite,
    "uninstall-clean": sc_uninstall_clean,
}

if __name__ == "__main__":
    sys.exit(main())
