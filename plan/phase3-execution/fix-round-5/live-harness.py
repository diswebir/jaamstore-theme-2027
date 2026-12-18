#!/usr/bin/env python3
"""Fix round 5 live harness: pre-clean interrupted state,
marker, DB backup, symlink swap, seed classic fixtures,
targeted grep checks, full probe once, DB+symlink restore.
Secrets from wordpress-test/.env, never printed."""
import json, os, re, subprocess, sys, time
import urllib.error, urllib.request

REPO = os.path.expanduser("~/workspace/jaamstore-muse-edite")
WT = os.path.expanduser("~/workspace/wordpress-test")
WP = os.path.join(WT, "wordpress")
PHP = os.path.join(WT, "runtime/php/php")
BASE = "http://127.0.0.1:8080"
MARKER = "/tmp/jaam-live-owner"
BACKUP = "/tmp/jaam-fix5-backup.sql"
OUTDIR = os.path.join(REPO, "plan/phase3-execution/fix-round-5")
PRICE, SALE, NORMAL_PRICE = 765432109, 765432100, 12345000

env = {}
for line in open(os.path.join(WT, ".env")):
    if "=" in line:
        k, v = line.strip().split("=", 1)
        env[k] = v.strip("'\"")
wrapper = "/tmp/wp-jaam-fix5"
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
    . "WHERE post_title LIKE 'JaamFix5%'");
foreach ($ids as $id) { wp_delete_post((int) $id, true); }
$term = get_term_by('slug', 'jaam-fix5-cat', 'product_cat');
if ($term) { wp_delete_term($term->term_id, 'product_cat'); }
delete_option('widget_woocommerce_price_filter');
delete_option('widget_woocommerce_products');
$sidebars = get_option('sidebars_widgets', []);
unset($sidebars['jaamstore-widgets']);
update_option('sidebars_widgets', $sidebars);
delete_transient('wc_products_onsale');
echo wp_count_posts('product')->publish;
"""

SEED = r"""<?php
$cat = wp_insert_term('JaamFix5Cat', 'product_cat',
    ['slug' => 'jaam-fix5-cat']);
