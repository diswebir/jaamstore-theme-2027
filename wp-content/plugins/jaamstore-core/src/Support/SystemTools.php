<?php
declare(strict_types=1);

namespace JaamStoreCore\Support;

/**
 * Tab-7 system tools (JS-P2-T20; fix-round-2 integration).
 *
 * Single canon for the tool names and hooks: the theme panel posts
 * AJAX `jaam_panel_tool` with tool ∈ {system_pages, clear_cache,
 * rebuild_index} (nonce + manage_options in the panel) and fires the
 * filter `jaam_panel_tool_{tool}`; core registers the handlers here.
 * `clear_cache` is the one name — the earlier `flush_cache` fixture
 * spelling is retired, never an alias.
 *
 * Fix round 3 (architect C4/C5, security §3.3): every tool run
 * is audited (system_tool_run intent before, completion after,
 * both checked — an unauditable run does not start, and a run
 * whose completion row fails is reported as failed, never as a
 * clean success) and the handler checks the capability matrix
 * itself (system_pages_and_cache), not only the panel gate.
 *
 * Honesty rules: a handler returns a Persian summary string on
 * success or ['ok' => false, 'message' => …] on failure; the panel
 * turns the failure shape into an error response, never a fake
 * «انجام شد». Existing system pages are never overwritten (block
 * cart/checkout replacement needs its own report + confirmation,
 * phase 1); only missing pages are created empty. Phase 3
 * (integration E): rebuild_index starts the real catalog
 * backfill through CatalogWiring and reports its progress;
 * without a wired service in this request it says exactly that.
 */
final class SystemTools
{
    /** @var list<string> */
    public const TOOLS = ['system_pages', 'clear_cache', 'rebuild_index'];

    public static function register(): void
    {
        if (!function_exists('add_filter')) {
            return;
        }
        foreach (self::TOOLS as $tool) {
            add_filter('jaam_panel_tool_' . $tool,
                [self::class, 'run' . str_replace(' ', '', ucwords(str_replace('_', ' ', $tool)))]);
        }
        // Catalog-health display contract (phase 3 fix D): the
        // theme tools tab reads unknown-brand rows through this
        // filter; index-table access stays in core.
        add_filter('jaam_catalog_unknown_brand',
            [self::class, 'unknownBrandRows'], 10, 2);
    }

    /**
     * Create/complete WooCommerce system pages. Missing pages are
     * created published and empty (classic shortcode content for
     * cart/checkout/my-account, no test product/article); existing
     * pages keep their content untouched and are only reported.
     *
     * @return string|array{ok:false,message:string}
     */
    public static function runSystemPages(mixed $ignored = null): string|array
    {
        return self::auditedRun('system_pages', static fn (): string|array => self::runSystemPagesImpl());
    }

