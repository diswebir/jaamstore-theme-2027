#!/usr/bin/env python3
"""Phase 4 live probe (in-repo; fix round 3, wp-woo audit 3).

Serial protocol, all inside this script: atomic marker
/tmp/jaam-live-owner (refuses to run if held), DB backup with
mariadb-dump, theme/core symlinks swapped to this repo, fixture
configured (megamenu auto+manual+magazine, classic menus with
submenu/target/class, account/CPT/author subpath links, tag/
product slug + URL-option invalidation), 28 named checks, then FULL restore
(DB + symlinks + restart) and home-200/6-products verification.
Every check prints [PASS]/[FAIL] with its name — no unnamed
failures. Output is also written to
plan/phase4-execution/fix-round-3/live-probe-output.txt.

Env: JAAM_WP_TEST (default ~/workspace/wordpress-test),
JAAM_LIVE_BASE (default http://127.0.0.1:8080).
Exit code non-zero iff any check or the restore verification fails.
"""
import json
import re
import os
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
BACKUP = WP_TEST / "jaam-phase4-fix3-backup.sql"
OUTPUT = REPO / "plan/phase4-execution/fix-round-3/live-probe-output.txt"
PHP = WP_TEST / "runtime/php/php"
LINES = []
RESULTS = []


def log(line=""):
    LINES.append(line)
    print(line, flush=True)


def check(name, ok, detail=""):
    RESULTS.append((name, bool(ok)))
    log(f"[{'PASS' if ok else 'FAIL'}] {name}"
        + (f" — {detail}" if detail else ""))


def run(cmd, env=None, check_rc=True, **kw):
    proc = subprocess.run(cmd, capture_output=True, text=True,
                          env={**os.environ, **(env or {})}, **kw)
    if check_rc and proc.returncode != 0:
        raise RuntimeError(
            f"{cmd[0]} failed rc={proc.returncode}: "
            f"{proc.stderr.strip()[-500:]}")
    return proc


def wp(*args):
    return run([str(PHP), str(WP_TEST / "bin/wp"),
                f"--path={WP_TEST / 'wordpress'}", "--allow-root", *args])


def wp_eval(code):
    proc = wp("eval", code)
    return proc.stdout.strip()


def http(path):
    try:
        with urllib.request.urlopen(BASE + path, timeout=30) as resp:
            return resp.status, resp.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")


def env_file():
    out = {}
    for line in (WP_TEST / ".env").read_text().splitlines():
        if "=" in line:
            k, v = line.split("=", 1)
            out[k.strip()] = v.strip()
    return out


