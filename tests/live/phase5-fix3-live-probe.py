#!/usr/bin/env python3
"""Phase 5 fix round 3 live probe.

Serial protocol: atomic marker /tmp/jaam-live-owner, DB backup,
theme/core symlinks swapped to this repo, fixture (nested grouped
outer -> inner -> inquiry grandchild with a stored sentinel price,
hidden + search-only siblings, tag + pa_* terms, home rail with the
outer product, catalog note, zero-product brand warning), named
checks on home / shop / REST / single / tag / pa_* / daily with zero
sentinel leakage, _jaam_* meta cleanup, FULL restore (DB + symlinks
+ restart) with home-200 / 6-products verification.
Exit non-zero on any failure.
"""
import http.cookiejar as cookiejar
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
BACKUP = WP_TEST / "jaam-phase5fix3-backup.sql"
OUTPUT = REPO / "plan/phase5-execution/fix-round-3/live-probe.txt"
PHP = WP_TEST / "runtime/php/php"
SENTINEL = "987654321"
LEAKS = [SENTINEL, "987,654,321", "۹۸۷٬۶۵۴٬۳۲۱", "۹۸۷۶۵۴۳۲۱"]
NOTE = "یادداشت پروب دور سه"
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
$mk = static function (string $title, string $slug, string $type) {
    $id = wp_insert_post(['post_type' => 'product',
        'post_status' => 'publish', 'post_title' => $title,
        'post_name' => $slug]);
    wp_set_object_terms($id, $type, 'product_type');
    update_post_meta($id, '_regular_price', '987654321');
    update_post_meta($id, '_price', '987654321');
    update_post_meta($id, '_stock_status', 'instock');
    update_post_meta($id, '_visibility', 'visible');
    return (int) $id;
};
// Nested grouped: outer -> inner -> inquiry grandchild (sentinel),
// plus hidden and search-only siblings under the inner group.
$grand = $mk('نوه استعلامی پروب', 'probe-grandchild', 'simple');
update_post_meta($grand, '_jaam_price_mode', 'inquiry');
$hidden = $mk('فرزند مخفی پروب', 'probe-hidden-child', 'simple');
update_post_meta($hidden, '_visibility', 'hidden');
wp_set_object_terms($hidden,
    ['exclude-from-catalog', 'exclude-from-search'],
    'product_visibility');
$search = $mk('فرزند جستجوی پروب', 'probe-search-child', 'simple');
// Hidden/search siblings carry a distinct non-sentinel price:
// only the inquiry grandchild (and aggregates) hold sentinel.
foreach ([$hidden, $search] as $sib) {
    update_post_meta($sib, '_regular_price', '2000');
    update_post_meta($sib, '_price', '2000');
}
update_post_meta($search, '_visibility', 'search');
wp_set_object_terms($search, ['exclude-from-catalog'],
    'product_visibility');
$inner = $mk('گروه درونی پروب', 'probe-inner-group', 'grouped');
update_post_meta($inner, '_children', [$grand, $hidden, $search]);
$outer = $mk('گروه بیرونی پروب', 'probe-outer-group', 'grouped');
update_post_meta($outer, '_children', [$inner]);
if ($normal) {
    $terms = wp_get_object_terms($normal->ID, 'product_cat',
        ['fields' => 'ids']);
    if ($terms && !is_wp_error($terms)) {
        wp_set_object_terms($outer, $terms, 'product_cat');
    }
}
wp_set_object_terms($outer, 'probe-tag', 'product_tag');
$attrId = wc_create_attribute(['name' => 'رنگ پروب',
    'slug' => 'probe-color', 'type' => 'select']);
