#!/usr/bin/env python3
"""Phase 5 builder C live probe (doc 03 shop archive/categories).

Serial protocol like phase4: atomic marker /tmp/jaam-live-owner,
DB backup, theme/core symlinks swapped to this repo, fixture
(backfill drain, categories page, facet landing record), named
checks, FULL restore (DB + symlinks + restart) with home-200 /
6-products verification. Exit non-zero on any failure.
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
BACKUP = WP_TEST / "jaam-phase5c-backup.sql"
OUTPUT = REPO / "plan/phase5-execution/C-live-probe.txt"
PHP = WP_TEST / "runtime/php/php"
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


FIXTURE_PHP = r"""
global $wpdb;
// Drain backfill synchronously through the real hooks.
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
$p = $wpdb->prefix;
$indexRows = (int) $wpdb->get_var(
    "SELECT COUNT(*) FROM {$p}jaam_catalog_index");
$brand = (string) $wpdb->get_var(
    "SELECT brand_key FROM {$p}jaam_catalog_index"
    . " WHERE brand_key IS NOT NULL AND brand_key <> ''"
    . " AND visibility IN ('visible','catalog') LIMIT 1");
$cat = $wpdb->get_row(
    "SELECT t.term_id, t.slug, t.name FROM {$p}terms t"
    . " JOIN {$p}term_taxonomy tt ON tt.term_id = t.term_id"
    . " WHERE tt.taxonomy = 'product_cat' AND tt.parent = 0"
    . " ORDER BY tt.count DESC LIMIT 1", ARRAY_A);
$catUrl = $cat ? get_term_link((int) $cat['term_id'], 'product_cat') : '';
// Categories page with the doc-03 template.
$pageId = wp_insert_post([
    'post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'همه دسته‌بندی‌ها', 'post_name' => 'categories',
]);
update_post_meta($pageId, '_wp_page_template',
    'page-templates/template-categories.php');
// Facet landing record (brand+storage on /shop/).
$definition = ['brand' => ['apple'], 'attr_storage' => ['262144']];
$hash = \JaamStoreCore\Catalog\FacetLanding::hash($definition, '/shop/');
$wpdb->insert("{$p}jaam_landings", [
    'kind' => 'facet', 'landing_key' => 'probe-facet',
    'slug' => 'probe-facet', 'base_path' => '/shop/',
    'facet_definition' => wp_json_encode($definition),
    'facet_definition_hash' => $hash, 'active_facet_hash' => $hash,
    'title' => 'آیفون ۲۵۶ گیگ', 'body_html' => '<p>فرود آزمایشی</p>',
    'is_active' => 1, 'seo_owner_user_id' => 1,
    'review_at' => '2027-01-01', 'updated_by' => 1,
    'created_at' => current_time('mysql'),
    'updated_at' => current_time('mysql'),
]);
flush_rewrite_rules(false);
echo json_encode([
    'index_rows' => $indexRows, 'brand' => $brand,
    'cat_slug' => $cat['slug'] ?? '', 'cat_name' => $cat['name'] ?? '',
    'cat_path' => $catUrl ? wp_parse_url($catUrl, PHP_URL_PATH) : '',
    'page_id' => $pageId,
], JSON_UNESCAPED_UNICODE) . "\n";
"""


def main():
    try:
        fd = os.open(MARKER, os.O_CREAT | os.O_EXCL | os.O_WRONLY)
    except FileExistsError:
        log(f"marker {MARKER} held — another live probe owns WP; abort")
        return 2
    os.write(fd, f"phase5-c pid={os.getpid()}\n".encode())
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
        log(f"fixture {json.dumps(fx, ensure_ascii=False)}")
        check("index-rows", fx["index_rows"] > 0, str(fx["index_rows"]))

        status, shop, _ = http("/shop/")
        check("shop-200-archive", status == 200
              and "data-jaam-archive" in shop
              and shop.count("<h1") == 1, f"status={status}")
        server_ids = re.findall(r'data-product-id="(\d+)"', shop)
        status, rest, _ = http(
            "/wp-json/jaamstore/v1/catalog?context=catalog")
        rest_ids = []
        try:
            rest_ids = [str(i["id"]) for i in
                        json.loads(rest)["data"]["items"]]
        except Exception:
            pass
        check("parity-server-ajax-ids",
              status == 200 and server_ids == rest_ids and server_ids,
              f"server={server_ids} rest={rest_ids}")
        check("filter-form", 'data-filter-form="desktop"' in shop
              and 'name="in_stock"' in shop
              and 'name="inquiry"' in shop
              and 'data-filter-sheet' in shop)
        check("js-module", "archive-filters.js" in shop
              and 'type="module"' in shop)
        check("canonical-shop-index",
              'rel="canonical"' in shop and "/shop/\"" in shop
              and "noindex" not in shop)
        _, sorted_page, _ = http("/shop/?orderby=price")
        check("sort-only-index", "noindex" not in sorted_page)
        _, list_page, _ = http("/shop/?view=list")
        check("view-list", "as-list" in list_page
              and "noindex" not in list_page)
        brand = fx["brand"]
        if brand:
            status, brand_page, _ = http(f"/shop/?brand={brand}")
            check("known-brand-200-noindex-chip", status == 200
                  and "noindex" in brand_page
                  and "data-chip-key" in brand_page,
                  f"brand={brand} status={status}")
        status, _, _ = http("/shop/?brand=no-such-brand-xyz")
        check("unknown-brand-404", status == 404, f"status={status}")
        _, search_page, _ = http("/shop/?s=%DA%AF%D9%88%D8%B4%DB%8C")
        check("search-noindex", "noindex" in search_page)
        if fx["cat_path"]:
            status, cat_page, _ = http(fx["cat_path"])
            check("category-archive", status == 200
                  and fx["cat_name"] in cat_page
                  and "data-jaam-archive" in cat_page,
                  f"status={status}")
        status, cats, _ = http("/categories/")
        check("categories-page", status == 200
              and "category-family" in cats, f"status={status}")
        status, _, headers = http(
            "/shop/?brand=apple&attr_storage=262144", follow=False)
        check("facet-combo-301", status == 301
              and "/shop/landing/probe-facet/"
              in (headers.get("Location") or ""),
              f"status={status} loc={headers.get('Location')}")
        status, landing, _ = http("/shop/landing/probe-facet/")
        check("facet-landing-200-index", status == 200
              and "آیفون ۲۵۶ گیگ" in landing and "noindex" not in landing,
              f"status={status}")
        status, _, _ = http("/shop/landing/no-such-landing/")
        check("unknown-landing-404", status == 404, f"status={status}")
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