FIXTURE_PHP = r"""
$out = [];
// Product categories: parent + empty child (badge case).
$parent = wp_insert_term('پروب‌والد', 'product_cat', ['slug' => 'probe-parent']);
$parentId = is_array($parent) ? (int) $parent['term_id'] : 0;
$child = wp_insert_term('پروب‌فرزندخالی', 'product_cat',
    ['slug' => 'probe-empty-child', 'parent' => $parentId]);
$childId = is_array($child) ? (int) $child['term_id'] : 0;
// Magazine category + subcategory; article only in subcategory.
$mag = wp_insert_term('مجله پروب', 'category', ['slug' => 'probe-mag']);
$magId = is_array($mag) ? (int) $mag['term_id'] : 0;
$sub = wp_insert_term('زیرمجله پروب', 'category',
    ['slug' => 'probe-mag-sub', 'parent' => $magId]);
$subId = is_array($sub) ? (int) $sub['term_id'] : 0;
$articleId = wp_insert_post(['post_type' => 'post', 'post_status' => 'publish',
    'post_title' => 'پروب‌مقاله‌زیردسته', 'post_name' => 'probe-sub-article',
    'post_category' => [$subId]]);
// Pages: compare + my-account (Woo endpoint parent).
$compareId = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish',
    'post_title' => 'مقایسه پروب', 'post_name' => 'compare']);
$accountId = function_exists('wc_get_page_id') ? (int) wc_get_page_id('myaccount') : 0;
if ($accountId <= 0) {
    $accountId = wp_insert_post(['post_type' => 'page', 'post_status' => 'publish',
        'post_title' => 'حساب من', 'post_name' => 'my-account']);
    update_option('woocommerce_myaccount_page_id', $accountId);
}
$childLink = wp_make_link_relative((string) get_term_link($childId, 'product_cat'));
$magLink = wp_make_link_relative((string) get_term_link($magId, 'category'));
$accountPath = wp_make_link_relative((string) get_permalink($accountId));
// Fix round 3: public-taxonomy tags, a real product, author +
// account-endpoint subpaths, product (CPT) archive pagination.
$tag = wp_insert_term('برچسب پروب', 'post_tag', ['slug' => 'probe-tag']);
$tagId = is_array($tag) ? (int) $tag['term_id'] : 0;
$delTag = wp_insert_term('برچسب حذف پروب', 'post_tag', ['slug' => 'probe-del-tag']);
$delTagId = is_array($delTag) ? (int) $delTag['term_id'] : 0;
$tagLink = wp_make_link_relative((string) get_term_link($tagId, 'post_tag'));
$delTagLink = wp_make_link_relative((string) get_term_link($delTagId, 'post_tag'));
$products = get_posts(['post_type' => 'product', 'post_status' => 'publish',
    'posts_per_page' => 1, 'fields' => 'ids']);
$productId = $products ? (int) $products[0] : 0;
$productLink = wp_make_link_relative((string) get_permalink($productId));
$admins = get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID']);
$authorPath = $admins
    ? wp_make_link_relative((string) get_author_posts_url((int) $admins[0])) : '';
$shopPath = wp_make_link_relative((string) wc_get_page_permalink('shop'));
$addrSlug = (string) (get_option('woocommerce_myaccount_edit_address_endpoint')
    ?: 'edit-address');
// Classic menus with submenu + grandchild + target/class, all locations.
$mkMenu = static function (string $name, string $prefix): int {
    $menuId = wp_create_nav_menu($name);
    $top = wp_update_nav_menu_item($menuId, 0, [
        'menu-item-title' => $prefix . '‌والد', 'menu-item-url' => home_url('/shop/'),
        'menu-item-status' => 'publish']);
    $kid = wp_update_nav_menu_item($menuId, 0, [
        'menu-item-title' => $prefix . '‌فرزند', 'menu-item-url' => home_url('/shop/'),
        'menu-item-status' => 'publish', 'menu-item-parent-id' => $top,
        'menu-item-target' => '_blank', 'menu-item-classes' => 'probe-kid']);
    wp_update_nav_menu_item($menuId, 0, [
        'menu-item-title' => $prefix . '‌نوه', 'menu-item-url' => home_url('/shop/'),
        'menu-item-status' => 'publish', 'menu-item-parent-id' => $kid,
        'menu-item-classes' => 'probe-grand']);
    return (int) $menuId;
};
$locations = get_theme_mod('nav_menu_locations', []);
$locations['desktop_bar'] = $mkMenu('پروب نوار', 'نوار');
$locations['footer_quick'] = $mkMenu('پروب فوتر', 'فوتر');
$locations['footer_service'] = $mkMenu('پروب خدمات', 'خدمت');
$locations['mobile_shortcuts'] = $mkMenu('پروب دراور', 'دراور');
set_theme_mod('nav_menu_locations', $locations);
// Panel options: configured megamenu (auto + manual + magazine).
$store = \JaamStoreCore\Options\OptionsStore::make();
$values = $store->get();
$values['megamenu_groups'] = [
    ['title' => 'پروب‌خودکار', 'mode' => 'auto', 'category_id' => $parentId],
    ['title' => 'پروب‌دستی', 'mode' => 'manual', 'columns' => [[
        'title' => 'ستون پروب', 'links' => [
            ['label' => 'پروب‌مقایسه', 'url' => '/compare/?ids=1,2'],
            ['label' => 'پروب‌آرشیو', 'url' => $childLink],
            ['label' => 'پروب‌سفارش‌ها', 'url' => rtrim($accountPath, '/') . '/orders/'],
            ['label' => 'پروب‌مجله‌آرشیو', 'url' => $magLink],
            ['label' => 'پروب‌حذف‌شده', 'url' => '/gone-probe/'],
        ]], [
        'title' => 'ستون زیرمسیر', 'links' => [
            ['label' => 'پروب‌سفارش۲', 'url' => rtrim($accountPath, '/') . '/orders/2/'],
            ['label' => 'پروب‌آدرس', 'url' => rtrim($accountPath, '/') . '/' . $addrSlug . '/billing/'],
            ['label' => 'پروب‌نویسنده', 'url' => $authorPath],
            ['label' => 'پروب‌آرشیو-CPT', 'url' => rtrim($shopPath, '/') . '/page/2/'],
            ['label' => 'برچسب‌اسلاگ', 'url' => $tagLink],
            ['label' => 'برچسب‌حذف', 'url' => $delTagLink],
            ['label' => 'محصول‌اسلاگ', 'url' => $productLink],
        ]]]],
    ['title' => 'پروب‌مجله', 'mode' => 'manual', 'columns' => [],
     'magazine_category_id' => $magId],
];
$raw = json_encode(['values' => $values, 'revision' => 999,
    'schema_version' => \JaamStoreCore\Options\OptionsSchema::SCHEMA_VERSION]);
update_option(\JaamStoreCore\Options\OptionsSchema::OPTION_NAME, $raw);
// Picker + warnings evidence from inside WP.
$picker = \JaamStore\Admin\FieldRenderer::render(
    ['key' => 'magazine_category_id', 'type' => 'int', 'label' => 'دسته مجله'],
    $magId);
$found = \JaamStore\Admin\PanelSearch::searchItems('مجله', 'magazine');
$warnings = \JaamStoreCore\Catalog\MegaMenuResolver::configWarnings(
    $values['megamenu_groups'],
    \JaamStoreCore\Catalog\MegaMenuResolver::referencedLiveUrls(
        $values['megamenu_groups'], home_url()));
$out = ['parent' => $parentId, 'child' => $childId, 'mag' => $magId,
    'compare' => $compareId, 'child_link' => $childLink, 'mag_link' => $magLink,
    'account_path' => $accountPath, 'tag' => $tagId, 'del_tag' => $delTagId,
    'product' => $productId, 'account' => $accountId,
    'author_path' => $authorPath, 'shop_path' => $shopPath,
    'addr_slug' => $addrSlug,
    'picker_magazine' => str_contains($picker, 'data-jaam-item-search="magazine"'),
    'picker_title' => str_contains($picker, 'مجله پروب'),
    'search_has_mag' => in_array($magId, array_column($found, 'id'), true),
    'warn_gone' => str_contains(implode("\n", $warnings), 'پروب‌حذف‌شده'),
    'warn_compare' => str_contains(implode("\n", $warnings), '«پروب‌مقایسه»')];
echo wp_json_encode($out);
"""

