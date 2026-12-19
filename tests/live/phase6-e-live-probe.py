#!/usr/bin/env python3
"""Phase 6 integration E live probe.

Serial protocol: atomic marker /tmp/jaam-live-owner, DB backup,
theme/core symlinks swapped to this repo, fixture (normal +
inquiry-sentinel + grouped-with-inquiry-child products, system
pages), named checks: guest state without cookie, wishlist/
compare toggles, cart add + inquiry/grouped rejection with zero
sentinel leak, shipping quote, mode-1 order + idempotent replay
(no full code), trace POST + uniform 404, compare/wishlist/
checkout pages 200. FULL restore (DB + symlinks + restart) with
home-200 / 6-products verification. Exit non-zero on failure.
"""
import json
import os
import re
import subprocess
import sys
import tempfile
import time
import urllib.error
import urllib.request
import uuid
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
WP_TEST = Path(os.environ.get(
    "JAAM_WP_TEST", Path.home() / "workspace/wordpress-test"))
BASE = os.environ.get("JAAM_LIVE_BASE", "http://127.0.0.1:8080").rstrip("/")
MARKER = Path("/tmp/jaam-live-owner")
BACKUP = WP_TEST / "jaam-phase6e-backup.sql"
OUTPUT = REPO / "plan/phase6-execution/E-live-probe.txt"
PHP = WP_TEST / "runtime/php/php"
SENTINEL = "987654321"
LEAKS = [SENTINEL, "987,654,321", "۹۸۷٬۶۵۴٬۳۲۱", "۹۸۷۶۵۴۳۲۱"]
LINES, RESULTS = [], []
COOKIES = {}


def log(line=""):
    LINES.append(line)
    print(line, flush=True)


def check(name, ok, detail=""):
    RESULTS.append((name, bool(ok)))
    log(f"[{'PASS' if ok else 'FAIL'}] {name}"
        + (f" — {detail}" if detail else ""))


def run(cmd, env=None, **kw):
    proc = subprocess.run(cmd, capture_output=True, text=True,
                          env={**os.environ, **(env or {})}, **kw)
    if proc.returncode != 0:
        raise RuntimeError(f"{cmd[0]} rc={proc.returncode}: "
                           f"{proc.stderr.strip()[-500:]}")
    return proc


def wp(*args):
    return run([str(PHP), str(WP_TEST / "bin/wp"),
                f"--path={WP_TEST / 'wordpress'}", "--allow-root", *args])


def http(method, path, body=None, headers=None, cookies=True):
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(BASE + path, data=data, method=method)
    req.add_header("Origin", BASE)
    if data is not None:
        req.add_header("Content-Type", "application/json")
    if cookies and COOKIES:
        req.add_header("Cookie", "; ".join(
            f"{k}={v}" for k, v in COOKIES.items()))
    for k, v in (headers or {}).items():
        req.add_header(k, v)
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            status, text, hdrs = resp.status, resp.read().decode(
                "utf-8", "replace"), resp.headers
    except urllib.error.HTTPError as e:
        status, text, hdrs = e.code, e.read().decode(
            "utf-8", "replace"), e.headers
    if cookies:
        for raw in hdrs.get_all("Set-Cookie") or []:
            pair = raw.split(";", 1)[0]
            if "=" in pair:
                k, v = pair.split("=", 1)
                if v:
                    COOKIES[k.strip()] = v.strip()
    return status, text, hdrs


def env_file():
    out = {}
    for line in (WP_TEST / ".env").read_text().splitlines():
        if "=" in line:
            k, v = line.split("=", 1)
            out[k.strip()] = v.strip()
    return out


def leak_free(text):
    return not any(s in text for s in LEAKS)


def jload(text):
    try:
        return json.loads(text)
    except Exception:
        return {}


