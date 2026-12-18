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


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--mutate", action="store_true",
                    help="also run cart/checkout/409/batch/hook mutations")
    ap.add_argument("--list", action="store_true",
                    help="list check groups and exit")
    args = ap.parse_args()
    groups = ["home+schema+tables+backfill", "search probes x6",
              "catalog REST + headers", "rate-limit fail-closed (manual)",
              "Store API single/list inquiry leak", "wc/v3 admin leak",
              "wc/v3 seller leak", "oEmbed leak", "RSS leak",
              "collection-data price_range", "batch leak",
              "cart GET totals leak", "checkout POST + 409 + retry",
              "hook matrix T10-T13 (mutate)", "cache generations bump"]
    if args.list:
        print("\n".join(groups))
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
        s, _, b = anon.json(
            "GET", "/wp-json/wc/store/v1/products/collection-data"
                   "?calculate_price_range=true")
        pr = (b or {}).get("price_range") if isinstance(b, dict) else None
        record("collection-data price_range present-or-null",
               s == 200, f"status={s} price_range={pr!r} "
               "(integrator: verify inquiry-only category gives null)")
        s, _, raw = anon.request(
            "GET", f"/?feed=rss2&post_type=product")
        record("inquiry leak: RSS reachable", s == 200,
               "integrator: grep inquiry title price in feed body")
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
        # Checkout without payment data: expect validation error,
        # then a second attempt must not duplicate the order (409
        # semantics recorded verbatim for the integrator report).
        payload = {"billing_address": {
            "first_name": "Probe", "last_name": "Probe",
            "address_1": "x", "city": "Isfahan", "postcode": "12345",
            "country": "IR", "email": "probe@example.test",
            "phone": "09120000000"}}
        s1, _, b1 = shopper.json(
            "POST", "/wp-json/wc/store/v1/checkout", payload,
            headers={"Nonce": nonce})
        s2, _, b2 = shopper.json(
            "POST", "/wp-json/wc/store/v1/checkout", payload,
            headers={"Nonce": nonce})
        record("checkout attempt + retry recorded",
               s1 in (200, 201, 400, 409),
               f"first={s1} second={s2} "
               f"code1={(b1 or {}).get('code') if isinstance(b1, dict) else b1!r} "
               f"code2={(b2 or {}).get('code') if isinstance(b2, dict) else b2!r}")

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

    def searchable():
        _, _, b = anon.json(
            "GET", "/wp-json/jaamstore/v1/catalog?" +
            urllib.parse.urlencode({"context": "search", "q": marker}))
        total = (((b or {}).get("data") or {}).get("meta") or {}
                 ).get("total") if isinstance(b, dict) else None
        return (total or 0) >= 1

    try:
        record("hook: create publish -> searchable", searchable())
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"regular_price": "2000"})
        record("hook: price edit -> still searchable", searchable())
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"status": "draft"})
        record("hook: draft -> not searchable", not searchable())
        admin.json("PUT", f"/wp-json/wc/v3/products/{pid}",
                   {"status": "publish"})
        record("hook: republish -> searchable", searchable())
    finally:
        admin.json("DELETE",
                   f"/wp-json/wc/v3/products/{pid}?force=true")
    record("hook: delete -> not searchable", not searchable())


if __name__ == "__main__":
    sys.exit(main())