TRANSITION_PHP = r"""
$dto = \JaamStoreCore\Support\MegaMenuCache::make()->dto();
$before = str_contains(wp_json_encode($dto, JSON_UNESCAPED_SLASHES), '/compare/');
$compareId = (int) $GLOBALS['probe_compare_id'];
wp_update_post(['ID' => $compareId, 'post_status' => 'draft']);
$dto2 = \JaamStoreCore\Support\MegaMenuCache::make()->dto();
$after = str_contains(wp_json_encode($dto2, JSON_UNESCAPED_SLASHES), '/compare/');
wp_update_post(['ID' => $compareId, 'post_status' => 'publish']);
echo wp_json_encode(['before' => $before, 'after' => $after]);
"""

INVALIDATION_PHP = r"""
$dtoJson = static fn (): string => (string) wp_json_encode(
    \JaamStoreCore\Support\MegaMenuCache::make()->dto(),
    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$gen = static fn (): int => (int) get_transient('jaam_megamenu_generation');
$before = $dtoJson();
$out = ['before_all' => str_contains($before, '"برچسب‌اسلاگ"')
    && str_contains($before, '"برچسب‌حذف"')
    && str_contains($before, '"محصول‌اسلاگ"')];
// Public-taxonomy (post_tag) slug edit drops the stale link.
wp_update_term((int) $GLOBALS['probe_tag_id'], 'post_tag',
    ['slug' => 'probe-tag-renamed']);
$out['tag_slug_dropped'] = !str_contains($dtoJson(), '"برچسب‌اسلاگ"');
// Public-taxonomy term delete drops the stale link.
wp_delete_term((int) $GLOBALS['probe_del_tag_id'], 'post_tag');
$out['tag_delete_dropped'] = !str_contains($dtoJson(), '"برچسب‌حذف"');
// Published product slug edit drops the stale link.
wp_update_post(['ID' => (int) $GLOBALS['probe_product_id'],
    'post_name' => 'probe-renamed-product']);
$out['product_slug_dropped'] = !str_contains($dtoJson(), '"محصول‌اسلاگ"');
// URL-shape options bump the generation (add + update paths).
$bump = static function (callable $change) use ($gen): bool {
    $g = $gen();
    $change();
    return $gen() > $g;
};
$out['category_base'] = $bump(static function (): void {
    delete_option('category_base');
    add_option('category_base', 'probe-cat-base');
});
$out['tag_base'] = $bump(static function (): void {
    delete_option('tag_base');
    add_option('tag_base', 'probe-tag-base');
});
$out['woocommerce_permalinks'] = $bump(static function (): void {
    $old = get_option('woocommerce_permalinks');
    update_option('woocommerce_permalinks', array_merge(
        is_array($old) ? $old : [], ['category_base' => 'probe-wc-cat']));
});
$out['endpoint_option'] = $bump(static function (): void {
    update_option('woocommerce_myaccount_orders_endpoint', 'probe-orders');
});
$out['account_page_option'] = $bump(static function (): void {
    update_option('woocommerce_myaccount_page_id',
        (int) $GLOBALS['probe_compare_id']);
    update_option('woocommerce_myaccount_page_id',
        (int) $GLOBALS['probe_account_id']);
});
echo wp_json_encode($out);
"""


