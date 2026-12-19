#!/usr/bin/env python3
"""Phase 5 integration E live probe.

Serial protocol: atomic marker /tmp/jaam-live-owner, DB backup,
theme/core symlinks swapped to this repo, fixture (index drain,
inquiry product with a stored sentinel price, home rail/brand
options, system daily-price page), named checks on home / shop /
single / daily-price with zero inquiry-price leakage, FULL restore
(DB + symlinks + restart) with home-200 / 6-products verification.
Exit non-zero on any failure.
"""
import json
import os
import re
import subprocess
import sys
import tempfile
import urllib.error
import urllib.request
from pathlib import Path

REPO = Path(__file__).resolve().parents[2]
WP_TEST = Path(os.environ.get(
    "JAAM_WP_TEST", Path.home() / "workspace/wordpress-test"))
BASE = os.environ.get("JAAM_LIVE_BASE", "http://127.0.0.1:8080").rstrip("/")
MARKER = Path("/tmp/jaam-live-owner")
BACKUP = WP_TEST / "jaam-phase5e-backup.sql"
OUTPUT = REPO / "plan/phase5-execution/E-live-probe.txt"
PHP = WP_TEST / "runtime/php/php"
SENTINEL = "987654321"
LEAKS = [SENTINEL, "987,654,321", "۹۸۷٬۶۵۴٬۳۲۱", "۹۸۷۶۵۴۳۲۱"]
LINES, RESULTS = [], []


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


def http(path, follow=True):
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    opener = urllib.request.build_opener() if follow else \
        urllib.request.build_opener(NoRedirect)
    try:
        with opener.open(BASE + path, timeout=30) as resp:
            return resp.status, resp.read().decode("utf-8", "replace"), \
                resp.headers
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace"), e.headers


def env_file():
    out = {}
    for line in (WP_TEST / ".env").read_text().splitlines():
        if "=" in line:
            k, v = line.split("=", 1)
            out[k.strip()] = v.strip()
    return out


def leak_free(html):
    return not any(s in html for s in LEAKS)