$cat_id = is_array($cat) ? $cat['term_id'] : 0;
function jaam_fix5_product($name, $regular, $sale, $mode, $cat_id) {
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
$inquiry = jaam_fix5_product('JaamFix5Inquiry', 765432109,
    765432100, 'inquiry', $cat_id);
update_post_meta($inquiry, '_sold_individually', 'yes');
$normal = jaam_fix5_product('JaamFix5Normal', 12345000, 0,
    'fixed', $cat_id);
jaam_fix5_product('JaamFix5Cheap', 100000, 0, 'fixed', $cat_id);
jaam_fix5_product('JaamFix5SaleNormal', 20000000, 15000000,
    'fixed', $cat_id);
$v = new WC_Product_Variable();
$v->set_name('JaamFix5Variable'); $v->set_status('publish');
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
$g->set_name('JaamFix5Grouped'); $g->set_status('publish');
$g->set_children([$inquiry, $normal]);
$gid = $g->save();
$page = wp_insert_post(['post_type' => 'page',
    'post_status' => 'publish', 'post_title' => 'JaamFix5Classic',
    'post_name' => 'jaam-fix5-classic',
    'post_content' => '[products category="jaam-fix5-cat" '
        . 'orderby="price" order="desc" limit="10"]'
        . '[products category="jaam-fix5-cat" on_sale="true" '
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
global $wpdb;
$lookup = $wpdb->get_var($wpdb->prepare(
    "SELECT min_price FROM {$wpdb->wc_product_meta_lookup} "
    . "WHERE product_id = %d", $inquiry));
echo json_encode(['inquiry' => $inquiry, 'normal' => $normal,
    'variable' => $vid, 'variation' => $var_id,
    'grouped' => $gid, 'page' => $page, 'cat' => $cat_id,
    'lookup_min' => $lookup]);
"""

def main():
    if os.path.exists(MARKER):
        print("marker exists; abort"); return 2
    open(MARKER, "w").write("fix5\n")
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
        open("/tmp/jaam-fix5-preclean.php", "w").write(PRECLEAN)
        r = wp("eval-file", "/tmp/jaam-fix5-preclean.php")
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
        open("/tmp/jaam-fix5-seed.php", "w").write(SEED)
        r = wp("eval-file", "/tmp/jaam-fix5-seed.php")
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
        iid, nid = ids["inquiry"], ids["normal"]
        bad = variants(PRICE) | variants(SALE)
        def hits(html):
            return sorted(v for v in bad if v in html)
        s, html = get("/shop/?s=JaamFix5Inquiry")
        record("shop HTML grep", s == 200 and not hits(html)
               and "قیمت استعلامی" in html
               and f"post-{iid}" in html,
               f"status={s} hits={hits(html)}")
        s, html = get(f"/?post_type=product&p={iid}")
        ld = re.findall(r'application/ld\+json">(.*?)</script>',
                        html, re.S)
        record("single HTML+JSON-LD grep", s == 200
               and not hits(html) and "قیمت استعلامی" in html
               and not any(v in b for v in bad for b in ld),
               f"status={s} hits={hits(html)} ld_blocks={len(ld)}")
        s, html = get(f"/?post_type=product&p={ids['variable']}")
        record("variable single grep",
               s == 200 and not hits(html),
               f"status={s} hits={hits(html)}")
        s, html = get(f"/?post_type=product&p={ids['grouped']}")
        record("grouped single grep",
               s == 200 and not hits(html),
               f"status={s} hits={hits(html)}")
        s, html = get("/product-category/jaam-fix5-cat/")
        maxes = re.findall(r'data-max="([0-9.]+)"', html)
        record("price-filter widget bounds", s == 200
               and not hits(html) and bool(maxes)
               and all(float(m) <= 15000000 for m in maxes)
               and "JaamPriceFilter" in html,
               f"status={s} hits={hits(html)} data_max={maxes}")
        s, html = get("/jaam-fix5-classic/")
        record("shortcode price/on_sale oracle", s == 200
               and f"post-{iid}" not in html
               and f"post-{nid}" in html and not hits(html),
               f"status={s} inquiry_in={f'post-{iid}' in html} "
               f"normal_in={f'post-{nid}' in html} "
               f"hits={hits(html)}")
        s, html = get("/jaam-fix5-classic/?orderby=price-desc")
        record("shortcode GET orderby oracle", s == 200
               and f"post-{iid}" not in html
               and f"post-{nid}" in html,
               f"status={s} inquiry_in={f'post-{iid}' in html}")
        s, html = get(f"/?post_type=product&p={nid}")
        def segment(title):
            i = html.find(title)
            return html[i:i + 4000] if i >= 0 else ""
        price_seg = segment("JaamProductsPrice")
        onsale_seg = segment("JaamProductsOnsale")
        record("products widget price/onsale oracle",
               s == 200 and bool(price_seg) and bool(onsale_seg)
               and "JaamFix5Inquiry" not in price_seg
               and "JaamFix5Inquiry" not in onsale_seg
               and "JaamFix5SaleNormal" in onsale_seg
               and any(v in html for v in variants(NORMAL_PRICE)),
               f"status={s} price_seg={bool(price_seg)} "
               f"onsale_seg={bool(onsale_seg)}")
        lines = [f"[{'PASS' if ok else 'FAIL'}] {n}"
                 for n, ok in RESULTS]
        lines.append(f"{sum(ok for _, ok in RESULTS)}"
                     f"/{len(RESULTS)} PASS")
        open(os.path.join(OUTDIR, "live-targeted.txt"),
             "w").write("\n".join(lines) + "\n")
        if os.environ.get("JAAM_FIX5_TARGETED_ONLY"):
            return 0 if all(ok for _, ok in RESULTS) else 1
        probe_env = dict(os.environ, JAAM_LIVE_BASE=BASE,
            JAAM_LIVE_USER=env.get("ADMIN_USER", "reza"),
            JAAM_LIVE_PASS=env["ADMIN_PASS"],
            JAAM_LIVE_INQUIRY_ID=str(iid),
            JAAM_LIVE_NORMAL_ID=str(nid),
            JAAM_LIVE_WP_CLI=wrapper, JAAM_LIVE_WP_PATH=WP,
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