def main():
    try:
        fd = os.open(MARKER, os.O_CREAT | os.O_EXCL | os.O_WRONLY)
    except FileExistsError:
        log(f"marker {MARKER} held — another live probe owns WP; abort")
        return 2
    os.write(fd, f"phase4-fix3 pid={os.getpid()}\n".encode())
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
                raise RuntimeError(f"mariadb-dump failed: {proc.stderr[-300:]}")
        log(f"DB backup {BACKUP.name} {BACKUP.stat().st_size} bytes")
        # Swap symlinks to this repo, restart web.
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
        fx = json.loads(wp("eval-file", fixture).stdout.strip().splitlines()[-1])
        os.unlink(fixture)
        log(f"fixture {json.dumps(fx, ensure_ascii=False)}")
        status, home = http("/")
        check("home-200", status == 200, f"status={status}")
        status_shop, _ = http("/shop/")
        check("shop-200", status_shop == 200, f"status={status_shop}")
        check("megamenu-auto-group", "پروب‌خودکار" in home)
        check("empty-badge", "بدون محصول" in home)
        check("magazine-subcategory-article",
              "پروب‌مقاله‌زیردسته" in home)
        check("manual-compare-query-link", "ids=1" in home
              and "پروب‌مقایسه" in home)
        check("manual-product-category-archive",
              "پروب‌آرشیو" in home and "probe-empty-child" in home)
        check("manual-account-orders-endpoint",
              "پروب‌سفارش‌ها" in home and "/orders" in home)
        check("manual-category-archive",
              "پروب‌مجله‌آرشیو" in home and "probe-mag" in home)
        check("gone-link-absent", "پروب‌حذف‌شده" not in home)
        check("classic-menu-child-desktop", "نوار‌فرزند" in home)
        check("classic-menu-grandchild-class",
              "نوار‌نوه" in home and "probe-grand" in home)
        check("footer-menu-target-class",
              "فوتر‌فرزند" in home and "probe-kid" in home
              and 'target="_blank"' in home)
        check("drawer-service-child-class",
              "خدمت‌فرزند" in home and "دراور‌فرزند" in home)
        check("drawer-title-not-h2",
              '<h2 id="jaam-drawer-title">' not in home
              and 'id="jaam-drawer-title"' in home)
        preloads = re.findall(
            r'rel="modulepreload"[^>]*href="([^"]+)"', home)
        check("no-lazy-modulepreload",
              not any("header-search" in u or "megamenu" in u
                      for u in preloads), ",".join(preloads))
        check("logo-no-fetchpriority-high",
              'fetchpriority="high"' not in home)
        check("magazine-picker-category-taxonomy",
              fx["picker_magazine"] and fx["picker_title"]
              and fx["search_has_mag"], json.dumps(fx, ensure_ascii=False))
        check("config-warning-names-gone-only",
              fx["warn_gone"] and not fx["warn_compare"])
        trans = json.loads(wp_eval(
            f"$GLOBALS['probe_compare_id'] = {int(fx['compare'])};"
            + TRANSITION_PHP).splitlines()[-1])
        check("page-transition-invalidates-dto",
              trans["before"] and not trans["after"],
              json.dumps(trans))
        check("manual-account-orders-page2",
              "پروب‌سفارش۲" in home and "/orders/2" in home)
        check("manual-account-edit-address-billing",
              "پروب‌آدرس" in home and "/billing" in home)
        check("manual-author-archive",
              "پروب‌نویسنده" in home and bool(fx["author_path"])
              and fx["author_path"].strip("/") in home)
        check("manual-cpt-archive-pagination",
              "پروب‌آرشیو-CPT" in home and "/page/2" in home)
        inv = json.loads(wp_eval(
            f"$GLOBALS['probe_tag_id'] = {int(fx['tag'])};"
            f"$GLOBALS['probe_del_tag_id'] = {int(fx['del_tag'])};"
            f"$GLOBALS['probe_product_id'] = {int(fx['product'])};"
            f"$GLOBALS['probe_compare_id'] = {int(fx['compare'])};"
            f"$GLOBALS['probe_account_id'] = {int(fx['account'])};"
            + INVALIDATION_PHP).splitlines()[-1])
        check("tag-slug-edit-invalidates-dto",
              inv["before_all"] and inv["tag_slug_dropped"],
              json.dumps(inv))
        check("tag-delete-invalidates-dto", inv["tag_delete_dropped"])
        check("product-slug-edit-invalidates-dto",
              inv["product_slug_dropped"])
        check("url-shape-options-invalidate",
              inv["category_base"] and inv["tag_base"]
              and inv["woocommerce_permalinks"]
              and inv["endpoint_option"] and inv["account_page_option"],
              json.dumps(inv))
    finally:
        # Full restore: DB, symlinks, restart, verify.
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
            status, _ = http("/")
            count = wp_eval(
                "echo count(get_posts(['post_type' => 'product',"
                " 'post_status' => 'publish', 'posts_per_page' => -1,"
                " 'fields' => 'ids']));")
            restore_ok = status == 200 and count.strip() == "6"
            log(f"[{'PASS' if restore_ok else 'FAIL'}] restore "
                f"home={status} products={count.strip()}")
        except Exception as e:  # restore must be reported, not hidden
            log(f"[FAIL] restore exception {e}")
        finally:
            MARKER.unlink(missing_ok=True)
    passed = sum(1 for _, ok in RESULTS if ok)
    log(f"RESULT {passed}/{len(RESULTS)}"
        + ("" if passed == len(RESULTS) else " FAILURES: "
           + ", ".join(n for n, ok in RESULTS if not ok)))
    OUTPUT.parent.mkdir(parents=True, exist_ok=True)
    OUTPUT.write_text("\n".join(LINES) + "\n")
    return 0 if passed == len(RESULTS) == 28 and restore_ok else 1


if __name__ == "__main__":
    sys.exit(main())
