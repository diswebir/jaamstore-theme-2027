#!/usr/bin/env python3
"""Fix round 5 live harness: pre-clean interrupted state,
marker, DB backup, symlink swap, seed classic fixtures,
targeted grep checks, full probe once, DB+symlink restore.
Secrets from wordpress-test/.env, never printed."""
import json, os, re, secrets, subprocess, sys, time
import urllib.error, urllib.request

REPO = os.path.expanduser("~/workspace/jaamstore-muse-edite")
WT = os.path.expanduser("~/workspace/wordpress-test")
WP = os.path.join(WT, "wordpress")
PHP = os.path.join(WT, "runtime/php/php")
BASE = "http://127.0.0.1:8080"
MARKER = "/tmp/jaam-live-owner"
BACKUP = "/tmp/jaam-fix7-backup.sql"
OUTDIR = os.path.join(REPO, "plan/phase3-execution/fix-round-7")
PRICE, SALE, NORMAL_PRICE = 765432109, 765432100, 12345000

env = {}
for line in open(os.path.join(WT, ".env")):
    if "=" in line:
        k, v = line.strip().split("=", 1)
        env[k] = v.strip("'\"")
wrapper = "/tmp/wp-jaam-fix7"
with open(wrapper, "w") as f:
    f.write(f"#!/bin/sh\nexec {PHP} /tmp/wp-cli.phar "
            f"--allow-root \"$@\"\n")
os.chmod(wrapper, 0o755)

def run(cmd, **kw):
    return subprocess.run(cmd, capture_output=True, text=True, **kw)

def wp(*args, timeout=300):
    r = run([wrapper, f"--path={WP}"] + list(args), timeout=timeout)
    if r.returncode != 0:
        print("WP FAIL", args, r.stdout[-300:], r.stderr[-300:],
              flush=True)
    return r

def get(path):
    try:
        with urllib.request.urlopen(BASE + path, timeout=30) as r:
            return r.status, r.read().decode("utf-8", "replace")
    except urllib.error.HTTPError as e:
        return e.code, e.read().decode("utf-8", "replace")

def variants(value):
    g = f"{value:,}"
    fa = str.maketrans("0123456789", "۰۱۲۳۴۵۶۷۸۹")
    return {str(value), g, g.replace(",", " "),
            g.replace(",", "٬"), str(value).translate(fa),
            g.translate(fa).replace(",", "٬")}

RESULTS = []
def record(name, ok, detail=""):
    RESULTS.append((name, ok))
    print(f"[{'PASS' if ok else 'FAIL'}] {name} — {detail}",
          flush=True)

PRECLEAN = r"""<?php
global $wpdb;
$ids = $wpdb->get_col("SELECT ID FROM {$wpdb->posts} "
    . "WHERE post_title LIKE 'JaamFix7%'");
foreach ($ids as $id) { wp_delete_post((int) $id, true); }
$term = get_term_by('slug', 'jaam-fix7-cat', 'product_cat');
if ($term) { wp_delete_term($term->term_id, 'product_cat'); }
delete_option('widget_woocommerce_price_filter');
delete_option('widget_woocommerce_products');
$sidebars = get_option('sidebars_widgets', []);
unset($sidebars['jaamstore-widgets']);
update_option('sidebars_widgets', $sidebars);
delete_transient('wc_products_onsale');
foreach (['bacs', 'cod', 'cheque'] as $gw) {
    delete_option("woocommerce_{$gw}_settings");
}
$seller = get_user_by('login', 'jaamfix7seller');
if ($seller) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($seller->ID);
}
echo wp_count_posts('product')->publish;
"""