    private static function runSystemPagesImpl(): string|array
    {
        if (!function_exists('wc_get_page_id') || !function_exists('wp_insert_post')) {
            return ['ok' => false, 'message' => 'ووکامرس در دسترس نیست؛ برگه سیستمی ساخته نشد.'];
        }
        // Key is the Woo page key; slug is the public path. They differ
        // for myaccount -> my-account (closure G probe T19: created
        // page 404'd at /my-account/ when the key was used as slug).
        $pages = [
            'shop' => ['فروشگاه', 'woocommerce_shop_page_id', '', 'shop'],
            'cart' => ['سبد خرید', 'woocommerce_cart_page_id', '[woocommerce_cart]', 'cart'],
            'checkout' => ['تسویه حساب', 'woocommerce_checkout_page_id', '', 'checkout'],
            'myaccount' => ['حساب کاربری', 'woocommerce_myaccount_page_id', '[woocommerce_my_account]', 'my-account'],
        ];
        $created = $existing = $failed = $repaired = $adopted = [];
        foreach ($pages as $key => [$title, $option, $content, $slug]) {
            $id = (int) wc_get_page_id($key);
            $post = $id > 0 && function_exists('get_post') ? get_post($id) : null;
            $slugOwner = function_exists('get_page_by_path')
                ? get_page_by_path($slug, OBJECT, 'page') : null;
            $ownerId = is_object($slugOwner) ? (int) ($slugOwner->ID ?? 0) : 0;
            if ($id > 0 && is_object($post) && 'trash' !== ($post->post_status ?? '')) {
                // Slug self-heal (fix round 6): an assigned
                // page at the wrong slug 404s its canonical
                // path forever. Repair slug+publish when the
                // slug is free; a slug owned by ANOTHER page
                // is an honest conflict — neither page is
                // overwritten. Missing post_name (unit fake)
                // is unknown, not wrong.
                $postName = $post->post_name ?? null;
                if (null !== $postName && $slug !== (string) $postName) {
                    if ($ownerId > 0 && $ownerId !== $id) {
                        $failed[] = $title . ' (نشانی /' . $slug
                            . '/ در اختیار برگه دیگری است)';
                        continue;
                    }
                    if (function_exists('wp_update_post')
                        && wp_update_post(['ID' => $id,
                            'post_name' => $slug,
                            'post_status' => 'publish'])) {
                        $repaired[] = $title;
                    } else {
                        $failed[] = $title;
                    }
                    continue;
                }
                if ('publish' !== ($post->post_status ?? 'publish')
                    && function_exists('wp_update_post')) {
                    wp_update_post(['ID' => $id,
                        'post_status' => 'publish']);
                    $repaired[] = $title;
                    continue;
                }
                $existing[] = $title;
                continue;
            }
            // Assigned page missing/trashed but the slug is
            // owned by an unassigned published page: adopt
            // it (option only, content untouched) instead of
            // creating a slug-2 duplicate.
            if ($ownerId > 0 && is_object($slugOwner)
                && 'publish' === ($slugOwner->post_status ?? '')) {
                if (function_exists('update_option')) {
                    update_option($option, $ownerId);
                }
                $adopted[] = $title;
                continue;
            }
            if ($ownerId > 0) {
                $failed[] = $title . ' (نشانی /' . $slug
                    . '/ در اختیار برگه دیگری است)';
                continue;
            }
            $newId = wp_insert_post([
                'post_title' => $title,
                'post_name' => $slug,
                'post_content' => $content,
                'post_status' => 'publish',
                'post_type' => 'page',
            ], true);
            if (!is_int($newId) || $newId <= 0) {
                $failed[] = $title;
                continue;
            }
            if (function_exists('update_option')) {
                update_option($option, $newId);
            }
            $created[] = $title;
        }
        // Phase 5 E: daily-price system page (00/03 reserved slug,
        // template-daily-price.php). Create published+empty when
        // absent, adopt a published page at the slug and wire the
        // template meta only — content is never overwritten; a
        // draft/trashed slug owner is an honest conflict.
        $dailyTitle = 'قیمت روز';
        $dailyOwner = function_exists('get_page_by_path')
            ? get_page_by_path('daily-price', OBJECT, 'page') : null;
        $dailyId = is_object($dailyOwner)
            ? (int) ($dailyOwner->ID ?? 0) : 0;
        if ($dailyId > 0
            && 'publish' === ($dailyOwner->post_status ?? '')) {
            if (function_exists('update_post_meta')) {
                update_post_meta($dailyId, '_wp_page_template',
                    'page-templates/template-daily-price.php');
            }
            $adopted[] = $dailyTitle;
        } elseif ($dailyId > 0) {
            $failed[] = $dailyTitle
                . ' (نشانی /daily-price/ در اختیار برگه دیگری است)';
        } else {
            $newDailyId = wp_insert_post([
                'post_title' => $dailyTitle,
                'post_name' => 'daily-price',
                'post_content' => '',
                'post_status' => 'publish',
                'post_type' => 'page',
            ], true);
            if (!is_int($newDailyId) || $newDailyId <= 0) {
                $failed[] = $dailyTitle;
            } else {
                if (function_exists('update_post_meta')) {
                    update_post_meta($newDailyId, '_wp_page_template',
                        'page-templates/template-daily-price.php');
                }
                $created[] = $dailyTitle;
            }
        }
        // Phase 6 doc 02/03: compare + wishlist + tracing system
        // pages (00/03 reserved slugs), same adopt/create rule.
        foreach ([
            ['compare', 'مقایسه محصولات',
             'page-templates/template-compare.php'],
            ['wishlist', 'علاقه‌مندی‌ها',
             'page-templates/template-wishlist.php'],
            ['tracing', 'پیگیری سفارش',
             'page-templates/template-tracing.php'],
        ] as [$slug, $title, $template]) {
            $owner = function_exists('get_page_by_path')
                ? get_page_by_path($slug, OBJECT, 'page') : null;
            $ownerId = is_object($owner) ? (int) ($owner->ID ?? 0) : 0;
            if ($ownerId > 0 && 'publish' === ($owner->post_status ?? '')) {
                if (function_exists('update_post_meta')) {
                    update_post_meta($ownerId, '_wp_page_template',
                        $template);
                }
                $adopted[] = $title;
            } elseif ($ownerId > 0) {
                $failed[] = $title
                    . ' (نشانی /' . $slug . '/ در اختیار برگه دیگری است)';
            } else {
                $newId = wp_insert_post([
                    'post_title' => $title,
                    'post_name' => $slug,
                    'post_content' => '',
                    'post_status' => 'publish',
                    'post_type' => 'page',
                ], true);
                if (!is_int($newId) || $newId <= 0) {
                    $failed[] = $title;
                } else {
                    if (function_exists('update_post_meta')) {
                        update_post_meta($newId, '_wp_page_template',
                            $template);
                    }
                    $created[] = $title;
                }
            }
        }
        if ([] !== $failed) {
            return ['ok' => false, 'message' => 'ساخت/ترمیم این برگه‌ها انجام نشد: '
                . implode('، ', $failed)
                . '. هیچ برگه‌ای بازنویسی نشد؛ تعارض نشانی را دستی حل کنید.'];
        }
        $parts = [];
        if ([] !== $created) {
            $parts[] = 'ساخته شد: ' . implode('، ', $created);
        }
        if ([] !== $existing) {
            $parts[] = 'از قبل بود و دست نخورد: ' . implode('، ', $existing);
        }
        if ([] !== $repaired) {
            $parts[] = 'نشانی/انتشارش ترمیم شد: ' . implode('، ', $repaired);
        }
        if ([] !== $adopted) {
            $parts[] = 'برگه موجود با همان نشانی پذیرفته شد: '
                . implode('، ', $adopted);
        }
        return 'برگه‌های سیستمی — ' . implode('؛ ', $parts) . '.';
    }

