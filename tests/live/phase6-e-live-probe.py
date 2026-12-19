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
import urllib.parse
import urllib.request
import threading
import uuid
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
WP_TEST = Path(os.environ.get(
    "JAAM_WP_TEST", Path.home() / "workspace/wordpress-test"))
BASE = os.environ.get("JAAM_LIVE_BASE", "http://127.0.0.1:8080").rstrip("/")
MARKER = Path("/tmp/jaam-live-owner")
BACKUP = WP_TEST / "jaam-phase6-fix4-backup.sql"
OUTPUT = REPO / "plan/phase6-execution/fix-round-4/live-probe.txt"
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


def robots_noindex(html):
    """True only when a robots meta tag carries noindex
    (fix3 #13: parse the meta tag, never substring-match
    the whole document)."""
    for tag in re.findall(r"<meta\b[^>]*>", html, re.I):
        # WP core emits single-quoted attrs
        # (robots-template.php); accept both quote styles.
        attrs = {k.lower(): (v or w) for k, v, w in re.findall(
            r"""(\w[\w-]*)\s*=\s*(?:"([^"]*)"|'([^']*)')""", tag)}
        if attrs.get("name", "").lower() == "robots" and \
                "noindex" in attrs.get("content", "").lower():
            return True
    return False


def _robots_parser_selftest():
    """Durable parser asserts (fix4 #8): both quote styles,
    meta-only (body text / description never counts)."""
    assert robots_noindex("<meta name='robots' content='noindex'>")
    assert robots_noindex('<meta name="robots" content="noindex, nofollow">')
    assert robots_noindex('<META NAME="ROBOTS" CONTENT="NOINDEX">')
    assert not robots_noindex('<p>noindex</p>')
    assert not robots_noindex(
        '<meta name="description" content="noindex">')
    assert not robots_noindex('<meta name="robots" content="index">')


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


def http_jar(method, path, jar, body=None, headers=None):
    data = json.dumps(body).encode() if body is not None else None
    req = urllib.request.Request(BASE + path, data=data, method=method)
    req.add_header("Origin", BASE)
    if data is not None:
        req.add_header("Content-Type", "application/json")
    if jar:
        req.add_header("Cookie", "; ".join(f"{k}={v}" for k, v in jar.items()))
    for k, v in (headers or {}).items():
        req.add_header(k, v)
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            status, text, hdrs = resp.status, resp.read().decode("utf-8", "replace"), resp.headers
    except urllib.error.HTTPError as e:
        status, text, hdrs = e.code, e.read().decode("utf-8", "replace"), e.headers
    for raw in hdrs.get_all("Set-Cookie") or []:
        pair = raw.split(";", 1)[0]
        if "=" in pair:
            k, v = pair.split("=", 1)
            if v:
                jar[k.strip()] = v.strip()
    return status, text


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
$cat = wp_insert_term('دسته پروب', 'product_cat', ['slug' => 'probe6-cat']);
$cat_id = is_array($cat) ? (int) $cat['term_id'] : 0;
wp_set_object_terms($normal, [$cat_id], 'product_cat');
wp_set_object_terms($inquiry, [$cat_id], 'product_cat');
$variable = $mk('محصول متغیر استعلامی پروب ۶', 'probe6-variable', 'variable');
update_post_meta($variable, '_jaam_price_mode', 'inquiry');
$variation = wp_insert_post([
    'post_type' => 'product_variation', 'post_status' => 'publish',
    'post_title' => 'واریانت پروب', 'post_parent' => $variable,
]);
update_post_meta($variation, '_regular_price', '987654321');
update_post_meta($variation, '_price', '987654321');
update_post_meta($variation, '_stock_status', 'instock');
$grouped = $mk('محصول گروهی پروب ۶', 'probe6-grouped', 'grouped');
update_post_meta($grouped, '_children', [$normal, $inquiry]);
foreach ([$normal, $inquiry, $grouped, $variable] as $pid) {
    do_action('save_post_product', $pid);
    if (function_exists('wc_delete_product_transients')) {
        wc_delete_product_transients($pid);
    }
}
// Real shipping zone so quote methods>0 (fix1 #19).
$zone = new WC_Shipping_Zone();
$zone->set_zone_name('پروب ایران');
$zone->add_location('IR', 'country');
$zone->save();
$instance = $zone->add_shipping_method('flat_rate');
update_option('woocommerce_flat_rate_' . $instance . '_settings', [
    'title' => 'پست پروب', 'tax_status' => 'none', 'cost' => '50000',
]);
// One-time coupon for guest-mobile count check.
$coupon = new WC_Coupon();
$coupon->set_code('probe6once');
$coupon->set_discount_type('fixed_cart');
$coupon->set_amount(1000);
$coupon->set_usage_limit_per_user(1);
$coupon->save();
$opts = \JaamStoreCore\Options\OptionsStore::make();
$opts->save_tab('orders', [
    'notification_recipients' => [['email' => 'probe-seller@example.test']],
], $opts->revision_token(), 1);
global $wpdb;
$hpos_tables = (int) $wpdb->get_var($wpdb->prepare(
    'SELECT COUNT(*) FROM information_schema.TABLES'
    . ' WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s',
    $wpdb->prefix . 'wc_orders'));
