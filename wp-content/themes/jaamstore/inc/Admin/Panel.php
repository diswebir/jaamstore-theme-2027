<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Classic 7-tab «جم استور» dashboard (phase 2 step 1, §5–§7).
 * Presentation only: schema/values/save/CAS/revisions/import-export
 * are core domain (CoreOptions adapter); this class renders forms
 * from the schema, wires AJAX endpoints with nonce+capability, and
 * degrades with a Persian notice when core is absent — never fatal.
 *
 * Single-form architecture (fix round 1): each tab has ONE schema
 * form; the tab-5 price editor and tab-6 notification actions render
 * in slots OUTSIDE that form (do_action('jaam_panel_tab5_extra') /
 * ('jaam_panel_tab6_extra') after </form>), so their own admin-post
 * forms are siblings, never nested — nested forms are dropped by
 * the HTML parser and silently broke save/price/notification in a
 * real browser. Notification settings have exactly one editing UI:
 * the schema fields of tab 6; the slot only adds the test-email
 * action and placeholder guidance.
 */
final class Panel
{
    public const MENU_SLUG = 'jaamstore-panel';
    public const NONCE_ACTION = 'jaam_panel';
    public const PREVIEW_NONCE_ACTION = 'jaam_panel_preview';

    /**
     * Degraded-mode view caps, used ONLY when core (and therefore
     * CapabilityMatrix) is absent. With core present the matrix is
     * the single truth (fix round 3, architect C1): view caps are
     * derived from its view_dashboard / bulk_prices /
     * view_order_settings rows, never a second hand-written list.
     */
    public const VIEW_CAPABILITIES = [
        'manage_options', 'jaam_manage_storefront',
        'jaam_edit_prices', 'jaam_manage_orders',
    ];

    /** @return string[] capabilities that may open the dashboard */
    public static function viewCapabilities(): array
    {
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        if (!class_exists($matrix)) {
            return self::VIEW_CAPABILITIES;
        }
        $caps = ['manage_options'];
        foreach (['view_dashboard', 'bulk_prices', 'view_order_settings'] as $action) {
            $row = $matrix::matrix()[$action] ?? null;
            if (null !== $row && null !== ($row['seller'] ?? null)) {
                $caps[] = $row['seller'];
            }
        }
        return array_values(array_unique($caps));
    }