    /**
     * Clear our own counter/search caches: picker search transients
     * (jaam_search_*), the SKU-health cache and the object cache.
     * Phase-6 order counters do not exist yet and are not claimed.
     *
     * @return string|array{ok:false,message:string}
     */
    public static function runClearCache(mixed $ignored = null): string|array
    {
        return self::auditedRun('clear_cache', static fn (): string|array => self::runClearCacheImpl());
    }

    private static function runClearCacheImpl(): string|array
    {
        $removed = self::deleteSearchTransients();
        if (function_exists('delete_transient')) {
            delete_transient('jaam_sku_health_cache');
        }
        // Phase 3 fix round 1: catalog result/facet cache
        // invalidates by generation bump on EVERY scope x
        // every family via CacheCatalog::clearAll() (the old
        // all-scope-only bump left brand/category-scoped
        // entries stale); expired transient-ledger rows are
        // purged; live entries stay registered.
        $cache = class_exists('JaamStoreCore\\Catalog\\CatalogWiring')
            ? \JaamStoreCore\Catalog\CatalogWiring::cache() : null;
        if (null !== $cache) {
            $cache->clearAll();
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (is_object($wpdb) && method_exists($wpdb, 'query')) {
            $prefix = (string) ($wpdb->prefix ?? 'wp_');
            $wpdb->query("DELETE FROM `{$prefix}jaam_transient_ledger`"
                . ' WHERE expires_at <= UTC_TIMESTAMP()');
        }
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        return 'کش پاک شد: ' . self::fa($removed) . ' کش جستجوی انتخابگر و کش سلامت SKU حذف شد'
            . ' و در بازدید بعدی دوباره ساخته می‌شود.';
    }

    /**
     * Catalog index rebuild (phase 3, integration E): starts the
     * chunked backfill through the wired IndexService and reports
     * done/total; the picker search cache is cleared too. Without
     * a wired service (degrade / stub process) it recounts and
     * says the backfill did not start — never a fake rebuild.
     *
     * @return string|array{ok:false,message:string}
     */
    public static function runRebuildIndex(mixed $ignored = null): string|array
    {
        return self::auditedRun('rebuild_index', static fn (): string|array => self::runRebuildIndexImpl());
    }

    private static function runRebuildIndexImpl(): string|array
    {
        $removed = self::deleteSearchTransients();
        $products = 0;
        $categories = 0;
        if (function_exists('wp_count_posts')) {
            $counts = wp_count_posts('product');
            $products = is_object($counts) ? (int) ($counts->publish ?? 0) : 0;
        }
        if (function_exists('wp_count_terms')) {
            $terms = wp_count_terms(['taxonomy' => 'product_cat', 'hide_empty' => false]);
            $categories = is_int($terms) ? $terms : 0;
        }
        if (function_exists('update_option')) {
            update_option('jaam_search_index_rebuilt_at', time(), false);
        }
        $service = class_exists('JaamStoreCore\\Catalog\\CatalogWiring')
            ? \JaamStoreCore\Catalog\CatalogWiring::service() : null;
        if (null === $service) {
            return 'کش جستجو پاک شد (' . self::fa($removed) . ' مورد) و کاتالوگ شمرده شد: '
                . self::fa($products) . ' محصول منتشرشده و ' . self::fa($categories) . ' دسته. '
                . 'سرویس ایندکس کاتالوگ در این درخواست ثبت نشده است و '
                . 'بازسازی ایندکس شروع نشد.';
        }
        $result = $service->backfill()->start();
        $status = $service->backfill()->status();
        $started = !empty($result['started']);
        return 'کش جستجو پاک شد (' . self::fa($removed) . ' مورد). '
            . 'ایندکس کاتالوگ: ' . self::fa((int) $status['done']) . ' از ' . self::fa((int) $status['total'])
            . ' محصول؛ ' . ($started
                ? 'بازسازی ایندکس شروع شد و در پس‌زمینه ادامه پیدا می‌کند.'
                : 'بازسازی ایندکس از قبل در حال اجراست.');
    }

    /**
     * Unknown-brand products from the index (brand_key IS NULL),
     * for the tools-tab health list. Fail-soft before the index
     * table exists.
     *
     * @return array{rows:list<array{product_id:int,title:string}>,total:int}
     */
    public static function unknownBrandRows(mixed $ignored = null, mixed $limit = 50): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_results')
            || !method_exists($wpdb, 'get_var') || !method_exists($wpdb, 'prepare')) {
            return ['rows' => [], 'total' => 0];
        }
        $table = (string) ($wpdb->prefix ?? 'wp_') . 'jaam_catalog_index';
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
            return ['rows' => [], 'total' => 0];
        }
        $total = (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE brand_key IS NULL");
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT product_id FROM `{$table}` WHERE brand_key IS NULL"
            . ' ORDER BY product_id ASC LIMIT %d',
            max(1, min(200, (int) $limit))));
        $out = [];
        foreach ((array) $rows as $row) {
            if (is_object($row)) {
                $id = (int) $row->product_id;
                $out[] = ['product_id' => $id,
                    'title' => function_exists('get_the_title')
                        ? (string) get_the_title($id) : ''];
            }
        }
        return ['rows' => $out, 'total' => $total];
    }

    /** Delete jaam_search_* transients; returns how many rows went. */
    private static function deleteSearchTransients(): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')
            || !method_exists($wpdb, 'prepare') || !isset($wpdb->options)) {
            return 0;
        }
        $like = method_exists($wpdb, 'esc_like')
            ? $wpdb->esc_like('_transient_jaam_search_') . '%'
            : '_transient_jaam_search_%';
        $timeoutLike = method_exists($wpdb, 'esc_like')
            ? $wpdb->esc_like('_transient_timeout_jaam_search_') . '%'
            : '_transient_timeout_jaam_search_%';
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $like));
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $timeoutLike));
        return is_int($deleted) ? $deleted : 0;
    }

    /**
     * Capability + audit wrapper for one tool run. Intent audit
     * is fail-closed; completion audit failure turns the result
     * into an explicit failure (the tool may have run — the
     * message says so — but it is never reported unaudited-clean).
     *
     * @param callable():string|array{ok:false,message:string} $run
     * @return string|array{ok:false,message:string}
     */
    private static function auditedRun(string $tool, callable $run): string|array
    {
        // Actor-0 contract (fix round 4, architect D3 /
        // security §3.5): in a real WordPress process a tool
        // NEVER runs without a logged-in, capability-checked,
        // audited actor — a future cron/CLI/filter caller with
        // user 0 inherits a refusal, not a silent unaudited
        // run. The only actor-less path left is a process
        // with no WordPress at all (no add_filter /
        // get_current_user_id), where the impl's honest
        // failure shapes stay unit-reachable and nothing real
        // can execute anyway. Missing core classes in WP are
        // likewise fail-closed, never an unaudited run.
        $wpPresent = function_exists('add_filter')
            || function_exists('get_current_user_id');
        if (self::actorId() <= 0) {
            if (!$wpPresent) {
                return $run();
            }
            if (class_exists('JaamStoreCore\\Roles\\AuditLog')) {
                \JaamStoreCore\Roles\AuditLog::recordRejection('system_tool_run',
                    0, ['tool' => $tool, 'phase' => 'rejected',
                        'reason' => 'no_actor'], 'system_tool');
            }
            return ['ok' => false, 'message' => 'ابزارهای سیستم بدون کاربر واردشده اجرا نمی‌شوند؛ چیزی اجرا نشد.'];
        }
        if (!class_exists('JaamStoreCore\\Roles\\CapabilityMatrix')
            || !class_exists('JaamStoreCore\\Roles\\AuditLog')) {
            return ['ok' => false, 'message' => 'بخش حسابرسی افزونه در دسترس نیست و ابزار برای امنیت اجرا نشد.'];
        }
        if (!\JaamStoreCore\Roles\CapabilityMatrix::currentUserAllows('system_pages_and_cache')) {
            \JaamStoreCore\Roles\AuditLog::recordRejection('system_tool_run',
                self::actorId(), ['tool' => $tool, 'phase' => 'rejected',
                    'reason' => 'forbidden'], 'system_tool');
            return ['ok' => false, 'message' => 'شما اجازه اجرای ابزارهای سیستم را ندارید؛ چیزی اجرا نشد.'];
        }
        if (!\JaamStoreCore\Roles\AuditLog::recordChecked('system_tool_run',
                self::actorId(), ['tool' => $tool, 'phase' => 'intent'], 'system_tool')) {
            return ['ok' => false, 'message' => 'ثبت گزارش حسابرسی انجام نشد و ابزار برای امنیت اجرا نشد؛ دوباره تلاش کنید.'];
        }
        $result = $run();
        $ok = is_string($result);
        $audited = \JaamStoreCore\Roles\AuditLog::recordChecked('system_tool_run',
            self::actorId(), ['tool' => $tool, 'phase' => 'completion',
                'ok' => $ok], 'system_tool');
        if (!$audited && $ok) {
            return ['ok' => false, 'message' => 'ابزار اجرا شد ولی ثبت گزارش حسابرسی آن انجام نشد؛ نتیجه را بررسی و سلامت دیتابیس را چک کنید.'];
        }
        return $result;
    }

    /** Persian digits for seller-facing counts (tools tab). */
    private static function fa(int $value): string
    {
                $digits = (string) $value;
        if (is_int($value) && $value >= 1000) {
            $digits = number_format($value, 0, '.', '٬');
        }
        return strtr($digits, [
            '0' => '۰', '1' => '۱', '2' => '۲', '3' => '۳', '4' => '۴',
            '5' => '۵', '6' => '۶', '7' => '۷', '8' => '۸', '9' => '۹',
        ]);
    }

    private static function actorId(): int
    {
        return function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
    }
}