$system = \JaamStoreCore\Support\SystemTools::runSystemPages();
flush_rewrite_rules(false);
echo json_encode([
    'normal_id' => $normal, 'inquiry_id' => $inquiry,
    'grouped_id' => $grouped,
    'system_ok' => is_array($system) ? !empty($system['ok']) : true,
    'coupon_id' => (int) $coupon->get_id(),
    'variable_id' => $variable, 'variation_id' => (int) $variation,
    'hpos_tables' => $hpos_tables,
    'hpos' => get_option('woocommerce_custom_orders_table_enabled'),
    'system_detail' => is_array($system)
        ? (string) ($system['message'] ?? '') : (string) $system,
], JSON_UNESCAPED_UNICODE) . "\n";
"""


def main():
    _robots_parser_selftest()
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
        # Mail capture (fix1 #19): mu-plugin logs wp_mail to an
        # option; removed in finally, DB restore drops option.
        mu_dir = WP_TEST / "wordpress/wp-content/mu-plugins"
        mu_dir.mkdir(exist_ok=True)
        (mu_dir / "jaam-probe-mail.php").write_text(
            "<?php add_filter('pre_wp_mail', static function ($pre, $atts) {"
            " $log = get_option('jaam_probe_mail', []);"
            " $log[] = [$atts['to'] ?? '', $atts['subject'] ?? ''];"
            " update_option('jaam_probe_mail', $log, false);"
            " return true; }, 10, 2);")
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
              and len(quote.get("methods") or []) > 0
              and leak_free(text),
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
            "note": "", "email": "probe-customer@example.test", "coupon": "probe6once",
            "shipping_method": method, "terms_accepted": True,
            "honeypot": "", "form_token": form_token,
        }
        key = str(uuid.uuid4())
        mail_before = int(wp("eval",
            "echo count((array) get_option('jaam_probe_mail', []));"
        ).stdout.strip() or 0)
        status, text, _ = http("POST", f"{rest}/orders", body,
                               {**auth, "Idempotency-Key": key})
        order = jload(text).get("data") or {}
        code = order.get("code") or ""
        check("order-mode1-created", status in (200, 201)
              and code.startswith("JM") and leak_free(text),
              f"status={status} body={text[:600]}")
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
                   " 'billing_phone' => '" + mobile + "', 'orderby' => 'date', 'order' => 'DESC',"
                   " 'return' => 'ids']));").stdout.strip()
        check("order-single-row", count == "1", f"orders={count}")

        # Trace: correct pair answers; wrong pair uniform 404;
        # GET on trace route is not a trace read.
        status, text, _ = http("POST", f"{rest}/orders/trace",
                               {"code": code, "mobile": mobile}, auth)
        trace = jload(text).get("data") or {}
        check("trace-post-ok", status == 200
              and bool(trace.get("status_label")) and leak_free(text),
              f"status={status} body={text[:160]}")
        status_wrong, text_wrong, _ = http(
            "POST", f"{rest}/orders/trace",
            {"code": code, "mobile": "09120000000"}, auth)
        status_bad, text_bad, _ = http(
            "POST", f"{rest}/orders/trace",
            {"code": "JM-000000", "mobile": mobile}, auth)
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
        # Dotted mobile (fix3 #6): Woo-allowed separators keep
        # identity — trace answers and the mode-2 coupon guard
        # sees the prior use under a fresh email.
        dotted = mobile[:4] + "." + mobile[4:7] + "." + mobile[7:]
        status_d, _td, _hd = http(
            "POST", f"{rest}/orders/trace",
            {"code": code, "mobile": dotted}, auth)
        coupon_dotted = wp("eval",
            "global $wpdb; $c = new WC_Coupon('probe6once');"
            " echo \\JaamStoreCore\\Orders\\CouponUsageGuard"
            "::usageExceeded($wpdb, $c, 0, '" + dotted + "',"
            " 'fresh-dotted@example.test') ? '1' : '0';"
        ).stdout.strip()
        check("dotted-mobile-trace-and-coupon-identity",
              status_d == 200 and coupon_dotted == "1",
              f"trace={status_d} coupon_exceeded={coupon_dotted}")
        # Mid-plus mobile (fix4 #1): Woo allows '+' anywhere;
        # trace answers and mode-2 coupon guard sees prior use
        # under a fresh email; legacy form is in mobileForms.
        plus = mobile[:4] + "+" + mobile[4:]
        status_p, _tp, _hp = http(
            "POST", f"{rest}/orders/trace",
            {"code": code, "mobile": plus}, auth)
        coupon_plus = wp("eval",
            "global $wpdb; $c = new WC_Coupon('probe6once');"
            " echo \\JaamStoreCore\\Orders\\CouponUsageGuard"
            "::usageExceeded($wpdb, $c, 0, '" + plus + "',"
            " 'fresh-plus@example.test') ? '1' : '0';"
            " echo ':' . (in_array('" + plus + "',"
            " \\JaamStoreCore\\Orders\\CouponUsageGuard"
            "::mobileForms('" + mobile + "'), true) ? '1' : '0');"
        ).stdout.strip()
        check("mid-plus-mobile-trace-and-coupon-identity",
              status_p == 200 and coupon_plus == "1:1",
              f"trace={status_p} coupon_exceeded/forms={coupon_plus}")
        # Session-create cap: cookieless invalid orders mint
        # no jaam_sessions rows (fix1 #8).
        def session_count():
            return int(wp("eval",
                "global $wpdb; echo (int) $wpdb->get_var("
                "'SELECT COUNT(*) FROM ' . $wpdb->prefix"
                " . 'jaam_sessions');").stdout.strip() or 0)
        before_sessions = session_count()
        for _i in range(5):
            http("POST", f"{rest}/orders", {"name": ""},
                 {**auth, "Idempotency-Key": str(uuid.uuid4())},
                 cookies=False)
        check("invalid-orders-mint-no-session",
              session_count() == before_sessions,
              f"before={before_sessions} after={session_count()}")
        # Parallel same-key cart/add: exactly one effect.
        status, text, _ = http("GET", f"{rest}/state")
        cart_before = (jload(text).get("data") or {}).get(
            "cart", {}).get("count", 0)
        burst_key = str(uuid.uuid4())
        burst = []
        def burst_add():
            burst.append(http(
                "POST", f"{rest}/cart/add",
                {"product_id": normal, "quantity": 1},
                {**auth, "Idempotency-Key": burst_key})[0])
        threads = [threading.Thread(target=burst_add)
                   for _i in range(6)]
        for t in threads:
            t.start()
        for t in threads:
            t.join()
        status, text, _ = http("GET", f"{rest}/state")
        cart_after = (jload(text).get("data") or {}).get(
            "cart", {}).get("count", 0)
        check("parallel-claim-one-effect",
              cart_after == cart_before + 1
              and all(s in (200, 409) for s in burst),
              f"before={cart_before} after={cart_after} {burst}")
        # Email end-to-end: seller mail captured for the order
        # (recipients may be empty in fixture; then claim row
        # must be failed/no_recipients, never silent).
        # Order-scoped mail (fix4 #8): only entries captured
        # since this order was placed, never the global log.
        mail_log = wp("eval",
            "echo json_encode(array_slice((array) "
            "get_option('jaam_probe_mail', []), "
            + str(mail_before) + "));"
        ).stdout.strip()
        # Order-scoped claims (fix3 #13): this order's seller
        # AND customer claim rows, never the latest row.
        claim_state = wp("eval",
            "global $wpdb; $ids = wc_get_orders(['limit' => 1,"
            " 'billing_phone' => '" + mobile + "', 'orderby' => 'date', 'order' => 'DESC',"
            " 'return' => 'ids']); $oid = $ids ? (int) $ids[0] : 0;"
            " $rows = $wpdb->get_results($wpdb->prepare("
            "'SELECT channel, status FROM ' . $wpdb->prefix"
            " . 'jaam_notification_claims WHERE order_id = %d',"
            " $oid), ARRAY_A); $out = [];"
            " foreach ((array) $rows as $r) {"
            " $out[$r['channel']] = $r['status']; }"
            " echo $oid . ':' . ($out['seller_email'] ?? 'none')"
            " . ':' . ($out['customer_email'] ?? 'none');"
        ).stdout.strip()
        # pre_wp_mail capture proves wp_mail invocation + claim,
        # NOT SMTP delivery (fix2 #20: claim wording honest).
        # Both seller AND customer recipients asserted.
        _coid, _seller_claim, _customer_claim = (
            claim_state.split(":") + ["0", "none", "none"])[:3]
        check("email-captured-seller-and-customer",
              "probe-seller@example.test" in mail_log
              and "probe-customer@example.test" in mail_log
              and int(_coid) > 0 and _seller_claim == "sent"
              and _customer_claim == "sent",
              f"mail={mail_log[:200]} claim={claim_state}")
        # HPOS storage reported; guest coupon count runs on
        # whichever storage is active (run probe in both).
        guest_count = wp("eval",
            "global $wpdb; echo \\JaamStoreCore\\Orders\\"
            "CouponUsageGuard::countGuestUsage($wpdb, 'probe6once',"
            " 'mobile:' . '" + mobile + "',"
            " 'yes' === get_option("
            "'woocommerce_custom_orders_table_enabled'), 1);"
        ).stdout.strip()
        check("coupon-guest-count-storage",
              guest_count == "1",
              f"hpos={fx.get('hpos')} count={guest_count}")

        # Guest badge rendered hidden + noindex state pages.
        status, home_html, _ = http("GET", "/", cookies=False)
        check("guest-badge-rendered",
              status == 200 and 'data-jaam-badge="wishlist"' in home_html
              and 'data-jaam-badge="cart"' in home_html,
              f"status={status}")
        noindex = {}
        for slug in ["compare", "wishlist", "tracing", "cart", "checkout", "my-account"]:
            st, html, _ = http("GET", f"/{slug}/", cookies=False)
            # 200 + noindex only (fix2 #20): a 302 proves
            # nothing about the destination's robots meta.
            noindex[slug] = st == 200 and robots_noindex(html)
        check("state-pages-noindex", all(noindex.values()), str(noindex))
        # Woo JS on the orders route, reported separately per
        # README §7 (fix2 #10/#20): script tags on cart +
        # checkout, classified woo/theme/jquery/other, gzip-9
        # of the local file each src maps to. Report, no cap.
        import gzip as _gzip
        woo_report = {}
        for slug in ["cart", "checkout"]:
            st, html, _ = http("GET", f"/{slug}/", cookies=False)
            srcs = re.findall(r'<script[^>]+src="([^"]+)"', html)
            buckets = {"woo": 0, "theme": 0, "jquery": 0, "other": 0}
            names = []
            for src in srcs:
                path = urllib.parse.urlparse(src).path
                local = WP_TEST / "wordpress" / path.lstrip("/")
                size = 0
                if local.is_file():
                    size = len(_gzip.compress(
                        local.read_bytes(), compresslevel=9))
                if "/plugins/woocommerce/" in path:
                    buckets["woo"] += size
                    names.append(path.rsplit("/", 1)[-1])
                elif "/themes/jaamstore/" in path:
                    buckets["theme"] += size
                elif "jquery" in path:
                    buckets["jquery"] += size
                    names.append(path.rsplit("/", 1)[-1])
                else:
                    buckets["other"] += size
            woo_report[slug] = (st, buckets, names)
        check("woo-js-orders-route-report",
              all(v[0] == 200 for v in woo_report.values()),
              str(woo_report))
        # Sentinel on every surface: catalog DTO (inquiry +
        # variation), product pages, compare board slug wiring.
        status, text, _ = http(
            "GET", f"{rest}/catalog?context=catalog&ids="
            f"{normal},{inquiry},{fx['variable_id']}", cookies=False)
        check("sentinel-catalog-dto", status == 200 and leak_free(text),
              f"status={status}")
        for name, path in [("sentinel-product-page", "/product/probe6-inquiry/"),
                           ("sentinel-variable-page", "/product/probe6-variable/")]:
            st, html, _ = http("GET", path, cookies=False)
            check(name, st == 200 and leak_free(html), f"status={st}")
        status, compare_html, _ = http(
            "GET", f"/compare/?ids={normal},{inquiry}", cookies=False)
        check("compare-category-slug-wired",
              'data-category-slug="probe6-cat"' in compare_html,
              f"status={status}")
        status, text, _ = http(
            "POST", f"{rest}/cart/add",
            {"product_id": fx["variable_id"],
             "variation_id": fx["variation_id"], "quantity": 1},
            {**auth, "Idempotency-Key": str(uuid.uuid4())})
        check("cart-reject-inquiry-variation",
              status >= 400 and leak_free(text), f"status={status}")
        status, text, _ = http("GET", f"{rest}/state")
        cart_now = (jload(text).get("data") or {}).get("cart") or {}
        check("cart-totals-no-sentinel",
              leak_free(text)
              and cart_now.get("total_toman", 0) < 100000000,
              f"total={cart_now.get('total_toman')}")
        # Trace gate: no nonce / bad Origin rejected, recovery
        # via fresh /state nonce then trace succeeds. Rate rows
        # cleared first (fix4: dotted+mid-plus traces consumed
        # the trace budget; gate recovery is not a rate check).
        wp("eval", "global $wpdb; $wpdb->query('DELETE FROM '"
           " . $wpdb->prefix . 'jaam_rate_limits');")
        status, text, _ = http("POST", f"{rest}/orders/trace",
                               {"code": code, "mobile": mobile}, {})
        gate1 = status == 403
        req = urllib.request.Request(
            BASE + f"{rest}/orders/trace",
            data=json.dumps({"code": code, "mobile": mobile}).encode(),
            method="POST")
        req.add_header("Origin", "https://evil.example")
        req.add_header("Content-Type", "application/json")
        req.add_header("X-WP-Nonce", nonce)
        try:
            with urllib.request.urlopen(req, timeout=30) as resp:
                gate2_status = resp.status
        except urllib.error.HTTPError as e:
            gate2_status = e.code
        status, text, _ = http("GET", f"{rest}/state")
        fresh_nonce = (jload(text).get("data") or {}).get("nonce") or nonce
        status, text, _ = http("POST", f"{rest}/orders/trace",
                               {"code": code, "mobile": mobile},
                               {"X-WP-Nonce": fresh_nonce})
        check("trace-nonce-origin-gate-recovery",
              gate1 and gate2_status == 403 and status == 200,
              f"nononce={gate1} badorigin={gate2_status} recovered={status}")
        auth = {"X-WP-Nonce": fresh_nonce}
        nonce = fresh_nonce
        # CAS burst: parallel wishlist toggles; final state
        # must match toggle parity of the 200s (fix2 #20 —
        # six 4xx used to pass).
        status, text, _ = http("GET", f"{rest}/state")
        wish_before = normal in ((jload(text).get("data") or {})
                                 .get("wishlist_ids") or [])
        cas = []
        def cas_toggle():
            cas.append(http("POST", f"{rest}/state/wishlist/toggle",
                            {"product_id": normal}, auth)[0])
        threads = [threading.Thread(target=cas_toggle) for _ in range(6)]
        for t in threads: t.start()
        for t in threads: t.join()
        status, text, _ = http("GET", f"{rest}/state")
        wish_after = normal in ((jload(text).get("data") or {})
                                .get("wishlist_ids") or [])
        successes = sum(1 for st in cas if st == 200)
        check("parallel-cas-toggle",
              all(st in (200, 409) for st in cas) and successes >= 1
              and status == 200
              and wish_after == (wish_before != (successes % 2 == 1)),
              f"statuses={cas} before={wish_before} after={wish_after}")
        # Coupon lock burst: 4 fresh sessions, same guest
        # mobile + one-time coupon, different keys -> one win.
        def fresh_session_order(mobile_x, coupon_x, key_x=None):
            jar = {}
            st, tx = http_jar("GET", f"{rest}/state", jar)
            n = (jload(tx).get("data") or {}).get("nonce") or ""
            h = {"X-WP-Nonce": n}
            http_jar("POST", f"{rest}/cart/add", jar,
                     {"product_id": normal, "quantity": 1},
                     {**h, "Idempotency-Key": str(uuid.uuid4())})
            st, html = http_jar("GET", "/checkout/", jar)
            tm = re.search(r'name="form_token"\s+value="([^"]+)"', html)
            pm = re.search(r'name="province"[^>]*>.*?<option value="([^"]+)"',
                           html, re.S)
            return jar, h, (tm.group(1) if tm else ""), (pm.group(1) if pm else "")
        def order_body(mobile_x, coupon_x, token_x, province_x):
            return {"name": "کاربر پروب", "mobile": mobile_x,
                    "province": province_x, "city": "اصفهان",
                    "postcode": "1234567890", "address": "خیابان پروب",
                    "note": "", "email": "", "coupon": coupon_x,
                    "shipping_method": method, "terms_accepted": True,
                    "honeypot": "", "form_token": token_x}
        def clear_rate():
            wp("eval", "global $wpdb; $wpdb->query('DELETE FROM '"
               " . $wpdb->prefix . 'jaam_rate_limits');")
        clear_rate()
        mobile2 = "0913" + str(int(time.time()) % 10000000).zfill(7)
        # 3 sessions: mobile rate cap is 3/hour, a 4th loser
        # would be 429 rate-limit, not coupon rejection
        # (fix2 #20).
        sessions = [fresh_session_order(mobile2, "probe6once")
                    for _ in range(3)]
        time.sleep(3.2)
        coupon_results = []
        def coupon_order(sess):
            jar, h, token_x, province_x = sess
            coupon_results.append(http_jar(
                "POST", f"{rest}/orders", jar,
                order_body(mobile2, "probe6once", token_x, province_x),
                {**h, "Idempotency-Key": str(uuid.uuid4())}))
        threads = [threading.Thread(target=coupon_order, args=(s,))
                   for s in sessions]
        for t in threads: t.start()
        for t in threads: t.join()
        wins = sum(1 for st, _tx in coupon_results if st in (200, 201))
        losers = [(st, tx) for st, tx in coupon_results
                  if st not in (200, 201)]
        losers_real = all(
            st == 422
            and (jload(tx).get("error") or {}).get("code") == "coupon_invalid"
            for st, tx in losers) and len(losers) == 2
        guest2 = wp("eval",
            "global $wpdb; echo \\JaamStoreCore\\Orders\\"
            "CouponUsageGuard::countGuestUsage($wpdb, 'probe6once',"
            " 'mobile:' . '" + mobile2 + "',"
            " 'yes' === get_option("
            "'woocommerce_custom_orders_table_enabled'), 1);"
        ).stdout.strip()
        check("parallel-coupon-lock-one-win",
              wins == 1 and guest2 == "1" and losers_real,
              f"statuses={[st for st, _ in coupon_results]} "
              f"losers_real={losers_real} count={guest2}")
        # Same-key order burst: one row, one reservation.
        clear_rate()
        mobile3 = "0914" + str(int(time.time()) % 10000000).zfill(7)
        jar, h, token_x, province_x = fresh_session_order(mobile3, "")
        time.sleep(3.2)
        same_key = str(uuid.uuid4())
        order_results = []
        def same_order():
            order_results.append(http_jar(
                "POST", f"{rest}/orders", jar,
                order_body(mobile3, "", token_x, province_x),
                {**h, "Idempotency-Key": same_key})[0])
        threads = [threading.Thread(target=same_order) for _ in range(6)]
        for t in threads: t.start()
        for t in threads: t.join()
        rows3 = wp("eval",
            "echo count(wc_get_orders(['limit' => -1,"
            " 'billing_phone' => '" + mobile3 + "',"
            " 'return' => 'ids']));").stdout.strip()
        # Reservation scoped to THIS order (fix2 #20): the
        # product-wide count was satisfied by earlier orders.
        reserved = wp("eval",
            "global $wpdb; $ids = wc_get_orders(['limit' => 1,"
            " 'billing_phone' => '" + mobile3 + "', 'orderby' => 'date', 'order' => 'DESC', 'return' => 'ids']);"
            " $oid = $ids ? (int) $ids[0] : 0;"
            " echo $oid . ':' . (int) $wpdb->get_var($wpdb->prepare("
            "'SELECT COUNT(*) FROM ' . $wpdb->prefix"
            " . 'wc_reserved_stock WHERE order_id = %d"
            " AND product_id = %d', $oid, " + str(normal) + "));"
        ).stdout.strip()
        reserved_count = int(reserved.split(":")[-1] or 0) \
            if ":" in reserved else 0
        check("parallel-order-claim-reservation",
              rows3 == "1" and all(s < 500 for s in order_results)
              and reserved_count == 1,
              f"rows={rows3} statuses={order_results} "
              f"order_reserved={reserved}")
        # HPOS both storages: flip authoritative storage,
        # create + trace an order there, count coupon there.
        if fx.get("hpos_tables"):
            flipped = "no" if fx.get("hpos") == "yes" else "yes"
            wp("eval",
               "update_option('woocommerce_custom_orders_table_data_sync_enabled', 'yes');"
               "$sync = wc_get_container()->get(\\Automattic\\WooCommerce\\Internal\\DataStores\\Orders\\DataSynchronizer::class);"
               "for ($i = 0; $i < 30 && $sync->has_orders_pending_sync(); $i++) {"
               " $batch = $sync->get_next_batch_to_process(50);"
               " if (!$batch) break; $sync->process_batch($batch); }"
               "echo $sync->get_current_orders_pending_sync_count();")
            clear_rate()
            wp("eval",
               "update_option('woocommerce_custom_orders_table_enabled', '"
               + flipped + "');"
               "update_option('woocommerce_custom_orders_table_data_sync_enabled', 'yes');")
            mobile4 = "0915" + str(int(time.time()) % 10000000).zfill(7)
            jar, h, token_x, province_x = fresh_session_order(mobile4, "")
            time.sleep(3.2)
            st, tx = http_jar(
                "POST", f"{rest}/orders", jar,
                order_body(mobile4, "", token_x, province_x),
                {**h, "Idempotency-Key": str(uuid.uuid4())})
            code4 = (jload(tx).get("data") or {}).get("code") or ""
            st2, tx2 = http_jar("POST", f"{rest}/orders/trace", jar,
                                {"code": code4, "mobile": mobile4}, h)
            # Authoritative row lives in the flipped storage
            # and coupon counting works there (fix2 #20).
            storage_probe = wp("eval",
                "global $wpdb; $ids = wc_get_orders(['limit' => 1,"
                " 'billing_phone' => '" + mobile4 + "', 'orderby' => 'date', 'order' => 'DESC',"
                " 'return' => 'ids']); $oid = $ids ? (int) $ids[0] : 0;"
                " $posts = (int) $wpdb->get_var($wpdb->prepare("
                "'SELECT COUNT(*) FROM ' . $wpdb->posts"
                " . ' WHERE ID = %d AND post_type = %s',"
                " $oid, 'shop_order'));"
                " $hpos_rows = (int) $wpdb->get_var($wpdb->prepare("
                "'SELECT COUNT(*) FROM ' . $wpdb->prefix"
                " . 'wc_orders WHERE id = %d', $oid));"
                " $coupon = \\JaamStoreCore\\Orders\\CouponUsageGuard"
                "::countGuestUsage($wpdb, 'probe6once',"
                " 'mobile:' . '" + mobile + "',"
                " 'yes' === get_option("
                "'woocommerce_custom_orders_table_enabled'), 1);"
                " echo $oid . ':' . $posts . ':' . $hpos_rows"
                " . ':' . $coupon"
                " . ':' . get_option("
                "'woocommerce_custom_orders_table_enabled');"
                ).stdout.strip()
            (_oid, posts_row, hpos_row, coupon_flipped,
             option_flipped) = (
                storage_probe.split(":")
                + ["0", "0", "0", "0", ""])[:5]
            row_ok = (int(posts_row) >= 1 if flipped == "no"
                      else int(hpos_row) >= 1)
            # Assert the option actually flipped (fix3 #13):
            # with sync on both rows exist either way, so a
            # silently failed flip must not pass.
            check("hpos-both-storages",
                  st in (200, 201) and code4.startswith("JM")
                  and st2 == 200 and row_ok
                  and option_flipped == flipped
                  and coupon_flipped == "1",
                  f"from={fx.get('hpos')} to={flipped} order={st} "
                  f"trace={st2} storage={storage_probe}")
        else:
            log("CARRY hpos-both-storages: wc_orders table absent "
                "in test env, switch impossible")
        # T20 live registration (fix2 #20): fresh vs existing
        # email get the same status + uniform message, no
        # auto-login cookie either way.
        wp("eval", "update_option('users_can_register', 1);"
           "delete_option('jaam_probe_mail');")
        clear_rate()
        admin_email = wp("eval",
            "echo get_option('admin_email');").stdout.strip()
        def register(email):
            data = urllib.parse.urlencode({
                "user_login": email.split("@")[0],
                "user_email": email,
                "wp-submit": "Register",
            }).encode()
            req = urllib.request.Request(
                BASE + "/wp-login.php?action=register", data=data,
                method="POST")
            req.add_header("Content-Type",
                           "application/x-www-form-urlencoded")
            try:
                with urllib.request.urlopen(req, timeout=30) as resp:
                    return resp.status, resp.read().decode(
                        "utf-8", "replace"), resp.headers
            except urllib.error.HTTPError as e:
                return e.code, e.read().decode("utf-8", "replace"), e.headers
        fresh_email = f"probe-reg-{int(time.time())}@example.test"
        st_fresh, html_fresh, hdrs_fresh = register(fresh_email)
        st_exist, html_exist, hdrs_exist = register(admin_email)
        uniform = "اگر حسابی با این ایمیل نباشد"
        def no_auth_cookie(hdrs):
            cookies = "; ".join(hdrs.get_all("Set-Cookie") or [])
            return "wordpress_logged_in" not in cookies
        check("t20-registration-uniform-live",
              st_fresh == st_exist and uniform in html_fresh
              and uniform in html_exist
              and no_auth_cookie(hdrs_fresh)
              and no_auth_cookie(hdrs_exist),
              f"fresh={st_fresh} existing={st_exist}")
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
            (WP_TEST / "wordpress/wp-content/mu-plugins"
             / "jaam-probe-mail.php").unlink(missing_ok=True)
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