$tax = 'pa_probe-color';
if (!is_wp_error($attrId) && !taxonomy_exists($tax)) {
    register_taxonomy($tax, 'product', ['public' => true,
        'rewrite' => ['slug' => $tax]]);
}
wp_set_object_terms($outer, 'red', $tax);
foreach ([$grand, $hidden, $search, $inner, $outer] as $pid) {
    do_action('save_post_product', $pid);
}
$svc = \JaamStoreCore\Catalog\CatalogWiring::service();
foreach ([$grand, $hidden, $search, $inner, $outer] as $pid) {
    $svc?->scheduleSingle($pid);
}
$svc?->runPendingSingles();
foreach ([$grand, $hidden, $search, $inner, $outer] as $pid) {
    $svc?->writer()->indexProduct($pid, $svc->config());
}
$brand = (string) $wpdb->get_var(
    "SELECT brand_key FROM {$p}jaam_catalog_index"
    . " WHERE brand_key IS NOT NULL AND brand_key <> ''"
    . " AND visibility IN ('visible','catalog') LIMIT 1");
$store = \JaamStoreCore\Options\OptionsStore::make();
$meta = $store->get_with_meta();
$values = $meta['values'];
$values['home_rails'] = [[
    'title' => 'ریل پروب', 'mode' => 'manual', 'category_id' => 0,
    'product_ids' => [['product_id' => $outer],
        ['product_id' => $normal ? (int) $normal->ID : 0]],
]];
$values['brand_items'] = $brand !== ''
    ? [['brand_key' => $brand, 'name' => '', 'url' => '',
        'image' => ['id' => 0, 'url' => '']]] : [];
$save = $store->save_tab('home', $values,
    (string) ($meta['revision_token'] ?? ''), 1,
    ['can_manage_options' => true]);
$meta = $store->get_with_meta();
$values = $meta['values'];
$values['catalog_note_enabled'] = true;
$values['catalog_note_text'] = 'یادداشت پروب دور سه';
$save2 = $store->save_tab('identity', $values,
    (string) ($meta['revision_token'] ?? ''), 1,
    ['can_manage_options' => true]);
$system = \JaamStoreCore\Support\SystemTools::runSystemPages();
// Zero-product brand warning (fix round 2 #8), in-WP.
$warnings = \JaamStoreCore\Catalog\HomepageBrandTiles::panelWarnings(
    [['key' => 'probe-zero-brand', 'name' => 'برند صفر پروب']],
    \JaamStoreCore\Catalog\HomepageBrandTiles::wpFacet());
// Fix3 ancestor reindex: clean chain outer2 -> inner2 ->
// clean grandchild; flip grandchild to inquiry, fire the
// save hook, drain; outer2 index row must turn inquiry
// without touching outer2 itself.
$clean = $mk('نوه تمیز پروب', 'probe-clean-grandchild', 'simple');
update_post_meta($clean, '_regular_price', '1000');
update_post_meta($clean, '_price', '1000');
$inner2 = $mk('گروه درونی تمیز پروب', 'probe-inner-clean', 'grouped');
update_post_meta($inner2, '_children', [$clean]);
$outer2 = $mk('گروه بیرونی تمیز پروب', 'probe-outer-clean', 'grouped');
update_post_meta($outer2, '_children', [$inner2]);
$writeResults = [];
foreach ([$clean, $inner2, $outer2] as $pid) {
    $writeResults[$pid] = $svc?->writer()
        ->indexProduct($pid, $svc->config());
}
$rowBefore = $wpdb->get_row($wpdb->prepare(
    "SELECT price_min, price_max, can_order FROM {$p}jaam_catalog_index"
    . " WHERE product_id = %d", $outer2), ARRAY_A);
update_post_meta($clean, '_jaam_price_mode', 'inquiry');
do_action('save_post_product', $clean);
do_action('jaam_catalog_index_single', 0);
$svc?->runPendingSingles();
$rowAfter = $wpdb->get_row($wpdb->prepare(
    "SELECT price_min, price_max, can_order FROM {$p}jaam_catalog_index"
    . " WHERE product_id = %d", $outer2), ARRAY_A);