    public static function register(): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('script_loader_tag', [self::class, 'moduleTag'], 10, 2);
        add_action('wp_ajax_jaam_panel_save_tab', [self::class, 'ajaxSaveTab']);
        add_action('wp_ajax_jaam_panel_reset_tab', [self::class, 'ajaxResetTab']);
        add_action('wp_ajax_jaam_panel_reset_all', [self::class, 'ajaxResetAll']);
        add_action('wp_ajax_jaam_panel_flush_rewrite', [self::class, 'ajaxFlushRewrite']);
        add_action('wp_ajax_jaam_panel_rollback', [self::class, 'ajaxRollback']);
        add_action('wp_ajax_jaam_panel_export', [self::class, 'ajaxExport']);
        add_action('wp_ajax_jaam_panel_import_dry_run', [self::class, 'ajaxImportDryRun']);
        add_action('wp_ajax_jaam_panel_import_apply', [self::class, 'ajaxImportApply']);
        add_action('wp_ajax_jaam_panel_search_items', [self::class, 'ajaxSearchItems']);
        add_action('wp_ajax_jaam_panel_tool', [self::class, 'ajaxTool']);
        add_action('wp_ajax_jaam_panel_tab5_extra', [self::class, 'ajaxTab5Extra']);
        add_action('wp_ajax_jaam_panel_tab', [self::class, 'ajaxTabPanel']);
        add_action('wp_ajax_jaam_panel_dismiss_migration', [self::class, 'ajaxDismissMigration']);
    }

    public static function menu(): void
    {
        // Menu capability is 'read' on purpose: a single menu cap
        // cannot express "admin OR seller", and gating on a jaam_*
        // cap locked a manage_options admin out of their own panel
        // when role sync had not run (audit WP §7). renderPage()
        // re-checks the full view list server-side and 403s others.
        add_menu_page(
            'جم استور',
            'جم استور',
            'read',
            self::MENU_SLUG,
            [self::class, 'renderPage'],
            self::menuIcon(),
            58
        );
    }

    /** Brand diamond as an inline SVG data URI (no extra asset). */
    public static function menuIcon(): string
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24">'
            . '<path fill="#f5c518" d="M12 2 22 12 12 22 2 12Z"/>'
            . '<path fill="#1a1a1a" d="M12 7l5 5-5 5-5-5Z"/></svg>';
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /** Panel assets only on the panel's own screen (§5.3, JS-P2-T07). */
    public static function enqueue(string $hookSuffix): void
    {
        if (!str_contains($hookSuffix, self::MENU_SLUG)) {
            return;
        }
        // Media stack only for users who can save an image-bearing
        // tab (fix round 2, seo-perf §3): price/order-only viewers
        // never download wp.media. Editors keep it up front —
        // identity (tab 1, default) has image fields, and WP's
        // media stack cannot be safely injected on first click.
        $canEditImages = !function_exists('current_user_can')
            || self::canSaveTab('identity', self::currentCaps())
            || self::canSaveTab('home', self::currentCaps());
        if ($canEditImages && function_exists('wp_enqueue_media')) {
            wp_enqueue_media(); // wp.media picker for image fields (§5.1)
        }
        $themeUri = function_exists('get_template_directory_uri') ? get_template_directory_uri() : '';
        $themeDir = function_exists('get_template_directory') ? get_template_directory() : '';
        // Version covers the imported graph (shared + lazy
        // price/picker/tools chunks + timings).
        $version = '1.0.0';
        foreach (['admin-panel.js', 'admin-shared.js', 'admin-price.js',
            'admin-picker.js', 'admin-tools.js', 'timings-admin.js',
            'admin-apply.js'] as $file) {
            $path = $themeDir . '/assets/js/' . $file;
            if (is_readable($path)) {
                $version = (string) max((int) $version, (int) filemtime($path));
            }
        }
        wp_enqueue_script(
            'jaamstore-admin-panel',
            $themeUri . '/assets/js/admin-panel.js',
            [],
            $version,
            true
        );
        if (function_exists('wp_localize_script')) {
            wp_localize_script('jaamstore-admin-panel', 'jaamPanel', self::jsConfig());
        }
    }

    /** admin-panel.js is an ES module (unit-tested exports). */
    public static function moduleTag(string $tag, string $handle): string
    {
        if (!in_array($handle, ['jaamstore-admin-panel', 'jaamstore-admin-metabox'], true)
            || str_contains($tag, 'type="module"')) {
            return $tag;
        }
        return str_replace('<script ', '<script type="module" ', $tag);
    }

    /** @return array<string,mixed> */
    public static function jsConfig(): array
    {
        return [
            'ajaxUrl' => function_exists('admin_url') ? admin_url('admin-ajax.php') : '',
            'nonce' => function_exists('wp_create_nonce') ? wp_create_nonce(self::NONCE_ACTION) : '',
            'previewNonce' => function_exists('wp_create_nonce')
                ? wp_create_nonce(self::PREVIEW_NONCE_ACTION) : '',
            'revisionToken' => CoreOptions::revisionToken(),
            'strings' => [
                'dirty' => 'تغییر ذخیره‌نشده',
                'saving' => 'در حال ذخیره…',
                'saved' => 'ذخیره شد.',
                'leaveDirty' => 'تغییرهای ذخیره‌نشده این تب روی صفحه می‌ماند و گم نمی‌شود؛ بدون ذخیره به تب دیگر می‌روید؟',
                'nonceExpired' => 'نشست شما منقضی شده است؛ دوباره وارد شوید و سپس ذخیره کنید. تغییرها روی صفحه مانده‌اند.',
                'network' => 'اتصال برقرار نشد؛ تغییرها روی صفحه مانده‌اند. پس از برگشت اتصال دوباره ذخیره کنید.',
                'searchEmpty' => 'تنظیمی با این عبارت پیدا نشد.',
                'previewError' => 'پیش‌نمایش بارگذاری نشد.',
                'exportWarning' => 'فایل برون‌بری شامل گیرنده و قالب اعلان و کد نمادهاست؛ آن را مثل سند داخلی نگه دارید و در کانال عمومی نفرستید.',
            ],
        ];
    }

    // ---------------------------------------------------------------
    // Capability contract (§7.1) — pure, unit-tested.
    // ---------------------------------------------------------------

    /** @param string[] $caps capabilities the current user holds */
    public static function canView(array $caps): bool
    {
        return [] !== array_intersect(self::viewCapabilities(), $caps);
    }

    /**
     * Capability required to SAVE a tab's schema form, derived
     * from core CapabilityMatrix (fix round 3, architect C1: the
     * theme hand-written match disagreed with the matrix and
     * failed OPEN on unknown tabs). Unknown tab fails closed to
     * manage_options in the matrix; without core the same
     * fail-closed rule applies to anything but the seven known
     * tabs, whose degraded caps mirror the matrix rows.
     */
    public static function tabSaveCapability(string $tabId): string
    {
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        if (class_exists($matrix)) {
            return $matrix::tabSaveCapability($tabId);
        }
        return match ($tabId) {
            'identity', 'contact', 'header', 'home', 'shop'
                => 'jaam_manage_storefront',
            default => 'manage_options',
        };
    }

    /**
     * Reset (section or all) follows the matrix reset_settings
     * row (§7.1; admin-only today), degraded manage_options
     * mirror without core.
     *
     * @param string[] $caps
     */
    public static function canReset(array $caps): bool
    {
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        return class_exists($matrix)
            ? $matrix::allows($caps, 'reset_settings')
            : in_array('manage_options', $caps, true);
    }

    /**
     * Export follows the matrix export_settings row (fix round
     * 5): the migration banner only tells people who can
     * actually export to export; everyone else is routed to
     * the admin instead of an impossible instruction.
     *
     * @param string[] $caps
     */
    public static function canExport(array $caps): bool
    {
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        return class_exists($matrix)
            ? $matrix::allows($caps, 'export_settings')
            : in_array('manage_options', $caps, true);
    }

    /**
     * @param string[] $caps
     * Unknown tab is denied for everyone, admin included
     * (fail-closed; core save_tab is the backstop, this is the
     * theme truth matching it).
     */
    public static function canSaveTab(string $tabId, array $caps): bool
    {
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        if (class_exists($matrix)) {
            return $matrix::canSaveTab($caps, $tabId);
        }
        if (!in_array($tabId, ['identity', 'contact', 'header',
                'home', 'shop', 'orders', 'tools'], true)) {
            return false;
        }
        return in_array('manage_options', $caps, true)
            || in_array(self::tabSaveCapability($tabId), $caps, true);
    }

    /**
     * Per-tab VIEW gate for the lazy endpoint (fix round 4):
     * any-view-cap must not fetch orders/tools HTML with
     * read-only sensitive values. Derived from matrix rows:
     * orders = view_order_settings, shop = dashboard or bulk
     * prices, tools = admin or dashboard (onboarding only for
     * the seller), the rest = view_dashboard. Unknown tab is
     * denied for everyone.
     *
     * @param string[] $caps
     */
    public static function canViewTab(string $tabId, array $caps): bool
    {
        if (in_array('manage_options', $caps, true)) {
            return in_array($tabId, ['identity', 'contact', 'header',
                'home', 'shop', 'orders', 'tools'], true);
        }
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        if (class_exists($matrix)
            && method_exists($matrix, 'canViewTab')) {
            // Single truth in core (fix round 4, agent A):
            // the theme match below is only the core-absent
            // degraded mirror.
            return $matrix::canViewTab($caps, $tabId);
        }
        $allows = static function (string $action) use ($matrix, $caps): bool {
            if (class_exists($matrix)) {
                return $matrix::allows($caps, $action);
            }
            return match ($action) {
                'view_dashboard' => in_array('jaam_manage_storefront', $caps, true),
                'bulk_prices' => in_array('jaam_edit_prices', $caps, true),
                'view_order_settings' => in_array('jaam_manage_orders', $caps, true),
                default => false,
            };
        };
        return match ($tabId) {
            'identity', 'contact', 'header', 'home', 'tools'
                => $allows('view_dashboard'),
            'shop' => $allows('view_dashboard') || $allows('bulk_prices'),
            'orders' => $allows('view_order_settings'),
            default => false,
        };
    }

    /** @return string[] capabilities of the current user that we check */
    private static function currentCaps(): array
    {
        if (!function_exists('current_user_can')) {
            return [];
        }
        // Logo cap derived from the matrix row (fix round 4,
        // ADR-027b), degraded literal only without core.
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        $logoCaps = ['jaam_upload_logo_svg'];
        if (class_exists($matrix)) {
            $row = $matrix::matrix()['upload_logo_svg'] ?? null;
            if (null !== $row) {
                $logoCaps = array_values(array_filter(
                    [$row['admin'] ?? null, $row['seller'] ?? null],
                    static fn ($cap) => is_string($cap) && '' !== $cap
                ));
            }
        }
        $caps = [];
        foreach ([...self::viewCapabilities(), ...$logoCaps] as $cap) {
            if (current_user_can($cap)) {
                $caps[] = $cap;
            }
        }
        return $caps;
    }

    // ---------------------------------------------------------------
    // Rendering
    // ---------------------------------------------------------------

    public static function renderPage(): void
    {
        $caps = self::currentCaps();
        if (!self::canView($caps)) {
            if (function_exists('wp_die')) {
                wp_die(esc_html__('دسترسی به داشبورد جم استور برای شما مجاز نیست.', 'jaamstore'), '', ['response' => 403]);
            }
            echo '<div class="wrap jaam-panel"><p>'
                . esc_html__('دسترسی به داشبورد جم استور برای شما مجاز نیست.', 'jaamstore') . '</p></div>';
            return;
        }
        echo self::renderHtml(self::panelContext($caps, true));
    }

    /**
     * Shared render context for the full page and the lazy
     * single-tab AJAX endpoint (fix round 3, panel weight):
     * only the first tab renders server-side on a plain load;
     * other tabs arrive on first activation (ajaxTabPanel).
     * The logo result transient is read-once only on the full
     * page (identity is the eager tab).
     *
     * @param string[] $caps
     * @return array<string,mixed>
     */
    private static function panelContext(array $caps, bool $fullPage, ?string $onlyTab = null): array
    {
        // Lazy-tab compute (fix round 4, seo-perf §3): a single
        // tab fetch builds only what that tab renders.
        // revisions() (DB query) and onboarding (context probes)
        // belong to the tools tab / full page; other tabs get
        // empty lists and their fields/values filtered to the
        // tab, instead of the whole schema + values map.
        $wantsToolsData = $fullPage || 'tools' === $onlyTab;
        $values = CoreOptions::values();
        $fields = CoreOptions::fields();
        if (null !== $onlyTab) {
            $fields = array_values(array_filter(
                $fields,
                static fn ($field) => (string) ($field['tab'] ?? '') === $onlyTab
            ));
            if (!$wantsToolsData) {
                $tabKeys = array_flip(array_map(
                    static fn ($field) => (string) ($field['key'] ?? ''), $fields
                ));
                $values['values'] = array_intersect_key(
                    (array) $values['values'], $tabKeys
                );
            }
        }
        $logoResult = null;
        if ($fullPage) {
            $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
            $raw = function_exists('get_transient')
                ? get_transient('jaam_logo_result_' . $userId) : false;
            if (false !== $raw && function_exists('delete_transient')) {
                delete_transient('jaam_logo_result_' . $userId);
            }
            $logoResult = is_array($raw) ? $raw : null;
        }
        return [
            'available' => CoreOptions::available() && $values['available'],
            'tabs' => CoreOptions::tabs(),
            'fields' => $fields,
            'values' => $values['values'],
            'corrupt' => $values['corrupt'],
            // Migration banner (fix round 4, ADR-027e): shown
            // on the full page until the first post-migration
            // save stamps the new schema version, unless this
            // user dismissed this exact migration (audited).
            'migration' => $fullPage ? ($values['migration'] ?? null) : null,
            'migration_dismissed' => $fullPage
                && null !== ($values['migration'] ?? null)
                && function_exists('get_user_meta')
                && function_exists('get_current_user_id')
                && CoreOptions::migrationDismissKey($values['migration'])
                    === (string) get_user_meta(
                        (int) get_current_user_id(),
                        '_jaam_migration_banner_dismissed', true),
            // values() already carries the token; a second
            // revisionToken() store read per render is waste.
            'revision_token' => '' !== (string) ($values['revision_token'] ?? '')
                ? (string) $values['revision_token']
                : CoreOptions::revisionToken(),
            'nonce' => function_exists('wp_create_nonce') ? wp_create_nonce(self::NONCE_ACTION) : '',
            'preview_nonce' => function_exists('wp_create_nonce')
                ? wp_create_nonce(self::PREVIEW_NONCE_ACTION) : '',
            'preview_url' => function_exists('home_url') ? home_url('/?jaam_preview=1') : '/?jaam_preview=1',
            'site_url' => function_exists('home_url') ? home_url('/') : '/',
            'caps' => $caps,
            'revisions' => $wantsToolsData ? CoreOptions::revisions() : [],
            'onboarding' => $wantsToolsData
                ? self::onboardingItems(self::onboardingContext($values['values']))
                : [],
            'logo_result' => $logoResult,
            'lazy_tabs' => $fullPage,
            // Lazy tab 5 (fix round 2, seo-perf §3): the price
            // editor (rowsPage + category terms) renders on first
            // shop-tab activation via AJAX, not on every panel
            // load. Eager only when returning with price filter
            // params or a pending result transient. The eager
            // probe (GET/transient) runs only where the shop
            // section can render: full page or the shop tab.
            'tab5_lazy' => !($fullPage || 'shop' === $onlyTab)
                || !(class_exists(PriceEditor::class)
                    && PriceEditor::shouldRenderEagerly()),
        ];
    }

    /**
     * Full panel markup from an explicit context (pure enough to
     * unit-test rendering/escaping without a WP bootstrap).
     *
     * @param array<string,mixed> $ctx
     */
    public static function renderHtml(array $ctx): string
    {
        $tabs = is_array($ctx['tabs'] ?? null) ? $ctx['tabs'] : CoreOptions::fallbackTabs();
        $fields = is_array($ctx['fields'] ?? null) ? $ctx['fields'] : [];
        $values = is_array($ctx['values'] ?? null) ? $ctx['values'] : [];
        $caps = is_array($ctx['caps'] ?? null) ? $ctx['caps'] : [];
        $available = !empty($ctx['available']);
        $onboarding = is_array($ctx['onboarding'] ?? null) ? $ctx['onboarding'] : [];
        $onboardingDone = [] !== $onboarding
            && array_reduce($onboarding, static fn ($carry, $item) => $carry && !empty($item['done']), true);

        $html = '<div class="wrap jaam-panel" dir="rtl" data-jaam-panel'
            . ' data-jaam-revision-token="' . esc_attr((string) ($ctx['revision_token'] ?? '')) . '">';
        $html .= '<h1 tabindex="-1" data-jaam-panel-heading>داشبورد جم استور</h1>'
            . '<noscript><p class="jaam-hint" role="alert">برای کار با داشبورد جم استور، '
            . 'جاوااسکریپت مرورگر باید روشن باشد؛ بدون آن بخش‌ها بارگذاری و ذخیره نمی‌شوند.</p></noscript>'
            // Persistent live announcer OUTSIDE tab panels (fix
            // round 4): lazy-load success/failure is announced
            // even though the placeholder status is replaced.
            . '<p class="screen-reader-text" data-jaam-announcer aria-live="polite"></p>';

        if (!$available) {
            $html .= '<div class="notice notice-warning jaam-degrade" role="alert"><p>'
                . esc_html(CoreOptions::degradeMessage()) . '</p></div>';
        }
        $corrupt = is_array($ctx['corrupt'] ?? null) ? $ctx['corrupt'] : [];
        if ([] !== $corrupt) {
            // §3.1: corrupt data shows defaults + banner, never fatal.
            $html .= '<div class="notice notice-warning jaam-corrupt" role="alert"><p>'
                . 'بخشی از تنظیمات خوانا نبود و پیش‌فرض نشان داده شد.</p>'
                . '<details><summary>مشاهده جزئیات</summary><ul>';
            foreach ($corrupt as $name) {
                $html .= '<li>' . esc_html((string) $name) . '</li>';
            }
            $html .= '</ul><p><a href="#jaam-tab-tools">بازگردانی از بازبینی سالم در تب ابزارها</a></p>'
                . '</details></div>';
        }

        $migration = is_array($ctx['migration'] ?? null) ? $ctx['migration'] : null;
        if (null !== $migration && empty($ctx['migration_dismissed'])) {
            // Plain Persian, no jargon (fix round 5, merchant
            // §7): what happened, what saving destroys, and the
            // next step for THIS user's role. Raw old-setting
            // names live only in folded details, capped, each
            // dir=ltr so they never scramble the Persian line.
            $unknownKeys = array_values(array_filter(
                (array) ($migration['unknown_keys'] ?? []), 'is_string'));
            $canExport = self::canExport($caps);
            // No live-region role on a container holding a
            // button/link (r6); dismissal announces separately.
            $html .= '<div class="notice notice-info jaam-migration"'
                . ' data-jaam-migration-banner'
                . ([] !== $unknownKeys
                    ? ' data-jaam-migration-unknown="1"'
                        . ' data-jaam-migration-confirm="'
                        . esc_attr('بعضی تنظیم‌های نسخه قبلی دیگر استفاده نمی‌شوند و با ذخیره بعدی برای همیشه پاک می‌شوند. مطمئنید پیام بسته شود؟')
                        . '"'
                    : '')
                . '><p>'
                . esc_html(sprintf(
                    'تنظیمات به نسخه تازه منتقل شد (از نسخه %s به %s).',
                    CoreOptions::faDigits((string) (int) ($migration['from'] ?? 0)),
                    CoreOptions::faDigits((string) (int) ($migration['to'] ?? 0))));
            if ([] !== $unknownKeys) {
                $html .= esc_html(' بعضی تنظیم‌های نسخه قبلی دیگر استفاده نمی‌شوند؛ '
                    . 'اگر تنظیمات را ذخیره کنید، آن‌ها برای همیشه پاک می‌شوند و برنمی‌گردند. ');
                $html .= $canExport
                    ? esc_html('اگر مطمئن نیستید، پیش از ذخیره از تب ابزارها یک نسخه پشتیبان بگیرید.')
                        . ' <a href="#jaam-tab-tools">گرفتن نسخه پشتیبان در تب ابزارها</a>'
                    : esc_html('پیش از ذخیره با مدیر کل هماهنگ کنید تا اول نسخه پشتیبان بگیرد.');
                $shown = array_slice($unknownKeys, 0, 10);
                $html .= '</p><details><summary>جزئیات برای مدیر (نام تنظیم‌های قدیمی)</summary><p>'
                    . implode('، ', array_map(
                        static fn (string $key): string => '<code dir="ltr">'
                            . esc_html($key) . '</code>', $shown))
                    . (count($unknownKeys) > count($shown)
                        ? esc_html(' و ' . CoreOptions::faDigits(
                            (string) (count($unknownKeys) - count($shown))) . ' مورد دیگر')
                        : '')
                    . '</p></details><p>';
            } else {
                $html .= esc_html(' با ذخیره بعدی، نسخه تازه ثبت می‌شود.')
                    . ($canExport
                        ? ' <a href="#jaam-tab-tools">نسخه پشتیبان و بازگردانی در تب ابزارها</a>'
                        : '');
            }
            $html .= '</p><p><button type="button" class="button jaam-touch"'
                . ' data-jaam-migration-dismiss>خواندم، بستن این پیام</button></p></div>';
        }

        if (!$onboardingDone && [] !== $onboarding) {
            $html .= self::onboardingHtml($onboarding, true);
        }

        // Settings search (§5.1): label/key/description, fa-normalised,
        // combobox pattern (expanded/controls/activedescendant).
        $html .= '<div class="jaam-settings-search">'
            . '<label for="jaam-settings-search">جستجوی تنظیمات</label>'
            . '<input type="search" id="jaam-settings-search" data-jaam-settings-search'
            . ' role="combobox" aria-expanded="false" aria-controls="jaam-search-results"'
            . ' aria-autocomplete="list" placeholder="نام تنظیم را بنویسید" autocomplete="off">'
            . '<ul class="jaam-search-results" id="jaam-search-results" role="listbox"'
            . ' aria-label="نتیجه جستجوی تنظیمات" data-jaam-search-results hidden></ul>'
            . '<p class="jaam-hint" data-jaam-search-status role="status" aria-live="polite"></p>'
            . '<p class="jaam-hint" data-jaam-search-empty hidden>تنظیمی با این عبارت پیدا نشد.</p>'
            . '</div>';
        // Search index as data (fix round 3, lazy tabs): labels
        // only, a few KB, so settings search still finds fields
        // in tabs whose DOM has not loaded yet; choosing one
        // loads that tab first. Capability-gated fields are
        // excluded server-side (r8): their key/label/description
        // never ship to a seller behind a client-side hidden
        // flag. The ctx caps and the live capability check
        // agree in production; either granting access includes
        // the field, neither granting it excludes it.
        $tabLabels = [];
        foreach ($tabs as $tab) {
            $tabLabels[(string) $tab['id']] = (string) $tab['label'];
        }
        $searchIndex = [];
        foreach ($fields as $field) {
            $capability = $field['capability'] ?? null;
            if (is_string($capability) && '' !== $capability
                && !in_array($capability, $caps, true)
                && !in_array('manage_options', $caps, true)
                && !FieldRenderer::canEdit($field)) {
                continue;
            }
            $searchIndex[] = [
                'key' => (string) $field['key'],
                'label' => (string) $field['label'],
                // Description only (fix round 4): searchSettings
                // already builds its haystack from label + key +
                // description + tabLabel, so repeating label/key
                // here shipped every field's label twice in the
                // initial HTML for zero search gain.
                'description' => trim((string) ($field['description'] ?? '')),
                'tab' => (string) $field['tab'],
                'tabLabel' => $tabLabels[(string) $field['tab']] ?? '',
                'hidden' => false,
            ];
        }
        $html .= '<script type="application/json" data-jaam-search-index>'
            . (string) json_encode($searchIndex, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)
            . '</script>';

        $html .= '<nav class="jaam-tabs" role="tablist" aria-label="تب‌های داشبورد جم استور">';
        foreach ($tabs as $index => $tab) {
            $active = 0 === $index;
            $html .= '<a role="tab" id="jaam-tablink-' . esc_attr((string) $tab['id']) . '"'
                . ' href="#jaam-tab-' . esc_attr((string) $tab['id']) . '"'
                . ' data-jaam-tab-link="' . esc_attr((string) $tab['id']) . '"'
                . ' aria-controls="jaam-tab-' . esc_attr((string) $tab['id']) . '"'
                . ' aria-selected="' . ($active ? 'true' : 'false') . '"'
                . ' tabindex="' . ($active ? '0' : '-1') . '">'
                . esc_html((string) $tab['label'])
                . '<span class="jaam-dirty-badge" data-jaam-dirty-badge hidden>تغییر ذخیره‌نشده</span></a>';
        }
        $html .= '</nav>';

        $fieldsByTab = [];
        foreach ($fields as $field) {
            $fieldsByTab[(string) $field['tab']][] = $field;
        }

        // Lazy tabs (fix round 3, panel weight): on a plain load
        // only the first tab's DOM ships; the rest are
        // placeholders JS fills on first activation/search
        // (ajaxTabPanel). Eager rendering stays available for
        // fixtures/tests via ctx without 'lazy_tabs'.
        $lazyTabs = !empty($ctx['lazy_tabs']) && $available;
        foreach ($tabs as $index => $tab) {
            $tabId = (string) $tab['id'];
            $html .= '<section class="jaam-tab-panel" role="tabpanel"'
                . ' id="jaam-tab-' . esc_attr($tabId) . '"'
                . ' data-jaam-tab-panel="' . esc_attr($tabId) . '"'
                . ' data-jaam-tab-label="' . esc_attr((string) $tab['label']) . '"'
                . ' aria-labelledby="jaam-tablink-' . esc_attr($tabId) . '"'
                . (0 === $index ? '' : ' hidden') . '>';
            if ($lazyTabs && 0 !== $index) {
                $html .= '<h2>' . esc_html((string) $tab['label']) . '</h2>'
                    . '<div data-jaam-lazy-tab="' . esc_attr($tabId) . '">'
                    . '<p class="jaam-hint" role="status">این بخش هنگام باز شدن بارگذاری می‌شود.</p>'
                    . '<button type="button" class="button jaam-touch"'
                    . ' data-jaam-lazy-tab-load="' . esc_attr($tabId) . '">'
                    . 'بارگذاری این بخش</button></div>';
            } else {
                $html .= self::tabSectionHtml($tab, $fieldsByTab[$tabId] ?? [], $values, $caps, $ctx, $onboarding, $available);
            }
            $html .= '</section>';
        }

        // Shared once-per-panel templates (fix round 3): studio
        // gallery + icon SVGs ship ONCE, cloned on demand by JS,
        // instead of 32 thumbs / every icon per field. On a
        // lazy full page they defer to the first lazy tab that
        // needs them (fix round 4): the eager identity tab has
        // no studio/icon field (logo/favicon excluded), so the
        // ~29KB of templates no longer ride the initial HTML.
        if ($available && !$lazyTabs) {
            $html .= FieldRenderer::studioGalleryTemplate()
                . FieldRenderer::iconTemplate();
        }
        $html .= self::confirmDialogHtml();
        $html .= '<div class="jaam-toast" data-jaam-toast role="status" aria-live="polite" hidden>'
            . '<span data-jaam-toast-text></span>'
            . '<button type="button" class="jaam-toast-close" data-jaam-toast-close'
            . ' aria-label="بستن پیام">×</button></div>';
        return $html . '</div>';
    }

    /**
     * One tab panel's inner HTML (heading, tools, schema form,
     * sibling slots, preview). Shared by the eager full render
     * and the lazy single-tab AJAX endpoint, so both ship the
     * exact same markup (fix round 3, panel weight).
     *
     * @param array<string,mixed> $tab
     * @param list<array<string,mixed>> $tabFields
     * @param array<string,mixed> $values
     * @param string[] $caps
     * @param array<string,mixed> $ctx
     * @param list<array<string,mixed>> $onboarding
     */
    public static function tabSectionHtml(array $tab, array $tabFields, array $values, array $caps, array $ctx, array $onboarding, bool $available): string
    {
        $tabId = (string) $tab['id'];
        $html = '<h2 tabindex="-1" data-jaam-tab-heading>'
            . esc_html((string) $tab['label']) . '</h2>';
        if ('tools' === $tabId) {
            $html .= self::toolsHtml($ctx, $caps, $onboarding);
        }
        if ($available && ([] !== $tabFields || in_array($tabId, ['shop', 'orders'], true))) {
            $html .= self::tabFormHtml($tabId, $tabFields, $values, $caps, $ctx);
        } elseif ($available && 'tools' !== $tabId) {
            $html .= '<p class="jaam-hint">در این بخش هنوز تنظیمی برای ویرایش نیست.</p>';
        }
        if ($available && 'identity' === $tabId) {
            $html .= self::logoUploadHtml($ctx, $caps);
        }
        // Tab 5/6 action slots live OUTSIDE the schema form:
        // their admin-post forms must be siblings, never nested.
        if ($available && 'shop' === $tabId && !empty($ctx['tab5_lazy'])) {
            $html .= '<div data-jaam-lazy-tab5>'
                . '<p class="jaam-hint" role="status">ویرایشگر گروهی قیمت هنگام باز شدن این بخش بارگذاری می‌شود.</p>'
                . '<button type="button" class="button jaam-touch" data-jaam-lazy-tab5-load>'
                . 'بارگذاری ویرایشگر قیمت</button></div>';
        } elseif ($available && 'shop' === $tabId && function_exists('do_action')) {
            ob_start();
            do_action('jaam_panel_tab5_extra');
            $html .= (string) ob_get_clean();
        }
        if ($available && 'orders' === $tabId && function_exists('do_action')) {
            ob_start();
            do_action('jaam_panel_tab6_extra');
            $html .= (string) ob_get_clean();
        }
        if (in_array($tabId, ['identity', 'contact', 'header', 'home'], true) && $available) {
            $html .= self::previewHtml($tab, $ctx);
        }
        return $html;
    }

    /**
     * One tab's real form, rendered from the schema (§6). This is
     * the tab's ONLY settings form; price/notification actions are
     * sibling forms in the slots after it. Save starts disabled and
     * JS enables it only while the form is dirty (§5.1).
     *
     * @param list<array<string,mixed>> $fields
     * @param array<string,mixed> $values
     * @param string[] $caps
     * @param array<string,mixed> $ctx
     */
    private static function tabFormHtml(string $tabId, array $fields, array $values, array $caps, array $ctx): string
    {
        $canSave = self::canSaveTab($tabId, $caps);
        $html = '<form class="jaam-tab-form" data-jaam-tab-form="' . esc_attr($tabId) . '" novalidate>';
        $html .= '<div class="jaam-error-summary" data-jaam-error-summary role="alert" tabindex="-1" hidden></div>';
        foreach ($fields as $field) {
            $value = array_key_exists($field['key'], $values) ? $values[$field['key']] : ($field['default'] ?? null);
            $html .= FieldRenderer::render($field, $value);
        }
        if (!$canSave) {
            $html .= '<p class="jaam-hint">این بخش برای شما فقط قابل مشاهده است و ذخیره آن با مدیر کل است.</p>';
        }
        $html .= '<div class="jaam-form-actions">'
            . '<button type="submit" class="button button-primary jaam-touch" data-jaam-save disabled'
            . ' data-jaam-can-save="' . ($canSave ? '1' : '0') . '">ذخیره این بخش</button>';
        if (self::canReset($caps)) {
            $html .= '<button type="button" class="button jaam-touch" data-jaam-reset-tab>'
                . 'بازنشانی این بخش به پیش‌فرض</button>';
        }
        $html .= '<span class="jaam-save-state" data-jaam-save-state aria-live="polite"></span>'
            . '</div></form>';
        return $html;
    }

    /**
     * SVG logo upload (fix round 2): the ONLY SVG path is the core
     * jaam_logo_upload handler (nonce + jaam_upload_logo_svg +
     * sanitizer + CAS). Sibling multipart form outside the schema
     * form; result transient is read+deleted in renderPage().
     *
     * @param array<string,mixed> $ctx
     * @param string[] $caps
     */
    private static function logoUploadHtml(array $ctx, array $caps): string
    {
        $result = is_array($ctx['logo_result'] ?? null) ? $ctx['logo_result'] : null;
        $html = '<section class="jaam-tools jaam-logo-upload" aria-label="بارگذاری لوگوی SVG">'
            . '<h3>بارگذاری لوگو (SVG)</h3>';
        if (null !== $result) {
            $html .= !empty($result['ok'])
                ? '<p class="jaam-success" role="status">لوگوی SVG بارگذاری و ذخیره شد.</p>'
                : '<p class="jaam-error" role="alert">بارگذاری لوگو انجام نشد؛ '
                    . 'فایل SVG سالم و ساده انتخاب کنید یا با مدیر کل هماهنگ کنید.</p>';
        }
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        $canUploadLogo = class_exists($matrix)
            ? $matrix::allows($caps, 'upload_logo_svg')
            : (in_array('jaam_upload_logo_svg', $caps, true)
                || in_array('manage_options', $caps, true));
        if (!$canUploadLogo) {
            return $html . '<p class="jaam-hint">بارگذاری لوگوی SVG فقط با مدیر کل است؛ '
                . 'تصویر لوگو را از فیلد بالا هم می‌توانید انتخاب کنید.</p></section>';
        }
        $post = function_exists('admin_url') ? admin_url('admin-post.php') : 'admin-post.php';
        $nonce = function_exists('wp_nonce_field')
            ? wp_nonce_field('jaam_logo_upload', '_wpnonce', true, false)
            : '<input type="hidden" name="_wpnonce" value="">';
        $html .= '<p class="jaam-hint">فقط فایل SVG لوگو از این مسیر پذیرفته می‌شود و '
            . 'پیش از ذخیره پاک‌سازی می‌شود؛ لوگوی قبلی تا موفقیت بارگذاری سر جایش می‌ماند.</p>'
            . '<form method="post" enctype="multipart/form-data" action="' . esc_url($post) . '"'
            . ' data-jaam-confirm-submit data-jaam-confirm-title="بارگذاری لوگوی SVG"'
            . ' data-jaam-confirm-message="لوگوی فعلی با فایل تازه جایگزین می‌شود."'
            . ' data-jaam-confirm-ok="بارگذاری لوگو">'
            . '<input type="hidden" name="action" value="jaam_logo_upload">'
            . $nonce
            . '<input type="hidden" name="revision_token" value="'
            . esc_attr((string) ($ctx['revision_token'] ?? '')) . '">'
            . '<label for="jaam-logo-file">فایل لوگو (SVG)</label>'
            . '<input type="file" id="jaam-logo-file" name="jaam_logo" accept=".svg,image/svg+xml" required>'
            . '<button type="submit" class="button jaam-touch">بارگذاری لوگوی SVG</button>'
            . '</form></section>';
        return $html;
    }

    /**
     * In-panel preview (§5.1): real iframe viewport 390×844 /
     * 1440×900, same-origin postMessage with preview nonce, display
     * zoom only. The preview document itself (front, jaam_preview=1)
     * must render interactive elements with tabindex="-1" so the
     * iframe is exactly one Tab stop.
     *
     * @param array<string,mixed> $tab
     * @param array<string,mixed> $ctx
     */
    private static function previewHtml(array $tab, array $ctx): string
    {
        $label = (string) $tab['label'];
        $html = '<div class="jaam-preview" data-jaam-preview'
            . ' data-jaam-preview-nonce="' . esc_attr((string) ($ctx['preview_nonce'] ?? '')) . '">';
        // Honest scope: unsaved values are posted to the preview
        // document, which live-applies the fields it renders
        // (search placeholder / hero title today); the rest of the
        // storefront sections arrive with phases 4/5, so we say so
        // instead of implying a full live preview.
        $liveScope = match ((string) ($tab['id'] ?? '')) {
            'identity' => 'لوگو، نام برند و متن‌های فوتر با تغییر ذخیره‌نشده زنده به‌روز می‌شوند.',
            'contact' => 'موبایل مشاوره، تلفن، ایمیل، نشانی، ساعت کاری و لینک شبکه‌های اجتماعی با تغییر ذخیره‌نشده زنده به‌روز می‌شوند؛ خالی یعنی در سایت نشان داده نمی‌شود.',
            'header' => 'نام برند، متن راهنمای جستجو و گروه‌ها، ستون‌ها و مقصد لینک‌های مگامنو با تغییر ذخیره‌نشده زنده به‌روز می‌شوند.',
            default => 'همه اسلایدهای هیرو و بنرهای کنار اسلایدر و دوگانه و برندها (تصویر، متن و مقصد لینک) و ترتیب و فعال‌بودن بخش‌های صفحه اصلی با تغییر ذخیره‌نشده زنده به‌روز می‌شوند.',
        };
        $html .= '<h3>پیش‌نمایش</h3><p class="jaam-hint">' . esc_html($liveScope) . '</p>'
            . '<div class="jaam-preview-controls">'
            . '<button type="button" class="button jaam-touch" data-jaam-preview-viewport="390x844" aria-pressed="true">موبایل ۳۹۰×۸۴۴</button>'
            . '<button type="button" class="button jaam-touch" data-jaam-preview-viewport="1440x900" aria-pressed="false">دسکتاپ ۱۴۴۰×۹۰۰</button>'
            . '<label>زوم نمایشی <select data-jaam-preview-zoom>'
            . '<option value="fit" selected>برازش</option><option value="0.5">۵۰٪</option>'
            . '<option value="0.75">۷۵٪</option><option value="1">۱۰۰٪</option></select></label>'
            . '<button type="button" class="button jaam-touch" data-jaam-preview-retry hidden>تلاش دوباره</button>'
            . '<a class="button jaam-touch" href="' . esc_url((string) ($ctx['site_url'] ?? '/')) . '" target="_blank" rel="noopener">مشاهده در سایت</a>'
            . '<button type="button" class="button jaam-touch" data-jaam-preview-back>بازگشت به فرم</button>'
            . '</div>';
        $html .= '<p class="jaam-error" data-jaam-preview-error role="alert" hidden>'
            . 'پیش‌نمایش بارگذاری نشد. داده فرم شما دست‌نخورده مانده است.</p>';
        $html .= '<div class="jaam-preview-frame-wrap" data-jaam-preview-wrap>'
            . '<iframe class="jaam-preview-frame" data-jaam-preview-frame'
            . ' title="' . esc_attr('پیش‌نمایش ' . $label . ' — موبایل') . '"'
            . ' data-jaam-preview-title-mobile="' . esc_attr('پیش‌نمایش ' . $label . ' — موبایل') . '"'
            . ' data-jaam-preview-title-desktop="' . esc_attr('پیش‌نمایش ' . $label . ' — دسکتاپ') . '"'
            // Deferred src (fix round 2, seo-perf §3): two preview
            // iframes must not both fetch on panel load; JS sets
            // src from data-jaam-preview-src on tab activation.
            . ' data-jaam-preview-src="' . esc_url((string) ($ctx['preview_url'] ?? '/?jaam_preview=1')) . '"'
            . ' width="390" height="844" loading="lazy"'
            . ' sandbox="allow-scripts allow-same-origin"></iframe></div>';
        return $html . '</div>';
    }

    /**
     * Tab 7 tools (§6 tab 7, §4.1/§4.3, §7.2): revisions+rollback,
     * export (POST+nonce, explicit warning), import dry-run diff,
     * onboarding checklist, and the system-tools slot for core/agent
     * wiring (system pages, cache/index — domain lives in core).
     *
     * @param array<string,mixed> $ctx
     * @param string[] $caps
     * @param list<array<string,mixed>> $onboarding
     */
    private static function toolsHtml(array $ctx, array $caps, array $onboarding): string
    {
        $isAdmin = in_array('manage_options', $caps, true);
        $nonce = (string) ($ctx['nonce'] ?? '');
        $ajaxUrl = function_exists('admin_url') ? admin_url('admin-ajax.php') : '';
        if (!$isAdmin) {
            // Tools are admin-only (§7.1): explain instead of showing
            // disabled buttons and revision metadata to the seller.
            return '<p class="jaam-hint">ابزارهای این بخش (بازبینی، برون‌بری، درون‌ریزی، '
                . 'بازنشانی و ابزار سیستم) فقط با مدیر کل است.</p>'
                . self::onboardingHtml($onboarding, false);
        }
        $html = '';
        $tabLabels = [];
        foreach (CoreOptions::fallbackTabs() as $tab) {
            $tabLabels[$tab['id']] = $tab['label'];
        }

        $html .= '<section class="jaam-tools" aria-label="بازبینی‌ها"><h3>بازبینی‌ها و بازگردانی</h3>';
        $revisions = is_array($ctx['revisions'] ?? null) ? $ctx['revisions'] : [];
        if ([] === $revisions) {
            $html .= '<p class="jaam-hint">هنوز بازبینی‌ای ثبت نشده است.</p>';
        } else {
            $html .= '<ul class="jaam-revisions">';
            foreach ($revisions as $revision) {
                $meta = trim(($revision['time'] ?? '') . ' ' . ($revision['user'] ?? '')
                    . ('' !== ($revision['tab'] ?? '')
                        ? ' — ' . ($tabLabels[$revision['tab']] ?? $revision['tab']) : '')
                    . ('' !== ($revision['summary'] ?? '') ? ' — ' . $revision['summary'] : ''));
                $html .= '<li><span class="jaam-revision-meta">'
                    . esc_html(CoreOptions::faDigits($meta)) . '</span>'
                    . '<button type="button" class="button jaam-touch" data-jaam-tools-control data-jaam-rollback="'
                    . esc_attr((string) $revision['id']) . '"'
                    . ' aria-label="' . esc_attr('بازگردانی بازبینی ' . CoreOptions::faDigits($meta)) . '"'
                    . '>بازگردانی این بازبینی</button></li>';
            }
            $html .= '</ul>';
        }
        $html .= '</section>';

        $html .= '<section class="jaam-tools" aria-label="برون‌بری و درون‌ریزی">'
            . '<h3>برون‌بری و درون‌ریزی تنظیمات</h3>'
            . '<p class="jaam-hint">فایل برون‌بری شامل گیرنده و قالب اعلان و کد نمادهاست؛ '
            . 'آن را مثل سند داخلی نگه دارید و در کانال عمومی نفرستید.</p>'
            . '<form method="post" action="' . esc_url($ajaxUrl) . '" data-jaam-export-form>'
            . '<input type="hidden" name="action" value="jaam_panel_export">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr($nonce) . '">'
            . '<button type="submit" class="button jaam-touch" data-jaam-tools-control>برون‌بری تنظیمات</button></form>'
            . '<div class="jaam-import"><label for="jaam-import-file">فایل درون‌ریزی (JSON)</label>'
            . '<input type="file" id="jaam-import-file" data-jaam-import-file accept="application/json,.json">'
            . '<button type="button" class="button jaam-touch" data-jaam-tools-control data-jaam-import-dry-run>'
            . 'پیش‌نمایش تفاوت درون‌ریزی</button>'
            . '<div class="jaam-import-diff" data-jaam-import-diff tabindex="-1" hidden></div>'
            . '<button type="button" class="button button-primary jaam-touch" data-jaam-tools-control data-jaam-import-apply hidden>'
            . 'اعمال درون‌ریزی</button></div></section>';

        // System tools (§6 tab 7): status is read from real data;
        // permalink flush is wired here (admin+nonce+confirm);
        // system-page creation / cache / index rebuild are core
        // domain and arrive through the slot — until then the slot
        // says so plainly instead of pretending.
        $html .= '<section class="jaam-tools" aria-label="ابزارهای سیستم"><h3>ابزارهای سیستم</h3>'
            . self::systemPagesHtml()
            . '<p><button type="button" class="button jaam-touch" data-jaam-tools-control data-jaam-flush-rewrite>'
            . 'بازسازی پیوندهای یکتا</button></p>'
            . '<p class="jaam-hint">اگر نشانی برگه‌ای خطای «پیدا نشد» می‌دهد، بازسازی پیوندهای یکتا را بزنید.</p>';
        // Named system actions (fix round 2): each button posts to
        // ajaxTool, which fires jaam_panel_tool_{tool} for core.
        // Until core registers a handler the answer is an honest
        // «وصل نشده», never a fake success.
        foreach ([
            'system_pages' => ['ساخت/تکمیل برگه‌های سیستمی',
                'برگه‌های سیستمی خالی ساخته یا تکمیل می‌شوند؛ محصول یا مقاله تستی ساخته نمی‌شود.'],
            'clear_cache' => ['پاک‌سازی کش شمارنده‌ها',
                'کش شمارنده‌ها پاک می‌شود و در بازدید بعدی دوباره ساخته می‌شود.'],
            'rebuild_index' => ['بازسازی ایندکس جستجو',
                'کش جستجو پاک و کاتالوگ شمرده می‌شود؛ جدول ایندکس جستجو در فاز ۳ ساخته می‌شود و هنوز وجود ندارد.'],
        ] as $tool => [$label, $message]) {
            $html .= '<p><button type="button" class="button jaam-touch" data-jaam-tools-control data-jaam-tool="'
                . esc_attr($tool) . '" data-jaam-tool-title="' . esc_attr($label)
                . '" data-jaam-tool-message="' . esc_attr($message) . '">'
                . esc_html($label) . '</button></p>';
        }
        // Fix round 4: the dead tools-extra slot (no
        // registrant ever) is removed; system tools are the
        // named buttons above posting to ajaxTool/core.
        $html .= '</section>';

        $html .= '<section class="jaam-tools" aria-label="بازنشانی کل تنظیمات">'
            . '<h3>بازنشانی کل تنظیمات</h3>'
            . '<p class="jaam-hint">همه تنظیمات پنل به پیش‌فرض برمی‌گردد؛ پیش از آن بازبینی گرفته می‌شود '
            . 'تا قابل برگشت باشد.</p>'
            . '<button type="button" class="button jaam-touch" data-jaam-tools-control data-jaam-reset-all>'
            . 'بازنشانی کل تنظیمات به پیش‌فرض</button></section>';

        $html .= self::onboardingHtml($onboarding, false);
        return $html;
    }

    /** System-page status from WooCommerce page ids (real data). */
    private static function systemPagesHtml(): string
    {
        if (!function_exists('wc_get_page_id')) {
            return '<p class="jaam-hint">وضعیت برگه‌های سیستمی بدون ووکامرس قابل بررسی نیست.</p>';
        }
        $labels = ['shop' => 'فروشگاه', 'cart' => 'سبد خرید',
            'checkout' => 'تسویه حساب', 'myaccount' => 'حساب کاربری'];
        $items = '';
        foreach ($labels as $page => $label) {
            $ok = wc_get_page_id($page) > 0;
            $items .= '<li>' . esc_html($label) . ': '
                . ($ok ? 'ساخته شده است' : 'ساخته نشده است') . '</li>';
        }
        return '<p>برگه‌های سیستمی ووکامرس:</p><ul>' . $items . '</ul>';
    }

    /** @param list<array<string,mixed>> $items */
    private static function onboardingHtml(array $items, bool $summary): string
    {
        if ([] === $items) {
            return '';
        }
        $done = count(array_filter($items, static fn ($item) => !empty($item['done'])));
        $html = '<section class="jaam-onboarding" aria-label="چک‌لیست راه‌اندازی فروشگاه">'
            . '<h3>چک‌لیست راه‌اندازی (' . esc_html(CoreOptions::faDigits($done . ' از ' . count($items)))
            . ')</h3>';
        if ($summary) {
            // Dedupe (fix round 2): the checklist itself renders
            // ONCE (tools tab); the top summary is count + link,
            // so screen-reader/keyboard users never meet it twice.
            $open = count($items) - $done;
            return $html . '<p class="jaam-hint">'
                . esc_html(CoreOptions::faDigits((string) $open))
                . ' مورد هنوز باز است. <a class="jaam-touch jaam-onboarding-link"'
                . ' href="#jaam-tab-tools">دیدن چک‌لیست در تب ابزارها</a></p></section>';
        }
        $shown = $items;
        $html .= '<ol>';
        foreach ($shown as $item) {
            $state = !empty($item['done']) ? 'done' : 'open';
            $stateText = null === ($item['done'] ?? null)
                ? 'بررسی نشده' : ('done' === $state ? 'انجام شده' : 'انجام نشده');
            $html .= '<li class="jaam-onboarding-item is-' . $state . '">'
                . '<span aria-hidden="true">' . ('done' === $state ? '✓' : '○') . '</span> '
                . '<span class="screen-reader-text">' . esc_html($stateText) . ': </span>'
                . esc_html((string) $item['label'])
                . (null === ($item['done'] ?? null) ? ' <span class="jaam-hint">(بررسی نشده)</span>' : '')
                . ('' !== (string) ($item['help'] ?? '')
                    ? '<br><span class="jaam-hint">' . esc_html((string) $item['help']) . '</span>' : '')
                . (empty($item['done']) && '' !== (string) ($item['link'] ?? '')
                    ? ' <a class="jaam-touch jaam-onboarding-link" href="' . esc_attr((string) $item['link'])
                        . '" aria-label="' . esc_attr('رفتن به بخش مربوط: ' . (string) $item['label']) . '">'
                        . esc_html((string) ($item['link_label'] ?? 'رفتن به بخش مربوط')) . '</a>' : '')
                . '</li>';
        }
        return $html . '</ol></section>';
    }

    /** Destructive-action dialog shell (§5.2); JS fills + traps focus. */
    private static function confirmDialogHtml(): string
    {
        return '<dialog class="jaam-confirm" data-jaam-confirm aria-labelledby="jaam-confirm-title">'
            . '<h2 id="jaam-confirm-title" data-jaam-confirm-title></h2>'
            . '<p data-jaam-confirm-message></p>'
            . '<div class="jaam-confirm-actions">'
            . '<button type="button" class="button jaam-touch" data-jaam-confirm-cancel>انصراف</button>'
            . '<button type="button" class="button button-primary jaam-touch" data-jaam-confirm-ok></button>'
            . '</div></dialog>';
    }

    // ---------------------------------------------------------------
    // Onboarding (§7.2) — status from real data, no manual ticks.
    // ---------------------------------------------------------------

    /**
     * @param array<string,mixed> $ctx flags gathered from real data
     * @return list<array{id:string,label:string,done:?bool,link:string}>
     */
    public static function onboardingItems(array $ctx): array
    {
        $flag = static fn (string $key): ?bool => array_key_exists($key, $ctx)
            ? (null === $ctx[$key] ? null : (bool) $ctx[$key]) : null;
        $items = [
            ['id' => 'core', 'label' => 'افزونه همراه «جم استور کور» فعال و با قالب سازگار است', 'done' => $flag('core_active'), 'link' => '#jaam-tab-tools'],
            ['id' => 'seller', 'label' => 'کاربر فروشنده با نقش فروشنده جم استور ساخته شده و کار روزانه با حساب مدیر کل انجام نمی‌شود', 'done' => $flag('seller_user'),
                'link' => function_exists('admin_url') ? admin_url('user-new.php') : 'user-new.php',
                'link_label' => 'ساخت کاربر تازه در وردپرس',
                'help' => 'مدیر کل این کار را می‌کند: از منوی وردپرس «کاربران ← افزودن کاربر تازه» را بزنید، نام کاربری و ایمیل فروشنده را بنویسید، نقش را «فروشنده جم استور» انتخاب کنید و رمز قوی بگذارید. بعد از آن کار روزانه فروشگاه با همان حساب فروشنده انجام شود، نه حساب مدیر کل.'],
            ['id' => 'brand', 'label' => 'لوگو و نام برند تنظیم شده است', 'done' => $flag('brand'), 'link' => '#jaam-tab-identity'],
            ['id' => 'contact', 'label' => 'موبایل مشاوره و اطلاعات تماس کامل است', 'done' => $flag('contact'), 'link' => '#jaam-tab-contact'],
            ['id' => 'system_pages', 'label' => 'برگه‌های سیستمی ساخته و به قالب درست وصل‌اند', 'done' => $flag('system_pages'), 'link' => '#jaam-tab-tools'],
            ['id' => 'catalog', 'label' => 'دست‌کم یک دسته و یک محصول منتشر شده است', 'done' => $flag('catalog'), 'link' => '#jaam-tab-shop'],
            ['id' => 'attribute_map', 'label' => 'نگاشت ویژگی‌ها بررسی و ذخیره شده است (تشخیص خودکار یا هر چهار نگاشت)', 'done' => $flag('attribute_map'), 'link' => '#jaam-tab-shop'],
            ['id' => 'megamenu', 'label' => 'مگامنو به دسته‌های واقعی وصل است', 'done' => $flag('megamenu'), 'link' => '#jaam-tab-header'],
            ['id' => 'order_mode', 'label' => 'حالت سفارش و گیرنده اعلان سفارش مشخص است', 'done' => $flag('order_mode'), 'link' => '#jaam-tab-orders'],
            ['id' => 'test_email', 'label' => 'اعلان آزمایشی ارسال و رسیدنش تأیید شده است', 'done' => $flag('test_email_confirmed'), 'link' => '#jaam-tab-orders'],
            ['id' => 'test_order', 'label' => 'یک سفارش آزمایشی ثبت و کد پیگیری گرفته شده است', 'done' => $flag('test_order'), 'link' => '#jaam-tab-orders'],
            ['id' => 'backup', 'label' => 'از تنظیمات برون‌بری پشتیبان گرفته شده است', 'done' => $flag('backup_exported'), 'link' => '#jaam-tab-tools'],
            ['id' => 'sku', 'label' => 'گزارش سلامت SKU بررسی شده است (SKU تکراری صفر)', 'done' => $flag('sku_health'), 'link' => '#jaam-tab-shop'],
        ];
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_panel_onboarding_items', $items, $ctx);
            if (is_array($filtered) && [] !== $filtered) {
                return array_values($filtered);
            }
        }
        return $items;
    }

    /**
     * Gather onboarding flags from real data, defensively: anything
     * this layer cannot observe stays null («بررسی نشده», item open)
     * rather than a fake tick. Core/agent D can fill the rest via
     * the jaam_panel_onboarding_context filter.
     *
     * @param array<string,mixed> $values
     * @return array<string,mixed>
     */
    public static function onboardingContext(array $values): array
    {
        $text = static fn (string $key): string => is_scalar($values[$key] ?? null)
            ? trim((string) $values[$key]) : '';
        $logo = $values['logo_image'] ?? null;
        $logoSet = is_array($logo)
            ? (int) ($logo['id'] ?? 0) > 0
            : (is_numeric($logo) && (int) $logo > 0);
        $groups = is_array($values['megamenu_groups'] ?? null) ? $values['megamenu_groups'] : [];
        $megamenuConnected = false;
        foreach ($groups as $group) {
            if (is_array($group) && (int) ($group['category_id'] ?? 0) > 0) {
                $megamenuConnected = true;
                break;
            }
        }
        $recipients = [];
        foreach ((array) ($values['notification_recipients'] ?? []) as $row) {
            $email = is_array($row) ? (string) ($row['email'] ?? '') : (string) $row;
            if ('' !== trim($email)) {
                $recipients[] = trim($email);
            }
        }
        // Truthful ticks only (audit merchant §3): schema defaults
        // alone never complete an item — brand needs a real logo,
        // contact needs mobile + a second channel + address,
        // megamenu needs a group wired to a real category, order
        // needs a mode AND a recipient, attribute map reads the
        // real attr_* keys.
        $ctx = [
            'core_active' => CoreOptions::available(),
            'seller_user' => null,
            'brand' => $logoSet && '' !== $text('brand_name'),
            'contact' => '' !== $text('consult_mobile')
                && ('' !== $text('landline_phone') || '' !== $text('contact_email'))
                && '' !== $text('store_address'),
            'system_pages' => null,
            'catalog' => null,
            // No early tick (fix round 3, merchant §1): the
            // all-empty default is NOT a review. Partial map =
            // open (false); all-empty (auto-detect) or all-set
            // counts only after the shop tab was actually saved
            // (jaam_attr_map_reviewed_at stamp in ajaxSaveTab);
            // before that it is unchecked (null).
            'attribute_map' => null,
            'megamenu' => $megamenuConnected,
            'order_mode' => '' !== $text('order_mode') && [] !== $recipients,
            'test_email_confirmed' => false,
            'test_order' => null,
            'backup_exported' => null,
            'sku_health' => null,
        ];
        $attrValues = [$text('attr_brand'), $text('attr_storage'),
            $text('attr_ram'), $text('attr_color')];
        $attrSet = count(array_filter($attrValues, static fn ($v) => '' !== $v));
        if ($attrSet > 0 && $attrSet < 4) {
            $ctx['attribute_map'] = false;
        } elseif (function_exists('get_option')
            && get_option('jaam_attr_map_reviewed_at', false)) {
            $ctx['attribute_map'] = true;
        }
        if (function_exists('get_users')) {
            $sellers = get_users(['role' => 'jaam_shop_manager', 'number' => 1, 'fields' => 'ID']);
            // Seller exists but the §7.2 security checks (app
            // passwords / XML-RPC / daily-account audit) are core
            // data this layer cannot see: open-unchecked, not a tick.
            // Core fills 'seller_security' via the context filter.
            $ctx['seller_user'] = is_array($sellers) && [] !== $sellers ? null : false;
        }
        if (function_exists('wp_count_posts') && function_exists('get_terms')) {
            $products = wp_count_posts('product');
            $published = is_object($products) ? (int) ($products->publish ?? 0) : 0;
            $terms = get_terms(['taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 1]);
            $ctx['catalog'] = $published > 0 && is_array($terms) && [] !== $terms;
        }
        if (function_exists('wc_get_page_id')) {
            $pages = ['shop', 'cart', 'checkout', 'myaccount'];
            $ctx['system_pages'] = array_reduce(
                $pages,
                static fn ($carry, $page) => $carry && wc_get_page_id($page) > 0,
                true
            );
        }
        if (function_exists('get_option')) {
            $ctx['backup_exported'] = (bool) get_option('jaam_last_export_at', false);
            $ctx['test_email_confirmed'] = (bool) get_option('jaam_test_email_confirmed_at', false);
            // Core stamps these when the SKU report / test order
            // actually run; absent stamp stays null (unchecked).
            $sku = get_option('jaam_sku_health_ok', null);
            $ctx['sku_health'] = null === $sku ? null : (bool) $sku;
            $testOrder = get_option('jaam_test_order_done', null);
            $ctx['test_order'] = null === $testOrder ? null : (bool) $testOrder;
        }
        if (function_exists('apply_filters')) {
            $filtered = apply_filters('jaam_panel_onboarding_context', $ctx, $values);
            if (is_array($filtered)) {
                $ctx = array_merge($ctx, $filtered);
            }
            // Core may report the seller security checks separately.
            if (array_key_exists('seller_security', $ctx)) {
                $ctx['seller_user'] = null === $ctx['seller_security']
                    ? $ctx['seller_user'] : (bool) $ctx['seller_security'];
            }
        }
        return $ctx;
    }

    // ---------------------------------------------------------------
    // AJAX endpoints — nonce + capability on every one (§5, §7.1).
    // ---------------------------------------------------------------

    /**
     * Nonce + capability for panel AJAX. A tab save derives
     * from the tab's matrix row; every other endpoint names
     * its matrix action (fix round 4, ADR-027b — no bare
     * manage_options literal): reset_settings,
     * system_pages_and_cache, rollback_revision,
     * export_settings, import_settings. Without core the
     * degraded mirror is manage_options (all five rows are
     * admin-only today, so behaviour is unchanged).
     */
    private static function guardAjax(?string $tabId = null, ?string $action = null): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(self::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            self::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید و سپس ذخیره کنید. تغییرها روی صفحه مانده‌اند.', 403, 'nonce_expired');
        }
        $caps = self::currentCaps();
        if (null !== $tabId) {
            $allowed = self::canSaveTab($tabId, $caps);
        } else {
            $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
            $allowed = null !== $action && class_exists($matrix)
                ? $matrix::allows($caps, $action)
                : in_array('manage_options', $caps, true);
        }
        if (!$allowed) {
            self::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
    }

    private static function jsonError(string $message, int $status, string $code = ''): void
    {
        if (function_exists('wp_send_json_error')) {
            wp_send_json_error(['message' => $message, 'code' => $code], $status);
        }
        throw new \RuntimeException($message); // test seam: no WP JSON layer
    }

    /** @param array<string,mixed> $result normalised core result */
    private static function jsonResult(array $result): void
    {
        $payload = [
            'message' => $result['message'],
            'code' => $result['code'],
            'errors' => $result['errors'],
            'warnings' => $result['warnings'],
            'revision_token' => $result['revision_token'],
            'changes' => $result['changes'] ?? [],
            'confirmation_token' => $result['confirmation_token'] ?? '',
        ];
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException((string) $result['message']);
        }
        if ($result['ok']) {
            wp_send_json_success($payload, $result['status']);
        }
        wp_send_json_error($payload, $result['status']);
    }

    public static function ajaxSaveTab(): void
    {
        $tab = isset($_POST['tab']) && is_scalar($_POST['tab'])
            ? sanitize_text_field(wp_unslash((string) $_POST['tab'])) : '';
        self::guardAjax($tab);
        $fields = isset($_POST['fields']) && is_array($_POST['fields'])
            ? wp_unslash($_POST['fields']) : [];
        $token = isset($_POST['revision_token']) && is_scalar($_POST['revision_token'])
            ? sanitize_text_field(wp_unslash((string) $_POST['revision_token'])) : '';
        $confirmation = isset($_POST['contact_confirmation'])
            && is_scalar($_POST['contact_confirmation'])
            ? sanitize_text_field(wp_unslash((string) $_POST['contact_confirmation'])) : '';
        $result = CoreOptions::saveTab(
            $tab, is_array($fields) ? $fields : [], $token, $confirmation
        );
        // Onboarding attr tick is earned by an actual shop-tab
        // save (fix round 3), never by the all-empty default.
        if (!empty($result['ok']) && 'shop' === $tab
            && function_exists('update_option')) {
            update_option('jaam_attr_map_reviewed_at', time(), false);
        }
        self::jsonResult($result);
    }

    /**
     * Reset one section to schema defaults (destructive, §4.1).
     * manage_options only (§7.1): the seller's tab-save capability
     * must not double as a reset capability (audit WP §7).
     */
    public static function ajaxResetTab(): void
    {
        $tab = isset($_POST['tab']) && is_scalar($_POST['tab'])
            ? sanitize_text_field(wp_unslash((string) $_POST['tab'])) : '';
        self::guardAjax(null, 'reset_settings');
        $token = isset($_POST['revision_token']) && is_scalar($_POST['revision_token'])
            ? sanitize_text_field(wp_unslash((string) $_POST['revision_token'])) : '';
        self::jsonResult(CoreOptions::resetTab($tab, $token));
    }

    /** Reset ALL settings (tools tab, manage_options only, §7.1). */
    public static function ajaxResetAll(): void
    {
        self::guardAjax(null, 'reset_settings');
        $token = isset($_POST['revision_token']) && is_scalar($_POST['revision_token'])
            ? sanitize_text_field(wp_unslash((string) $_POST['revision_token'])) : '';
        self::jsonResult(CoreOptions::resetAll($token));
    }

    /** Permalink flush (tools tab system action, §6 tab 7). */
    public static function ajaxFlushRewrite(): void
    {
        self::guardAjax(null, 'system_pages_and_cache');
        if (!function_exists('flush_rewrite_rules')) {
            self::jsonError('بازسازی پیوندهای یکتا در این محیط در دسترس نیست.', 503, 'flush_unavailable');
        }
        flush_rewrite_rules(false);
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('flush done');
        }
        wp_send_json_success(['message' => 'پیوندهای یکتا بازسازی شد.'], 200);
    }

    public static function ajaxRollback(): void
    {
        self::guardAjax(null, 'rollback_revision');
        $id = isset($_POST['revision_id']) && is_scalar($_POST['revision_id'])
            ? sanitize_text_field(wp_unslash((string) $_POST['revision_id'])) : '';
        $token = isset($_POST['revision_token']) && is_scalar($_POST['revision_token'])
            ? sanitize_text_field(wp_unslash((string) $_POST['revision_token'])) : '';
        self::jsonResult(CoreOptions::rollback($id, $token));
    }

    /**
     * Export download: POST + nonce + manage_options only (§4.3),
     * private/no-store headers, audited by core; we stamp the
     * onboarding backup flag after a successful payload build.
     */
    public static function ajaxExport(): void
    {
        self::guardAjax(null, 'export_settings');
        $payload = CoreOptions::exportPayload();
        if (null === $payload) {
            self::jsonError(CoreOptions::degradeMessage(), 503, 'core_unavailable');
        }
        if (function_exists('update_option')) {
            update_option('jaam_last_export_at', time(), false);
        }
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $payload['filename'] . '"');
            header('Cache-Control: private, no-store');
        }
        echo $payload['json'];
        if (function_exists('wp_die')) {
            wp_die();
        }
    }

    public static function ajaxImportDryRun(): void
    {
        self::guardAjax(null, 'import_settings');
        $data = self::readImportPayload();
        $result = CoreOptions::importDryRun($data);
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException((string) $result['message']);
        }
        if ($result['ok']) {
            wp_send_json_success($result, 200);
        }
        wp_send_json_error($result, 422);
    }

    public static function ajaxImportApply(): void
    {
        self::guardAjax(null, 'import_settings');
        $token = isset($_POST['apply_token']) && is_scalar($_POST['apply_token'])
            ? sanitize_text_field(wp_unslash((string) $_POST['apply_token'])) : '';
        if ('' === $token) {
            self::jsonError('توکن اعمال درون‌ریزی نامعتبر است؛ پیش‌نمایش را دوباره انجام دهید.', 409, 'apply_token_invalid');
        }
        self::jsonResult(CoreOptions::importApply($token, self::readImportPayload(false)));
    }

    /**
     * Read the uploaded/posted import JSON as the RAW string: core
     * binds the apply token to the exact file hash (§4.3), so the
     * bytes must reach dry_run/apply untouched. Size/depth/key caps
     * and schema validation are core's.
     */
    private static function readImportPayload(bool $required = true): string
    {
        $raw = '';
        if (!empty($_FILES['import_file']['tmp_name']) && is_string($_FILES['import_file']['tmp_name'])) {
            // Error + size cap BEFORE reading the file into memory
            // (core cap is 256KB, §4.3; audit WP §12).
            $error = (int) ($_FILES['import_file']['error'] ?? UPLOAD_ERR_NO_FILE);
            $size = (int) ($_FILES['import_file']['size'] ?? 0);
            if (UPLOAD_ERR_OK !== $error) {
                self::jsonError('بارگذاری فایل درون‌ریزی انجام نشد.', 422, 'import_upload_failed');
            }
            if ($size > 262144) {
                self::jsonError('حجم فایل درون‌ریزی بیش از سقف مجاز است.', 422, 'import_too_large');
            }
            if (is_uploaded_file($_FILES['import_file']['tmp_name'])) {
                $raw = (string) file_get_contents($_FILES['import_file']['tmp_name']);
            }
        } elseif (isset($_POST['import_json']) && is_string($_POST['import_json'])) {
            if (strlen($_POST['import_json']) > 262144) {
                self::jsonError('حجم فایل درون‌ریزی بیش از سقف مجاز است.', 422, 'import_too_large');
            }
            $raw = wp_unslash($_POST['import_json']);
        }
        if ('' === trim($raw) && $required) {
            self::jsonError('فایل درون‌ریزی خوانا نیست.', 422, 'import_unreadable');
        }
        return $raw;
    }
    /**
     * Lazy tab-5 slot (fix round 2, seo-perf §3): renders the price
     * editor only when the shop tab is first opened. Nonce + panel
     * view capability; PriceEditor itself re-checks the price
     * capability and renders its own notice without it. Filter
     * params arrive as POST fields and are mapped back to the GET
     * shape PriceEditor reads.
     */
    public static function ajaxTab5Extra(): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(self::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            self::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید.', 403, 'nonce_expired');
        }
        // Price editor HTML needs the bulk_prices row, not
        // any panel view cap (fix round 4 per-tab gate).
        $caps = self::currentCaps();
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        $canBulk = class_exists($matrix)
            ? $matrix::allows($caps, 'bulk_prices')
            : (in_array('manage_options', $caps, true)
                || in_array('jaam_edit_prices', $caps, true));
        if (!$canBulk) {
            self::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
        foreach (['jaam_page', 'jaam_cat'] as $key) {
            if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
                $_GET[$key] = (int) $_POST[$key];
            }
        }
        foreach (['jaam_q', 'jaam_stock_filter'] as $key) {
            if (isset($_POST[$key]) && is_scalar($_POST[$key])) {
                $_GET[$key] = sanitize_text_field(wp_unslash((string) $_POST[$key]));
            }
        }
        $html = '';
        if (function_exists('do_action')) {
            ob_start();
            do_action('jaam_panel_tab5_extra');
            $html = (string) ob_get_clean();
        }
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('tab5 unavailable');
        }
        wp_send_json_success(['html' => $html], 200);
    }

    /**
     * Lazy single-tab panel (fix round 3, panel weight): nonce +
     * panel view capability; unknown tab fails closed (422, no
     * markup). Returns the same inner HTML the eager render
     * ships for that tab.
     */
    public static function ajaxTabPanel(): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(self::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            self::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید.', 403, 'nonce_expired');
        }
        $caps = self::currentCaps();
        if (!self::canView($caps)) {
            self::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
        $tabId = isset($_POST['tab']) && is_scalar($_POST['tab'])
            ? sanitize_text_field(wp_unslash((string) $_POST['tab'])) : '';
        // Unknown/unauthorized tab fails closed with an honest
        // Persian error BEFORE the full context is built (fix
        // round 4, per-tab view cap).
        $known = array_column(CoreOptions::fallbackTabs(), 'id');
        if (!in_array($tabId, $known, true)) {
            self::jsonError('این بخش وجود ندارد.', 422, 'tab_unknown');
        }
        if (!self::canViewTab($tabId, $caps)) {
            self::jsonError(
                'مشاهده این بخش برای حساب شما مجاز نیست؛ اگر لازمش دارید با مدیر کل هماهنگ کنید.',
                403,
                'tab_forbidden'
            );
        }
        // Context scoped to the requested tab (fix round 4,
        // seo-perf §3): revisions/onboarding only for tools,
        // fields/values filtered to this tab.
        $ctx = self::panelContext($caps, false, $tabId);
        $tab = null;
        foreach ((array) $ctx['tabs'] as $candidate) {
            if ((string) $candidate['id'] === $tabId) {
                $tab = $candidate;
                break;
            }
        }
        if (null === $tab) {
            self::jsonError('این بخش وجود ندارد.', 422, 'tab_unknown');
        }
        $fields = array_values(array_filter(
            (array) $ctx['fields'],
            static fn ($field) => (string) $field['tab'] === $tabId
        ));
        $html = self::tabSectionHtml(
            $tab, $fields, (array) $ctx['values'], $caps, $ctx,
            (array) $ctx['onboarding'], !empty($ctx['available'])
        );
        if (!empty($ctx['available']) && self::fieldsNeedTemplates($fields)) {
            // Deferred shared templates (fix round 4): ride the
            // lazy payload of a tab that can open the studio
            // gallery / icon picker; JS clones from the first
            // copy in the DOM, later duplicates stay inert.
            $html .= FieldRenderer::studioGalleryTemplate()
                . FieldRenderer::iconTemplate();
        }
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('tab panel unavailable');
        }
        wp_send_json_success(['html' => $html, 'tab' => $tabId], 200);
    }

    /**
     * Whether a tab's fields can open the studio gallery or
     * icon picker (image/media/icon subfields, recursively) —
     * the shared templates only ship with such a lazy tab.
     *
     * @param list<array<string,mixed>> $fields
     */
    private static function fieldsNeedTemplates(array $fields): bool
    {
        foreach ($fields as $field) {
            $type = (string) ($field['type'] ?? '');
            if (in_array($type, ['image', 'media'], true)
                && !in_array((string) ($field['key'] ?? ''),
                    ['logo_image', 'favicon_image'], true)) {
                return true;
            }
            if ('icon' === (string) ($field['key'] ?? '')) {
                return true;
            }
            $subs = (array) ($field['subfields'] ?? $field['item'] ?? []);
            $subList = [];
            foreach ($subs as $subKey => $sub) {
                if (is_array($sub)) {
                    $subList[] = $sub + ['key' => (string) ($sub['key'] ?? $subKey)];
                }
            }
            if ([] !== $subList && self::fieldsNeedTemplates($subList)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Dismiss the migration banner for this user (fix round
     * 4, ADR-027e): nonce + panel view capability; the
     * dismissal is keyed to this exact migration and audited
     * (migration_banner_dismissed) after it lands — audit
     * failure is reported honestly with the dismissal
     * standing, never a fake success. Without a current
     * migration there is nothing to dismiss (422).
     */
    public static function ajaxDismissMigration(): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(self::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            self::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید.', 403, 'nonce_expired');
        }
        $caps = self::currentCaps();
        if (!self::canView($caps)) {
            self::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
        $migration = CoreOptions::values()['migration'] ?? null;
        if (null === $migration) {
            self::jsonError('پیام مهاجرتی برای بستن نیست.', 422, 'no_migration');
        }
        $userId = function_exists('get_current_user_id')
            ? (int) get_current_user_id() : 0;
        // Persistence is checked (r8): update_user_meta returns
        // false both on failure and on an unchanged value, so
        // the stored key read back is the honest proof. A
        // dismissal that never persisted is an honest failure
        // and is never audited as dismissed.
        if (!self::persistMigrationDismissal(
            $userId, CoreOptions::migrationDismissKey($migration))) {
            self::jsonError(
                'بستن پیام مهاجرت ثبت نشد و پیام همچنان نشان داده می‌شود؛ دوباره تلاش کنید و اگر باز هم نشد با مدیر کل هماهنگ کنید.',
                500, 'dismiss_failed');
        }
        $audit = 'JaamStoreCore\\Roles\\AuditLog';
        if (class_exists($audit)
            && !$audit::recordChecked('migration_banner_dismissed', $userId, [
                'from' => $migration['from'], 'to' => $migration['to'],
                'unknown_keys' => $migration['unknown_keys'],
            ], 'settings', 0)) {
            self::jsonError(
                'پیام بسته شد، ولی ثبت گزارش حسابرسی انجام نشد؛ با مدیر کل هماهنگ کنید.',
                500, 'audit_failed');
        }
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('migration dismissed');
        }
        wp_send_json_success(['message' => 'پیام مهاجرت بسته شد.'], 200);
    }

    /** Store the dismissal key and prove it by reading it back. */
    private static function persistMigrationDismissal(int $userId, string $key): bool
    {
        if ($userId <= 0 || !function_exists('update_user_meta')) {
            return false;
        }
        update_user_meta($userId, '_jaam_migration_banner_dismissed', $key);
        return function_exists('get_user_meta')
            && get_user_meta($userId, '_jaam_migration_banner_dismissed', true) === $key;
    }

    /**
     * System tools (tab 7): nonce + manage_options, then fire the
     * named core hook jaam_panel_tool_{tool}. No handler = honest
     * 503, never fake success (fix round 2 tools-slot wiring).
     */
    public static function ajaxTool(): void
    {
        self::guardAjax(null, 'system_pages_and_cache');
        $tool = isset($_POST['tool']) && is_scalar($_POST['tool'])
            ? sanitize_key(wp_unslash((string) $_POST['tool'])) : '';
        if (!in_array($tool, ['system_pages', 'clear_cache', 'rebuild_index'], true)) {
            self::jsonError('ابزار نامعتبر است.', 422, 'tool_invalid');
        }
        $hook = 'jaam_panel_tool_' . $tool;
        if (!function_exists('has_action') || !has_action($hook)) {
            self::jsonError(
                'این ابزار هنوز در افزونه همراه وصل نشده است.',
                503,
                'tool_unwired'
            );
        }
        $result = apply_filters($hook, null);
        // Handler failure shape (core SystemTools): an explicit
        // ok=false is an error response, never a fake success.
        if (is_array($result) && false === ($result['ok'] ?? true)) {
            self::jsonError(
                is_string($result['message'] ?? null) && '' !== $result['message']
                    ? $result['message'] : 'ابزار انجام نشد.',
                422,
                'tool_failed'
            );
        }
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('tool done');
        }
        wp_send_json_success([
            'message' => is_string($result) && '' !== $result ? $result : 'انجام شد.',
        ], 200);
    }

    /**
     * Persian product/category picker search (JS-P2-T12). Read-only:
     * nonce + any panel view capability. The query is tried as typed
     * and Persian-normalised (ي/ك/ة, diacritics, ZWNJ, digits) so
     * Arabic-keyboard input still finds Persian titles; results are
     * merged unique, capped at 20, and queries under 2 characters
     * return empty without touching the database (core
     * ProductSearch). Empty/network handling is the
     * client's: previous selection is never cleared by a search.
     */
    public static function ajaxSearchItems(): void
    {
        $nonceOk = function_exists('check_ajax_referer')
            && check_ajax_referer(self::NONCE_ACTION, '_wpnonce', false);
        if (!$nonceOk) {
            self::jsonError('نشست شما منقضی شده است؛ دوباره وارد شوید.', 403, 'nonce_expired');
        }
        if (!self::canView(self::currentCaps())) {
            self::jsonError('دسترسی انجام این کار برای شما مجاز نیست.', 403, 'forbidden');
        }
        $query = isset($_POST['q']) && is_scalar($_POST['q'])
            ? sanitize_text_field(wp_unslash((string) $_POST['q'])) : '';
        $type = isset($_POST['type']) && is_scalar($_POST['type'])
            ? sanitize_text_field(wp_unslash((string) $_POST['type'])) : 'product';
        $items = self::searchItems($query, 'category' === $type ? 'category' : 'product');
        if (!function_exists('wp_send_json_success')) {
            throw new \RuntimeException('search unavailable');
        }
        wp_send_json_success(['items' => $items], 200);
    }

    /**
     * Query shape lives in core (Support\ProductSearch, fix round 1
     * SEO/perf §7): ids-only lookups, one title fetch for the capped
     * id list, minimum query length before any database work. The
     * panel is only registered when core is present; without the
     * helper this degrades to no results, never a fatal.
     *
     * @return array<int,array{id:int,title:string,type:string}>
     */
    public static function searchItems(string $query, string $type): array
    {
        if (!class_exists('\\JaamStoreCore\\Support\\ProductSearch')) {
            return [];
        }
        // Sub-minimum queries return before any transient
        // get/set (fix round 4, seo-perf §7): a one-character
        // type-ahead used to cost an option-row read + write.
        if ([] === \JaamStoreCore\Support\ProductSearch::variants($query)) {
            return [];
        }
        // Short cache (fix round 2, seo-perf §7): repeated
        // type-ahead for the same normalised query reuses the
        // transient instead of re-running the LIKE scans. Empty
        // results are cached too (a miss is the expensive case).
        $cacheKey = \JaamStoreCore\Support\ProductSearch::cacheKey($type, $query);
        if (function_exists('get_transient')) {
            $cached = get_transient($cacheKey);
            if (is_array($cached)) {
                return $cached;
            }
        }
        $items = self::searchItemsUncached($query, $type);
        if (function_exists('set_transient')) {
            set_transient(
                $cacheKey,
                $items,
                \JaamStoreCore\Support\ProductSearch::CACHE_TTL
            );
        }
        return $items;
    }

    /** @return array<int,array{id:int,title:string,type:string}> */
    private static function searchItemsUncached(string $query, string $type): array
    {
        $variants = \JaamStoreCore\Support\ProductSearch::variants($query);
        if ([] === $variants) {
            return [];
        }
        if ('category' === $type) {
            if (!function_exists('get_terms')) {
                return [];
            }
            $found = [];
            foreach ($variants as $variant) {
                $terms = get_terms(
                    \JaamStoreCore\Support\ProductSearch::categoryQueryArgs($variant)
                );
                foreach (is_array($terms) ? $terms : [] as $id => $name) {
                    $found[(int) $id] ??= [
                        'id' => (int) $id,
                        'title' => (string) $name, 'type' => 'category',
                    ];
                }
                if (count($found) >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                    break;
                }
            }
            return array_slice(array_values($found), 0, \JaamStoreCore\Support\ProductSearch::LIMIT);
        }
        if (!function_exists('get_posts')) {
            return [];
        }
        $idLists = [];
        foreach ($variants as $variant) {
            $idLists[] = (array) get_posts(
                \JaamStoreCore\Support\ProductSearch::titleQueryArgs($variant)
            );
            // Title results already fill the cap: the SKU
            // postmeta LIKE scan cannot add a visible row, so
            // it does not run (fix round 4, seo-perf §7).
            if (count(\JaamStoreCore\Support\ProductSearch::mergeIds($idLists))
                >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                break;
            }
            // SKU lookup too (Latin codes are how sellers search).
            $idLists[] = (array) get_posts(
                \JaamStoreCore\Support\ProductSearch::skuQueryArgs($variant)
            );
            if (count(\JaamStoreCore\Support\ProductSearch::mergeIds($idLists))
                >= \JaamStoreCore\Support\ProductSearch::LIMIT) {
                break;
            }
        }
        $ids = \JaamStoreCore\Support\ProductSearch::mergeIds($idLists);
        if ([] === $ids) {
            return [];
        }
        $titles = [];
        $posts = get_posts(
            \JaamStoreCore\Support\ProductSearch::titleFetchArgs($ids)
        );
        foreach (is_array($posts) ? $posts : [] as $post) {
            $titles[(int) $post->ID] = (string) $post->post_title;
        }
        $items = [];
        foreach ($ids as $id) {
            if (isset($titles[$id])) {
                $items[] = ['id' => $id, 'title' => $titles[$id], 'type' => 'product'];
            }
        }
        return $items;
    }

    /** Persian/Arabic query normalisation (core helper; mirrors admin-panel.js). */
    public static function normalizeFaQuery(string $text): string
    {
        if (class_exists('\\JaamStoreCore\\Support\\ProductSearch')) {
            return \JaamStoreCore\Support\ProductSearch::normalizeFa($text);
        }
        return trim($text);
    }
}