SEED = r"""<?php
$cat = wp_insert_term('JaamFix7Cat', 'product_cat',
    ['slug' => 'jaam-fix7-cat']);
$cat_id = is_array($cat) ? $cat['term_id'] : 0;
function jaam_fix7_product($name, $regular, $sale, $mode, $cat_id) {
    $p = new WC_Product_Simple();
    $p->set_name($name); $p->set_status('publish');
    $p->set_regular_price((string) $regular);
    if ($sale) { $p->set_sale_price((string) $sale); }
    $p->set_price((string) ($sale ?: $regular));
    $p->set_category_ids([$cat_id]);
    $id = $p->save();
    update_post_meta($id, '_jaam_price_mode', $mode);
    return $id;
}
$inquiry = jaam_fix7_product('JaamFix7Inquiry', 765432109,
    765432100, 'inquiry', $cat_id);
update_post_meta($inquiry, '_sold_individually', 'yes');
$normal = jaam_fix7_product('JaamFix7Normal', 12345000, 0,
    'fixed', $cat_id);
jaam_fix7_product('JaamFix7Cheap', 100000, 0, 'fixed', $cat_id);
jaam_fix7_product('JaamFix7SaleNormal', 20000000, 15000000,
    'fixed', $cat_id);
$v = new WC_Product_Variable();
$v->set_name('JaamFix7Variable'); $v->set_status('publish');
$v->set_category_ids([$cat_id]);
$attr = new WC_Product_Attribute();
$attr->set_name('size'); $attr->set_options(['S', 'L']);
$attr->set_visible(true); $attr->set_variation(true);
$v->set_attributes([$attr]);
$vid = $v->save();
update_post_meta($vid, '_jaam_price_mode', 'inquiry');
$var = new WC_Product_Variation();
$var->set_parent_id($vid); $var->set_status('publish');
$var->set_attributes(['size' => 'S']);
$var->set_regular_price('765432109');
$var->set_price('765432109');
$var_id = $var->save();
$g = new WC_Product_Grouped();
$g->set_name('JaamFix7Grouped'); $g->set_status('publish');
$g->set_children([$inquiry, $normal]);
$gid = $g->save();
$page = wp_insert_post(['post_type' => 'page',
    'post_status' => 'publish', 'post_title' => 'JaamFix7Classic',
    'post_name' => 'jaam-fix7-classic',
    'post_content' => '[products category="jaam-fix7-cat" '
        . 'orderby="price" order="desc" limit="10"]'
        . '[products category="jaam-fix7-cat" on_sale="true" '
        . 'limit="10"]']);
update_option('widget_woocommerce_price_filter',
    [2 => ['title' => 'JaamPriceFilter'], '_multiwidget' => 1]);
update_option('widget_woocommerce_products', [
    2 => ['title' => 'JaamProductsPrice', 'number' => 10,
        'show' => '', 'orderby' => 'price', 'order' => 'desc',
        'hide_free' => 0],
    3 => ['title' => 'JaamProductsOnsale', 'number' => 10,
        'show' => 'onsale', 'orderby' => 'date',
        'order' => 'desc', 'hide_free' => 0],
    '_multiwidget' => 1]);
$sidebars = get_option('sidebars_widgets', []);
$sidebars['jaamstore-widgets'] = ['woocommerce_price_filter-2',
    'woocommerce_products-2', 'woocommerce_products-3'];
update_option('sidebars_widgets', $sidebars);
delete_transient('wc_products_onsale');
// Fix7: hidden product (visibility as terms only, Woo
// writes no _visibility meta), bacs on (others off so
// checkout really uses bacs), seller user for wc/v3.
$hidden = jaam_fix7_product('JaamFix7Hidden', 876543210, 876543200,
    'fixed', $cat_id);
$hp = wc_get_product($hidden);
$hp->set_catalog_visibility('hidden'); $hp->save();
$hidden_terms = wp_get_object_terms($hidden,
    'product_visibility', ['fields' => 'slugs']);
$hidden_meta = get_post_meta($hidden, '_visibility', true);
update_option('woocommerce_bacs_settings',
    ['enabled' => 'yes', 'title' => 'BACS',
     'description' => 'probe', 'instructions' => 'probe']);
foreach (['cod', 'cheque'] as $gw) {
    $opt = get_option("woocommerce_{$gw}_settings", []);
    $opt['enabled'] = 'no';
    update_option("woocommerce_{$gw}_settings", $opt);
}
$seller = get_user_by('login', 'jaamfix7seller');
if ($seller) {
    wp_set_password('__SELLER_PASS__', $seller->ID);
    $seller->set_role('jaam_shop_manager');
    $seller_id = $seller->ID;
} else {
    $seller_id = wp_insert_user([
        'user_login' => 'jaamfix7seller',
        'user_pass' => '__SELLER_PASS__',
        'user_email' => 'seller@example.test',
        'role' => 'jaam_shop_manager']);
}
global $wpdb;
$lookup = $wpdb->get_var($wpdb->prepare(
    "SELECT min_price FROM {$wpdb->wc_product_meta_lookup} "
    . "WHERE product_id = %d", $inquiry));
echo json_encode(['inquiry' => $inquiry, 'normal' => $normal,
    'variable' => $vid, 'variation' => $var_id,
    'grouped' => $gid, 'page' => $page, 'cat' => $cat_id,
    'hidden' => $hidden, 'hidden_terms' => $hidden_terms,
    'hidden_meta' => $hidden_meta, 'seller_id' => $seller_id,
    'lookup_min' => $lookup]);
"""