flush_rewrite_rules(false);
$tag = get_term_by('slug', 'probe-tag', 'product_tag');
$paTerm = get_term_by('slug', 'red', $tax);
echo json_encode([
    'outer_id' => $outer, 'inner_id' => $inner, 'grand_id' => $grand,
    'probe_ids' => [$grand, $hidden, $search, $inner, $outer, $clean, $inner2, $outer2],
    'outer2_id' => $outer2,
    'reindex_before' => $rowBefore, 'reindex_after' => $rowAfter,
    'write_results' => $writeResults,
    'index_count' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$p}jaam_catalog_index"),
    'index_tail' => $wpdb->get_results("SELECT product_id, price_min FROM {$p}jaam_catalog_index ORDER BY product_id DESC LIMIT 10", ARRAY_A),
    'outer_path' => wp_parse_url(get_permalink($outer), PHP_URL_PATH),
    'normal_id' => $normal ? (int) $normal->ID : 0,
    'normal_path' => $normal
        ? wp_parse_url(get_permalink($normal->ID), PHP_URL_PATH) : '',
    'brand' => $brand,
    'tag_path' => $tag ? wp_parse_url(get_term_link($tag), PHP_URL_PATH) : '',
    'pa_path' => $paTerm && !is_wp_error(get_term_link($paTerm))
        ? wp_parse_url(get_term_link($paTerm), PHP_URL_PATH) : '',
    'outer_index' => $wpdb->get_row($wpdb->prepare(
        "SELECT product_id, visibility, price_min, price_max"
        . " FROM {$p}jaam_catalog_index WHERE product_id = %d", $outer),
        ARRAY_A),
    'probe_index' => $wpdb->get_results(
        "SELECT product_id, visibility, price_min, price_max"
        . " FROM {$p}jaam_catalog_index WHERE product_id IN ("
        . implode(',', [$grand, $hidden, $search, $inner, $outer]) . ")",
        ARRAY_A),
    'save_ok' => !empty($save['ok']) && !empty($save2['ok']),
    'system_ok' => is_array($system) ? !empty($system['ok']) : true,
    'warnings' => $warnings,
], JSON_UNESCAPED_UNICODE) . "\n";
"""


def main():
    try:
        fd = os.open(MARKER, os.O_CREAT | os.O_EXCL | os.O_WRONLY)
    except FileExistsError:
        log(f"marker {MARKER} held — another live probe owns WP; abort")
        return 2
    os.write(fd, f"phase5-fix3 pid={os.getpid()}\n".encode())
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
    fx = {}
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
        wp("eval", "do_action('jaam_catalog_index_single', 0);")
        log(f"fixture {json.dumps(fx, ensure_ascii=False)}")
        check("fixture-options-save", fx["save_ok"])
        check("fixture-daily-system-page", fx["system_ok"])
        check("zero-brand-panel-warning",
              any("برند صفر پروب" in w for w in fx["warnings"]),
              f"warnings={fx['warnings']}")

        # --- Home: nested outer card inquiry, note, one h1, leak. ---
        status, home, _ = http("/")
        check("home-200-one-h1", status == 200 and home.count("<h1") == 1,
              f"status={status} h1={home.count('<h1')}")
        check("home-nested-outer-inquiry-no-leak",
              f'data-product-id="{fx["outer_id"]}"' in home
              and "استعلام" in home and leak_free(home))
        check("home-catalog-note-renders", NOTE in home)

        # --- Shop + REST: outer inquiry, price null, leak-free. ---
        status, shop, _ = http("/shop/?inquiry=1")
        check("shop-inquiry-outer-no-leak", status == 200
              and f'data-product-id="{fx["outer_id"]}"' in shop
              and leak_free(shop), f"status={status}")
        status, rest, _ = http(
            "/wp-json/jaamstore/v1/catalog?context=catalog&inquiry=1")
        outer_price = "missing"
        try:
            for i in json.loads(rest)["data"]["items"]:
                if str(i["id"]) == str(fx["outer_id"]):
                    outer_price = (i.get("price") or {}).get("price_toman")
        except Exception:
            pass
        check("rest-nested-outer-price-null", status == 200
              and outer_price is None and leak_free(rest),
              f"price_toman={outer_price!r}")

        # --- Single outer: inquiry, no buy, structured data clean. ---
        status, single, _ = http(fx["outer_path"])
        check("single-nested-outer-inquiry-no-leak",
              status == 200 and "استعلام" in single
              and "افزودن به سبد خرید" not in single
              and leak_free(single), f"status={status}")
        check("single-one-h1", single.count("<h1") == 1,
              f"h1={single.count('<h1')}")

        # --- Single normal: gallery lazy dialog + thumb srcset. ---
        status, normal, _ = http(fx["normal_path"])
        check("single-normal-200", status == 200, f"status={status}")
        if "data-jaam-dialog-image" in normal:
            check("gallery-dialog-lazy",
                  bool(re.search(r'data-jaam-dialog-image[^>]*loading="lazy"'
                                 r'|loading="lazy"[^>]*data-jaam-dialog-image',
                                 normal)))
        if "data-jaam-thumb" in normal:
            check("gallery-thumb-srcset-64px",
                  'sizes="64px"' in normal and "srcset=" in normal)

        # --- Taxonomy archives: canonical/robots matrix + leak. ---
        if fx["tag_path"]:
            status, tag, _ = http(fx["tag_path"])
            check("tag-archive-index-canonical-no-leak",
                  status == 200 and "noindex" not in tag
                  and 'rel="canonical"' in tag and leak_free(tag),
                  f"status={status} path={fx['tag_path']}")
            status, tag_f, _ = http(fx["tag_path"] + "?inquiry=1")
            check("tag-archive-filtered-noindex",
                  status == 200 and "noindex" in tag_f and leak_free(tag_f),
                  f"status={status}")
            status, tag_p, _ = http(fx["tag_path"] + "?orderby=price")
            check("tag-archive-presentation-index",
                  status == 200 and "noindex" not in tag_p,
                  f"status={status}")
        if fx["pa_path"]:
            status, pa, _ = http(fx["pa_path"])
            check("pa-archive-200-no-leak",
                  status == 200 and leak_free(pa),
                  f"status={status} path={fx['pa_path']}")
        if fx["brand"]:
            status, brand, _ = http(f"/shop/?brand={fx['brand']}")
            check("brand-archive-200-no-leak",
                  status == 200 and leak_free(brand), f"status={status}")

        # --- Daily price: leak-free. ---
        status, daily, _ = http("/daily-price/")
        leaks = [x for x in LEAKS if x in daily]
        ctx = ""
        if leaks:
            i = daily.find(leaks[0])
            ctx = daily[max(0, i - 120):i + 40].replace("\n", " ")
        check("daily-200-no-leak", status == 200
              and "data-jaam-daily-price" in daily and leak_free(daily),
              f"status={status} leaks={leaks} ctx={ctx!r}")
        # --- Fix3: ancestor reindex after grandchild flip. ---
        row_after = json.loads(wp("eval",
            "global $wpdb; $t = $wpdb->prefix"
            " . 'jaam_catalog_index';"
            " echo json_encode($wpdb->get_row($wpdb->prepare("
            " \"SELECT price_min FROM $t WHERE product_id = %d\","
            f" {fx['outer2_id']}), ARRAY_A));"
            ).stdout.strip().splitlines()[-1])
        check("ancestor-reindex-grandchild-flip",
              (fx.get("reindex_before") or {}).get("price_min")
              is not None
              and (row_after or {}).get("price_min") is None,
              f"before={fx.get('reindex_before')} after={row_after}")

        # --- Fix3: Store API nested sentinel zero. ---
        status, store, _ = http(
            f"/wp-json/wc/store/v1/products/{fx['outer_id']}")
        check("store-api-nested-outer-no-leak",
              status == 200 and leak_free(store),
              f"status={status}")
        status, store_list, _ = http(
            "/wp-json/wc/store/v1/products?per_page=100")
        leaking = []
        try:
            for item in json.loads(store_list):
                if not leak_free(json.dumps(item)):
                    leaking.append(item.get("id"))
        except Exception:
            pass
        check("store-api-list-no-leak",
              status == 200 and leak_free(store_list),
              f"status={status} leaking_ids={leaking}")
        # Cart add of nested-bad outer must be refused.
        jar = cookiejar.CookieJar()
        opener = urllib.request.build_opener(
            urllib.request.HTTPCookieProcessor(jar))
        cart_status, cart_body, nonce = 0, "", ""
        try:
            with opener.open(BASE + "/wp-json/wc/store/v1/cart",
                             timeout=30) as resp:
                nonce = resp.headers.get("Nonce", "")
                resp.read()
            req = urllib.request.Request(
                BASE + "/wp-json/wc/store/v1/cart/add-item",
                data=json.dumps({"id": fx["outer_id"],
                                 "quantity": 1}).encode(),
                headers={"Content-Type": "application/json",
                         "Nonce": nonce}, method="POST")
            try:
                with opener.open(req, timeout=30) as resp:
                    cart_status = resp.status
                    cart_body = resp.read().decode("utf-8", "replace")
            except urllib.error.HTTPError as e:
                cart_status = e.code
                cart_body = e.read().decode("utf-8", "replace")
        except Exception as e:
            cart_body = f"cart probe error {e}"
        check("store-cart-nested-add-refused-no-leak",
              cart_status >= 400 and leak_free(cart_body),
              f"status={cart_status} body={cart_body[:160]!r}")

        # --- Fix3: SQL oracle + classic on-sale (in-WP). ---
        eval_php = (
            "global $wpdb; $outer = %d; $normal = %d;"
            " $q = new WP_Query(['post_type' => 'product',"
            " 'post_status' => 'publish', 'posts_per_page' => -1,"
            " 'fields' => 'ids', 'meta_key' => '_price',"
            " 'orderby' => 'meta_value_num', 'order' => 'ASC']);"
            " $ids = array_map('intval', $q->posts);"
            " $sql = 'SELECT MIN(min_price) AS min_price,"
            " MAX(max_price) AS max_price FROM ' . $wpdb->posts"
            " . ' JOIN ' . $wpdb->prefix"
            " . 'wc_product_meta_lookup ON ' . $wpdb->posts"
            " . '.ID = product_id WHERE (1=1)';"
            " $guarded = \\JaamStoreCore\\Security\\"
            "StoreApiPriceGuard::guardPriceFilterSql($sql);"
            " $bounds = $wpdb->get_row($guarded, ARRAY_A);"
            " $sale = \\JaamStoreCore\\Security\\"
            "StoreApiPriceGuard::guardShortcodeProductsQuery("
            "['post__in' => [$outer, $normal]],"
            " ['on_sale' => true], 'sale_products');"
            " echo json_encode(['price_query_ids' => $ids,"
            " 'bounds' => $bounds,"
            " 'sale_ids' => $sale['post__in'] ?? []]);"
        ) % (fx["outer_id"], fx["normal_id"])
        oracle = json.loads(
            wp("eval", eval_php).stdout.strip().splitlines()[-1])
        check("sql-oracle-price-query-excludes-nested",
              fx["outer_id"] not in oracle["price_query_ids"]
              and fx["normal_id"] in oracle["price_query_ids"],
              f"ids={oracle['price_query_ids']}")
        bounds = oracle.get("bounds") or {}
        check("sql-oracle-widget-bounds-no-sentinel",
              SENTINEL not in json.dumps(bounds),
              f"bounds={bounds}")
        check("classic-onsale-excludes-nested",
              fx["outer_id"] not in oracle["sale_ids"]
              and fx["normal_id"] in oracle["sale_ids"],
              f"sale_ids={oracle['sale_ids']}")

    finally:
        try:
            # Explicit _jaam_* meta cleanup for probe products
            # (DB restore below is the stronger guarantee).
            if fx.get("probe_ids"):
                ids = ",".join(str(int(i)) for i in fx["probe_ids"])
                wp("eval", "global $wpdb; $wpdb->query(\"DELETE FROM "
                   "{$wpdb->postmeta} WHERE meta_key LIKE '\\\\_jaam\\\\_%' "
                   f"AND post_id IN ({ids})\"); echo 'cleaned';")
                log("cleanup _jaam_* meta for probe ids done")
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