FIXTURE_PHP = r"""
wp_set_current_user(1);
$mk = static function ($title, $slug, $type) {
    $id = wp_insert_post([
        'post_type' => 'product', 'post_status' => 'publish',
        'post_title' => $title, 'post_name' => $slug,
    ]);
    wp_set_object_terms($id, $type, 'product_type');
    update_post_meta($id, '_visibility', 'visible');
    update_post_meta($id, '_stock_status', 'instock');
    return (int) $id;
};
$normal = $mk('محصول عادی پروب ۶', 'probe6-normal', 'simple');
update_post_meta($normal, '_regular_price', '1000000');
update_post_meta($normal, '_price', '1000000');
update_post_meta($normal, '_manage_stock', 'yes');
update_post_meta($normal, '_stock', '10');
$inquiry = $mk('محصول استعلامی پروب ۶', 'probe6-inquiry', 'simple');
update_post_meta($inquiry, '_regular_price', '987654321');
update_post_meta($inquiry, '_price', '987654321');
update_post_meta($inquiry, '_jaam_price_mode', 'inquiry');
$grouped = $mk('محصول گروهی پروب ۶', 'probe6-grouped', 'grouped');
update_post_meta($grouped, '_children', [$normal, $inquiry]);
foreach ([$normal, $inquiry, $grouped] as $pid) {
    do_action('save_post_product', $pid);
    if (function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($pid);
    }
}
$system = \JaamStoreCore\Support\SystemTools::runSystemPages();
flush_rewrite_rules(false);
echo json_encode([
    'normal_id' => $normal, 'inquiry_id' => $inquiry,
    'grouped_id' => $grouped,
    'system_ok' => is_array($system) ? !empty($system['ok']) : true,
    'system_detail' => is_array($system)
        ? (string) ($system['message'] ?? '') : (string) $system,
], JSON_UNESCAPED_UNICODE) . "\n";
"""