def main():
    if os.path.exists(MARKER):
        print("marker exists; abort"); return 2
    open(MARKER, "w").write("fix7\n")
    theme_link = os.path.join(WP, "wp-content/themes/jaamstore")
    core_link = os.path.join(WP, "wp-content/plugins/jaamstore-core")
    old_theme = os.path.expanduser("~/workspace/jaamstore-theme")
    try:
        # Pre-clean interrupted run, back to 6 real products,
        # core inactive; this cleaned state is the backup.
        for link, target in (
                (theme_link, os.path.join(
                    REPO, "wp-content/themes/jaamstore")),
                (core_link, os.path.join(
                    REPO, "wp-content/plugins/jaamstore-core"))):
            if os.path.lexists(link):
                os.unlink(link)
            os.symlink(target, link)
        wp("plugin", "activate", "jaamstore-core")
        open("/tmp/jaam-fix7-preclean.php", "w").write(PRECLEAN)
        r = wp("eval-file", "/tmp/jaam-fix7-preclean.php")
        print("preclean published=", r.stdout.strip(), flush=True)
        wp("plugin", "deactivate", "jaamstore-core")
        dump = run([os.path.join(
            WT, "runtime/mariadb/bin/mariadb-dump"),
            "-h", "127.0.0.1", "-P", "3307", "-u", env["DB_USER"],
            f"-p{env['DB_PASS']}", env["DB_NAME"]], timeout=300)
        assert dump.returncode == 0, dump.stderr[-300:]
        open(BACKUP, "w").write(dump.stdout)
        print(f"backup bytes={len(dump.stdout)}", flush=True)
        wp("plugin", "activate", "jaamstore-core")
        wp("theme", "activate", "jaamstore")
        seller_pass = secrets.token_urlsafe(24)
        open("/tmp/jaam-fix7-seed.php", "w").write(
            SEED.replace("__SELLER_PASS__", seller_pass))
        r = wp("eval-file", "/tmp/jaam-fix7-seed.php")
        ids = json.loads(r.stdout.strip().splitlines()[-1])
        print("seed", ids, flush=True)
        wp("jaam", "catalog", "reindex")
        start, streak = time.time(), 0
        while time.time() - start < 300 and not (
                streak >= 10 and time.time() - start >= 125):
            s, _ = get("/wp-json/jaamstore/v1")
            streak = streak + 1 if s == 200 else 0
            time.sleep(1)
        print(f"ready streak={streak} "
              f"waited={int(time.time()-start)}s", flush=True)
        iid, nid, hid = ids["inquiry"], ids["normal"], ids["hidden"]
        HP = 876543200  # hidden stored (sale) price
        def store(path):
            req = urllib.request.Request(BASE + path)
            try:
                with urllib.request.urlopen(req, timeout=30) as r:
                    body = r.read().decode("utf-8", "replace")
                    hdrs = {k.lower(): v for k, v in r.headers.items()}
                    status = r.status
            except urllib.error.HTTPError as e:
                body = e.read().decode("utf-8", "replace")
                hdrs = {k.lower(): v for k, v in e.headers.items()}
                status = e.code
            try:
                data = json.loads(body)
            except Exception:
                data = []
            got = [p.get("id") for p in data] \
                if isinstance(data, list) else []
            return status, hdrs.get("x-wp-total"), got
        record("hidden fixture terms-only",
               set(ids.get("hidden_terms") or []) == {
                   "exclude-from-catalog",
                   "exclude-from-search"}
               and not ids.get("hidden_meta"),
               f"terms={ids.get('hidden_terms')} "
               f"meta={ids.get('hidden_meta')!r}")
        probes, totals = [], []
        for x in (HP - 1, HP, HP + 1):
            for param in ("min_price", "max_price"):
                st, tot, got = store(
                    "/wp-json/wc/store/v1/products"
                    f"?include={hid}&{param}={x}")
                probes.append(hid in got); totals.append(tot)
        lo, hi, seen, btot = 0, 2 ** 31, 0, set()
        for _ in range(31):
            mid = (lo + hi) // 2
            st, tot, got = store(
                "/wp-json/wc/store/v1/products"
                f"?include={hid}&min_price={max(1, mid)}")
            btot.add(tot)
            if hid in got:
                seen += 1; lo = mid + 1
            else:
                hi = mid
        record("store hidden min/max+binary oracle zero",
               not any(probes) and seen == 0
               and totals == ["0"] * 6 and btot == {"0"},
               f"probe_present={probes} totals={totals} "
               f"binary_seen={seen}/31 binary_totals={btot}")
        st, tot, got = store(
            "/wp-json/wc/store/v1/products"
            f"?include={hid},{nid}&orderby=price&order=asc")
        record("store hidden orderby=price oracle",
               hid not in got and nid in got and tot == "1",
               f"ids={got} total={tot}")
        sale = {}
        for v in ("true", "false"):
            st, tot, got = store(
                "/wp-json/wc/store/v1/products"
                f"?include={hid}&on_sale={v}")
            sale[v] = (got, tot)
        record("store hidden on_sale oracle",
               sale == {"true": ([], "0"), "false": ([], "0")},
               f"on_sale={sale}")
        st, tot, got = store(
            "/wp-json/wc/store/v1/products"
            f"?min_price={HP}&max_price={HP}&per_page=100")
        record("store hidden exact-range header kept",
               hid not in got and tot is not None,
               f"ids={got} total={tot}")
        st, tot, got = store(
            "/wp-json/wc/store/v1/products"
            f"?include={nid}&min_price=1&orderby=price")
        record("store normal present",
               nid in got and tot == "1",
               f"ids={got} total={tot}")
        lines = [f"[{'PASS' if ok else 'FAIL'}] {n}"
                 for n, ok in RESULTS]
        lines.append(f"{sum(ok for _, ok in RESULTS)}"
                     f"/{len(RESULTS)} PASS")
        open(os.path.join(OUTDIR, "live-targeted.txt"),
             "w").write("\n".join(lines) + "\n")
        if os.environ.get("JAAM_FIX7_TARGETED_ONLY"):
            return 0 if all(ok for _, ok in RESULTS) else 1
        # Hidden fixture served the targeted SQL proof; it
        # is not catalog-indexed (by design), so remove it
        # before the full probe whose backfill scenarios
        # assert published == index counts.
        wp("post", "delete", str(ids["hidden"]), "--force")
        wp("jaam", "catalog", "reindex")
        probe_env = dict(os.environ, JAAM_LIVE_BASE=BASE,
            JAAM_LIVE_USER=env.get("ADMIN_USER", "reza"),
            JAAM_LIVE_PASS=env["ADMIN_PASS"],
            JAAM_LIVE_INQUIRY_ID=str(iid),
            JAAM_LIVE_NORMAL_ID=str(nid),
            JAAM_LIVE_WP_CLI=wrapper, JAAM_LIVE_WP_PATH=WP,
            JAAM_LIVE_SELLER_USER="jaamfix7seller",
            JAAM_LIVE_SELLER_PASS=seller_pass,
            JAAM_LIVE_ALLOW_DESTRUCTIVE="1")
        r = subprocess.run(
            [sys.executable,
             os.path.join(REPO, "tests/live/phase3-live-probe.py"),
             "--mutate", "--all-scenarios", "--destructive"],
            capture_output=True, text=True, env=probe_env,
            timeout=3600)
        open(os.path.join(OUTDIR, "live-output.txt"),
             "w").write(r.stdout + r.stderr)
        print("\n".join(r.stdout.strip().splitlines()[-3:]),
              flush=True)
        print("probe rc", r.returncode, flush=True)
        return 0 if all(ok for _, ok in RESULTS) \
            and r.returncode == 0 else 1
    finally:
        if os.path.exists(BACKUP):
            with open(BACKUP) as fh:
                r = subprocess.run(
                    [os.path.join(WT, "runtime/mariadb/bin/mariadb"),
                     "-h", "127.0.0.1", "-P", "3307",
                     "-u", env["DB_USER"], f"-p{env['DB_PASS']}",
                     env["DB_NAME"]], stdin=fh,
                    capture_output=True, text=True, timeout=300)
            print("restore rc", r.returncode, flush=True)
        if os.path.lexists(core_link):
            os.unlink(core_link)
        if os.path.lexists(theme_link):
            os.unlink(theme_link)
        os.symlink(old_theme, theme_link)
        s, _ = get("/")
        r = wp("post", "list", "--post_type=product",
               "--post_status=publish", "--format=count")
        print(f"restored home={s} published={r.stdout.strip()}",
              flush=True)
        if os.path.exists(MARKER):
            os.unlink(MARKER)

if __name__ == "__main__":
    sys.exit(main())