FIXTURE_PHP = r"""
global $wpdb;
$p = $wpdb->prefix;
wp_set_current_user(1);
$drain = static function () use ($wpdb) {
    for ($i = 0; $i < 60; $i++) {
        do_action('jaam_catalog_index_single');
        do_action('jaam_catalog_backfill');
        $raw = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options}"
            . " WHERE BINARY option_name = %s",
            'jaam_catalog_backfill_state'));
        $state = null === $raw ? [] : @unserialize($raw,
            ['allowed_classes' => false]);
        if (is_array($state) && !empty($state['finished'])) break;
        usleep(200000);
    }
};
$drain();
$normal = get_posts(['post_type' => 'product',
    'post_status' => 'publish', 'posts_per_page' => 1,
    'orderby' => 'ID', 'order' => 'ASC'])[0] ?? null;
// Inquiry product with a stored sentinel price (leak canary).
$inqId = wp_insert_post([
    'post_type' => 'product', 'post_status' => 'publish',
    'post_title' => 'محصول استعلامی پروب',
    'post_name' => 'probe-inquiry',
]);
update_post_meta($inqId, '_regular_price', '987654321');
update_post_meta($inqId, '_price', '987654321');
update_post_meta($inqId, '_stock_status', 'instock');
update_post_meta($inqId, '_jaam_price_mode', 'inquiry');
update_post_meta($inqId, '_visibility', 'visible');
wp_set_object_terms($inqId, 'simple', 'product_type');
if ($normal) {
    $terms = wp_get_object_terms($normal->ID, 'product_cat',
        ['fields' => 'ids']);
    if ($terms && !is_wp_error($terms)) {
        wp_set_object_terms($inqId, $terms, 'product_cat');
    }
}
do_action('save_post_product', (int) $inqId);
$svc = \JaamStoreCore\Catalog\CatalogWiring::service();
$svc?->scheduleSingle((int) $inqId);
$pendingSummary = $svc?->runPendingSingles();
$writerResult = $svc?->writer()->indexProduct((int) $inqId, $svc->config());
$rowAfterWriter = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$p}jaam_catalog_index WHERE product_id = %d",
    $inqId));
$brand = (string) $wpdb->get_var(
    "SELECT brand_key FROM {$p}jaam_catalog_index"
    . " WHERE brand_key IS NOT NULL AND brand_key <> ''"
    . " AND visibility IN ('visible','catalog') LIMIT 1");
// Home rail (manual: inquiry + normal) + brand tile via the real
// options store (same path as the classic panel).
$store = \JaamStoreCore\Options\OptionsStore::make();
$meta = $store->get_with_meta();
$values = $meta['values'];
$values['home_rails'] = [[
    'title' => 'ریل پروب', 'mode' => 'manual', 'category_id' => 0,
    'product_ids' => [['product_id' => (int) $inqId],
        ['product_id' => $normal ? (int) $normal->ID : 0]],
]];
$values['brand_items'] = $brand !== ''
    ? [['brand_key' => $brand, 'name' => '', 'url' => '',
        'image' => ['id' => 0, 'url' => '']]] : [];
$save = $store->save_tab('home', $values,
    (string) ($meta['revision_token'] ?? ''), 1,
    ['can_manage_options' => true]);
$rowAfterSave = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$p}jaam_catalog_index WHERE product_id = %d",
    $inqId));
// System daily-price page through the real system tool.
$system = \JaamStoreCore\Support\SystemTools::runSystemPages();
$rowAfterSystem = $wpdb->get_var($wpdb->prepare(
    "SELECT COUNT(*) FROM {$p}jaam_catalog_index WHERE product_id = %d",
    $inqId));
flush_rewrite_rules(false);
echo json_encode([
    'inquiry_id' => (int) $inqId,
    'inquiry_path' => wp_parse_url(get_permalink($inqId), PHP_URL_PATH),
    'normal_id' => $normal ? (int) $normal->ID : 0,
    'normal_path' => $normal
        ? wp_parse_url(get_permalink($normal->ID), PHP_URL_PATH) : '',
    'brand' => $brand,
    'inquiry_index' => $wpdb->get_row($wpdb->prepare(
        "SELECT product_id, visibility, stock_status FROM {$p}jaam_catalog_index"
        . " WHERE product_id = %d", $inqId), ARRAY_A),
    'save_ok' => !empty($save['ok']),
    'save_detail' => $save['ok'] ?? false ? 'ok'
        : json_encode($save, JSON_UNESCAPED_UNICODE),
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
    os.write(fd, f"phase5-e pid={os.getpid()}\n".encode())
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
        # Index singles enqueue on shutdown of the fixture process;
        # drain them in a second process (the AS handler path).
        wp("eval", "do_action('jaam_catalog_index_single', 0);")
        log(f"fixture {json.dumps(fx, ensure_ascii=False)}")
        check("fixture-options-save", fx["save_ok"], fx["save_detail"][:200])
        check("fixture-daily-system-page", fx["system_ok"],
              fx["system_detail"][:200])

        # --- Home: rail card B + brand tile + route assets. ---
        status, home, _ = http("/")
        check("home-200-card-rail", status == 200
              and "product-card" in home
              and f'data-product-id="{fx["inquiry_id"]}"' in home,
              f"status={status}")
        check("home-brand-tile-link", fx["brand"] != ""
              and f"?brand={fx['brand']}" in home, f"brand={fx['brand']}")
        check("home-route-js", "product-card.js" in home
              and "sliders.js" in home and 'type="module"' in home)
        check("home-inquiry-label-no-leak", "استعلام" in home
              and leak_free(home))

        # --- Shop: archive card B + parity + leak. ---
        status, shop, _ = http("/shop/")
        check("shop-200-archive-card", status == 200
              and "data-jaam-archive" in shop
              and "product-card" in shop
              and shop.count("<h1") == 1, f"status={status}")
        check("shop-route-js", "archive-filters.js" in shop
              and "product-card.js" in shop)
        server_ids = re.findall(r'data-product-id="(\d+)"', shop)
        status, rest, _ = http(
            "/wp-json/jaamstore/v1/catalog?context=catalog")
        rest_ids, inquiry_price = [], "missing"
        try:
            items = json.loads(rest)["data"]["items"]
            rest_ids = [str(i["id"]) for i in items]
            for i in items:
                if str(i["id"]) == str(fx["inquiry_id"]):
                    inquiry_price = (i.get("price") or {}).get("price_toman")
        except Exception:
            pass
        check("parity-server-rest-ids", status == 200
              and server_ids == rest_ids and server_ids,
              f"server={server_ids} rest={rest_ids}")
        # The test index carries stale rows (759) crowding the
        # popularity page; the inquiry facet is the honest route
        # to the inquiry item in archive + REST.
        status, rest_inq, _ = http(
            "/wp-json/jaamstore/v1/catalog?context=catalog&inquiry=1")
        try:
            for i in json.loads(rest_inq)["data"]["items"]:
                if str(i["id"]) == str(fx["inquiry_id"]):
                    inquiry_price = (i.get("price") or {}).get("price_toman")
        except Exception:
            pass
        check("rest-inquiry-price-null", status == 200
              and inquiry_price is None,
              f"price_toman={inquiry_price!r}")
        status, shop_inq, _ = http("/shop/?inquiry=1")
        check("shop-inquiry-card-no-leak", status == 200
              and f'data-product-id="{fx["inquiry_id"]}"' in shop_inq
              and leak_free(shop_inq) and leak_free(rest)
              and leak_free(rest_inq))

        # --- Single (normal): buy box + related card B + assets. ---
        status, single, _ = http(fx["normal_path"])
        check("single-200-buy-box", status == 200
              and "data-jaam-buy" in single, f"status={status}")
        check("single-related-card-b", "product-card" in single)
        check("single-route-js", "variation-picker.js" in single
              and "gallery.js" in single and "sticky-buy.js" in single)

        # --- Single (inquiry): label, no buy, zero leak. ---
        status, inq, _ = http(fx["inquiry_path"])
        check("single-inquiry-200-label", status == 200
              and "استعلام" in inq, f"status={status}")
        check("single-inquiry-no-leak-no-buy", leak_free(inq)
              and "افزودن به سبد خرید" not in inq)

        # --- Daily price: system page, canonical, leak. ---
        status, daily, _ = http("/daily-price/")
        check("daily-200-table", status == 200
              and "data-jaam-daily-price" in daily, f"status={status}")
        check("daily-canonical-index", 'rel="canonical"' in daily
              and "/daily-price/" in daily and "noindex" not in daily)
        check("daily-route-js", "daily-price.js" in daily)
        check("daily-inquiry-no-leak", "استعلام" in daily
              and leak_free(daily))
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
            run([str(WP_TEST / "wp-test.sh"), "restart"])
            status, _b, _h = http("/")
            count = wp("eval",
                       "echo count(get_posts(['post_type' => 'product',"
                       " 'post_status' => 'publish', 'posts_per_page' => -1,"
                       " 'fields' => 'ids']));").stdout.strip()
            restore_ok = status == 200 and count == "6"
            log(f"[{'PASS' if restore_ok else 'FAIL'}] restore "
                f"home={status} products={count}")
        except Exception as e:
            log(f"[FAIL] restore exception {e}")
        finally:
            MARKER.unlink(missing_ok=True)
    passed = sum(1 for _, ok in RESULTS if ok)
    log(f"RESULT {passed}/{len(RESULTS)}"
        + ("" if passed == len(RESULTS) else " FAILURES: "
           + ", ".join(n for n, ok in RESULTS if not ok)))
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    OUTPUT.write_text("\n".join(LINES) + "\n")
    return 0 if passed == len(RESULTS) and restore_ok else 1


if __name__ == "__main__":
    sys.exit(main())