def main():
    try:
        fd = os.open(MARKER, os.O_CREAT | os.O_EXCL | os.O_WRONLY)
    except FileExistsError:
        log(f"marker {MARKER} held — another live probe owns WP; abort")
        return 2
    os.write(fd, f"phase6-e pid={os.getpid()}\n".encode())
    os.close(fd)
    theme_link = WP_TEST / "wordpress/wp-content/themes/jaamstore"
    core_link = WP_TEST / "wordpress/wp-content/plugins/jaamstore-core"
    prior_theme = os.readlink(theme_link) if theme_link.is_symlink() else None
    prior_core = os.readlink(core_link) if core_link.is_symlink() else None
    creds = env_file()
    db_env = {"MYSQL_PWD": creds.get("DB_PASS", "")}
    mariadb = WP_TEST / "runtime/mariadb/bin/mariadb"
    dump = WP_TEST / "runtime/mariadb/bin/mariadb-dump"
    db_args = ["-h127.0.0.1", "-P3307", f"-u{creds.get('DB_USER', 'wp_test')}"]
    restore_ok = False
    wp_config = WP_TEST / "wordpress/wp-config.php"
    wp_config_bytes = wp_config.read_bytes()
    try:
        run([str(WP_TEST / "wp-test.sh"), "start"])
        with open(BACKUP, "wb") as fh:
            proc = subprocess.run(
                [str(dump), *db_args, creds.get("DB_NAME", "wordpress_test")],
                stdout=fh, stderr=subprocess.PIPE, text=True,
                env={**os.environ, **db_env})
            if proc.returncode != 0:
                raise RuntimeError(f"dump failed: {proc.stderr[-300:]}")
        if theme_link.is_symlink() or theme_link.exists():
            theme_link.unlink()
        theme_link.symlink_to(REPO / "wp-content/themes/jaamstore")
        if core_link.is_symlink() or core_link.exists():
            core_link.unlink()
        core_link.symlink_to(REPO / "wp-content/plugins/jaamstore-core")
        # Local-origin declaration (RestGuard fail-closed design):
        # temporary wp-config constants, restored byte-exact below.
        cfg = wp_config.read_text()
        if "JAAM_ENV_ORIGIN" not in cfg:
            cfg = cfg.replace(
                "require_once ABSPATH . 'wp-settings.php';",
                "define('WP_ENVIRONMENT_TYPE', 'local');\n"
                "define('JAAM_ENV_ORIGIN', 'http://127.0.0.1:8080');\n"
                "require_once ABSPATH . 'wp-settings.php';", 1)
            wp_config.write_text(cfg)
        run([str(WP_TEST / "wp-test.sh"), "restart"])
        wp("theme", "activate", "jaamstore")
        wp("plugin", "activate", "jaamstore-core")
        with tempfile.NamedTemporaryFile(
                "w", suffix=".php", delete=False) as fh:
            fh.write("<?php\n" + FIXTURE_PHP)
            fixture = fh.name
        fx = json.loads(
            wp("eval-file", fixture).stdout.strip().splitlines()[-1])
        os.unlink(fixture)
        log(f"fixture {json.dumps(fx, ensure_ascii=False)}")
        check("fixture-system-pages", fx["system_ok"],
              fx["system_detail"][:200])
        normal, inquiry, grouped = (fx["normal_id"], fx["inquiry_id"],
                                    fx["grouped_id"])
        rest = "/wp-json/jaamstore/v1"

        # Guest state: no cookie sent, none set, empty shape.
        status, text, hdrs = http("GET", f"{rest}/state", cookies=False)
        data = jload(text).get("data") or {}
        set_cookie = ";".join(hdrs.get_all("Set-Cookie") or [])
        check("state-guest-no-cookie",
              status == 200 and data.get("wishlist_ids") == []
              and data.get("compare_ids") == []
              and "jaam_session" not in set_cookie
              and "woocommerce" not in set_cookie
              and bool(data.get("nonce")),
              f"status={status} set-cookie={set_cookie[:80]!r}")
        nonce = data.get("nonce") or ""
        auth = {"X-WP-Nonce": nonce}

        # Toggles create the guest session and persist ids.
        status, text, _ = http("POST", f"{rest}/state/wishlist/toggle",
                               {"product_id": normal}, auth)
        check("toggle-wishlist", status == 200
              and normal in (jload(text).get("data") or {}).get("ids", []),
              f"status={status}")
        status, text, _ = http("POST", f"{rest}/state/compare/toggle",
                               {"product_id": normal}, auth)
        ok1 = status == 200 and normal in (
            jload(text).get("data") or {}).get("ids", [])
        status, text, _ = http("POST", f"{rest}/state/compare/toggle",
                               {"product_id": inquiry}, auth)
        ok2 = status == 200 and inquiry in (
            jload(text).get("data") or {}).get("ids", [])
        check("toggle-compare", ok1 and ok2 and leak_free(text),
              f"status={status}")
        status, text, _ = http("GET", f"{rest}/state")
        data = jload(text).get("data") or {}
        check("state-persists-session",
              status == 200 and data.get("wishlist_ids") == [normal]
              and set(data.get("compare_ids") or []) == {normal, inquiry}
              and leak_free(text), f"status={status}")
        nonce = data.get("nonce") or nonce
        auth = {"X-WP-Nonce": nonce}

        # Cart: normal adds; inquiry + grouped rejected, no leak.
        status, text, _ = http(
            "POST", f"{rest}/cart/add",
            {"product_id": normal, "quantity": 1},
            {**auth, "Idempotency-Key": str(uuid.uuid4())})
        cart = jload(text).get("data") or {}
        check("cart-add-normal", status == 200
              and cart.get("count") == 1 and leak_free(text),
              f"status={status} count={cart.get('count')}")
        for name, pid in [("cart-reject-inquiry", inquiry),
                          ("cart-reject-grouped", grouped)]:
            status, text, _ = http(
                "POST", f"{rest}/cart/add",
                {"product_id": pid, "quantity": 1},
                {**auth, "Idempotency-Key": str(uuid.uuid4())})
            check(name, status >= 400 and leak_free(text),
                  f"status={status} body={text[:160]}")

        # Pages 200 (compare with ids, wishlist, checkout, cart).
        status, compare, _ = http(
            "GET", f"/compare/?ids={normal},{inquiry}")
        check("compare-page-200", status == 200
              and "data-compare-page" in compare and leak_free(compare),
              f"status={status}")
        status, wishlist, _ = http("GET", "/wishlist/")
        check("wishlist-page-200", status == 200
              and "jaam-wishlist" in wishlist and leak_free(wishlist),
              f"status={status}")
        status, checkout, _ = http("GET", "/checkout/")
        check("checkout-page-200-mode1", status == 200
              and "jaam-order-form" in checkout and leak_free(checkout),
              f"status={status}")
        token_m = re.search(r'name="form_token"\s+value="([^"]+)"', checkout)
        province_m = re.search(
            r'name="province"[^>]*>.*?<option value="([^"]+)"',
            checkout, re.S)
        form_token = token_m.group(1) if token_m else ""
        province = province_m.group(1) if province_m else ""

        # Shipping quote.
        status, text, _ = http(
            "POST", f"{rest}/shipping/quote",
            {"province": province, "city": "اصفهان",
             "postcode": "1234567890"}, auth)
        quote = jload(text).get("data") or {}
        check("shipping-quote", status == 200
              and "methods" in quote and leak_free(text),
              f"status={status} methods={len(quote.get('methods') or [])}")
        method = ""
        if quote.get("methods"):
            method = quote.get("selected_method_id") or \
                quote["methods"][0].get("id", "")

        # Mode-1 order (wait out the anti-abuse min age), replay.
        time.sleep(3.2)
        mobile = "0912" + str(int(time.time()) % 10000000).zfill(7)
        body = {
            "name": "کاربر پروب", "mobile": mobile,
            "province": province, "city": "اصفهان",
            "postcode": "1234567890", "address": "خیابان پروب پلاک ۱",
            "note": "", "email": "", "coupon": "",
            "shipping_method": method, "terms_accepted": True,
            "honeypot": "", "form_token": form_token,
        }
        key = str(uuid.uuid4())
        status, text, _ = http("POST", f"{rest}/orders", body,
                               {**auth, "Idempotency-Key": key})
        order = jload(text).get("data") or {}
        code = order.get("code") or ""
        check("order-mode1-created", status in (200, 201)
              and code.startswith("JM") and leak_free(text),
              f"status={status} code_last4={order.get('code_last4')}")
        status, text, _ = http("POST", f"{rest}/orders", body,
                               {**auth, "Idempotency-Key": key})
        replay = jload(text).get("data") or {}
        check("order-replay-idempotent-no-full-code",
              status in (200, 201) and not replay.get("code")
              and bool(replay.get("code_last4"))
              and code not in text,
              f"status={status} body={text[:200]}")
        count = wp("eval",
                   "echo count(wc_get_orders(['limit' => -1,"
                   " 'billing_phone' => '" + mobile + "',"
                   " 'return' => 'ids']));").stdout.strip()
        check("order-single-row", count == "1", f"orders={count}")

        # Trace: correct pair answers; wrong pair uniform 404;
        # GET on trace route is not a trace read.
        status, text, _ = http("POST", f"{rest}/orders/trace",
                               {"code": code, "mobile": mobile})
        trace = jload(text).get("data") or {}
        check("trace-post-ok", status == 200
              and bool(trace.get("status_label")) and leak_free(text),
              f"status={status} body={text[:160]}")
        status_wrong, text_wrong, _ = http(
            "POST", f"{rest}/orders/trace",
            {"code": code, "mobile": "09120000000"})
        status_bad, text_bad, _ = http(
            "POST", f"{rest}/orders/trace",
            {"code": "JM-000000", "mobile": mobile})
        check("trace-uniform-404",
              status_wrong == 404 and status_bad == 404
              and (jload(text_wrong).get("error") or {}).get("code")
              == (jload(text_bad).get("error") or {}).get("code")
              == "not_found"
              and (jload(text_wrong).get("error") or {}).get("message_fa")
              == (jload(text_bad).get("error") or {}).get("message_fa"),
              f"wrong={status_wrong} bad={status_bad}")
        status, text, _ = http("GET", f"{rest}/orders/trace")
        check("trace-get-rejected", status in (404, 405),
              f"status={status}")
        status, home, _ = http("GET", "/")
        check("home-200-no-leak", status == 200 and leak_free(home),
              f"status={status}")
    finally:
        try:
            with open(BACKUP, "rb") as fh:
                proc = subprocess.run(
                    [str(mariadb), *db_args,
                     creds.get("DB_NAME", "wordpress_test")],
                    stdin=fh, capture_output=True, text=True,
                    env={**os.environ, **db_env})
                if proc.returncode != 0:
                    log(f"RESTORE DB FAIL {proc.stderr[-300:]}")
            if theme_link.is_symlink():
                theme_link.unlink()
            if prior_theme:
                theme_link.symlink_to(prior_theme)
            if core_link.is_symlink():
                core_link.unlink()
            if prior_core:
                core_link.symlink_to(prior_core)
            wp_config.write_bytes(wp_config_bytes)
            run([str(WP_TEST / "wp-test.sh"), "restart"])
            status, _b, _h = http("GET", "/", cookies=False)
            count = wp("eval",
                       "echo count(get_posts(['post_type' => 'product',"
                       " 'post_status' => 'publish', 'posts_per_page' => -1,"
                       " 'fields' => 'ids']));").stdout.strip()
            restore_ok = status == 200 and count == "6"
            log(f"restore home={status} products={count}")
        except Exception as exc:  # restore must be reported, not hidden
            log(f"RESTORE FAIL {exc}")
        finally:
            MARKER.unlink(missing_ok=True)
    passed = sum(1 for _n, ok in RESULTS if ok)
    log(f"RESULT {passed}/{len(RESULTS)}")
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    OUTPUT.write_text("\n".join(LINES) + "\n", encoding="utf-8")
    return 0 if passed == len(RESULTS) and restore_ok and RESULTS else 1


if __name__ == "__main__":
    sys.exit(main())
