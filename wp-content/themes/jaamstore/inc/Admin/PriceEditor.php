<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Tab-5 bulk price editor rendering (JS-P2-T18/T52/T53/T54).
 * Presentation only: all pricing logic lives in jaamstore-core
 * (Pricing/*). Rendered in the panel's tab-5 slot OUTSIDE the schema
 * form, so its admin-post forms are siblings, never nested.
 *
 * One markup, one input set (fix round 1): a single table whose
 * rows become cards on mobile via CSS (admin-panel.css). The old
 * desktop-table + mobile-card duplication submitted every price
 * twice and the hidden card silently overwrote desktop edits.
 * Degrades to a Persian notice without core.
 */
final class PriceEditor
{
    /** Category choices cap for the filter select (fix round 2). */
    public const CATEGORY_CAP = 500;

    /**
     * Apply-wait estimate (fix round 5, merchant §10): GW1
     * measured 50 rows in ~20s on the local stack, i.e. ~0.4s
     * per row; shared hosting is slower, so the UI says
     * «حدود» and warns not to close/re-click. The safe bound
     * text is derived from the core apply constants when core
     * ships them (chunk slice or interim cap — fix round 5 C),
     * so the merchant text can never drift from the mechanism;
     * until then it is honest advice, not a claimed cap.
     */
    public const APPLY_SECONDS_PER_ROW = 0.4;
    public const APPLY_SAFE_ROWS_ADVICE = 100;

    /**
     * Blocked-queue render bound (r10, seo-perf): at most
     * 5 batches (10 retry/abandon forms) with at most 100
     * detailed conflict lines each render in one tab open
     * — 500 lines, matching core's title-lookup cap — and
     * the remainder is announced with counts, never silent.
     * Oldest blocked first (core order), so resolving the
     * shown batches reveals the rest.
     */
    public const BLOCKED_QUEUE_CAP = 5;
    public const CONFLICT_LINE_CAP = 100;

    public static function register(): void
    {
        if (function_exists('add_action')) {
            add_action('jaam_panel_tab5_extra', [self::class, 'render']);
        }
    }

    /**
     * Eager render only when the request already carries price
     * state (filter/pagination GET params or a pending result
     * transient): a plain panel load defers rowsPage+terms to the
     * lazy AJAX slot (fix round 2, seo-perf §3).
     */
    public static function shouldRenderEagerly(): bool
    {
        foreach (['jaam_page', 'jaam_q', 'jaam_cat', 'jaam_stock_filter'] as $key) {
            if (isset($_GET[$key]) && '' !== (string) $_GET[$key] && '0' !== (string) $_GET[$key]) {
                return true;
            }
        }
        return self::hasPendingResult();
    }

    /**
     * A non-draft price result is waiting for this user (GW11):
     * peek only, never consume — PriceEditor::render() stays the
     * read-once consumer inside the shop tab. A draft autosave
     * result never counts (fix round 3: it must not force the
     * eager render or steal tab/focus on next load).
     */
    public static function hasPendingResult(): bool
    {
        if (!function_exists('get_transient') || !function_exists('get_current_user_id')) {
            return false;
        }
        $result = get_transient('jaam_price_result_' . (int) get_current_user_id());
        return false !== $result
            && !(is_array($result) && 'draft_saved' === ($result['kind'] ?? ''));
    }

    public static function render(): void
    {
        if (!class_exists('JaamStoreCore\\Pricing\\BulkPriceEditor')) {
            echo '<p>' . esc_html__('ویرایشگر گروهی قیمت به افزونه جم استور کور نیاز دارد.', 'jaamstore') . '</p>';
            return;
        }
        // Read-once transient BEFORE the capability return (fix
        // round 3, UX): a user without the price capability
        // otherwise kept a stale result that forced eager
        // rendering on every panel load forever.
        $userId = function_exists('get_current_user_id') ? (int) get_current_user_id() : 0;
        $result = function_exists('get_transient')
            ? get_transient('jaam_price_result_' . $userId) : false;
        if (false !== $result && function_exists('delete_transient')) {
            delete_transient('jaam_price_result_' . $userId);
        }
        // Bulk-price gate derives from the matrix bulk_prices
        // row (fix round 4, ADR-027b); the CAPABILITY constant
        // is only the core-matrix-absent degraded mirror.
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        $canBulk = class_exists($matrix)
            ? $matrix::currentUserAllows('bulk_prices')
            : (!function_exists('current_user_can')
                || current_user_can(\JaamStoreCore\Pricing\BulkPriceEditor::CAPABILITY));
        if (!$canBulk) {
            echo '<p>' . esc_html__('برای ویرایش گروهی قیمت، قابلیت ویرایش قیمت لازم است.', 'jaamstore') . '</p>';
            return;
        }
        $filter = [
            'category_id' => isset($_GET['jaam_cat']) ? (int) $_GET['jaam_cat'] : 0,
            'search' => isset($_GET['jaam_q'])
                ? \JaamStoreCore\Pricing\WooPriceRepository::capSearch(
                    sanitize_text_field(wp_unslash((string) $_GET['jaam_q']))) : '',
            'stock_status' => isset($_GET['jaam_stock_filter']) ? sanitize_text_field(wp_unslash((string) $_GET['jaam_stock_filter'])) : '',
            'page' => isset($_GET['jaam_page']) ? (int) $_GET['jaam_page'] : 1,
        ];
        // Query-level pagination (fix round 1 A interface): never
        // load the whole catalog to render one panel page.
        $page = \JaamStoreCore\Pricing\WooPriceRepository::rowsPage(
            max(1, (int) $filter['page']),
            \JaamStoreCore\Pricing\BulkPriceEditor::PAGE_SIZE,
            $filter
        );
        $heldRows = [];
        $heldMeta = null;
        // A held-queue failure is a visible Persian error state
        // (r8), never a silently empty queue that reads as
        // «nothing held» while rows await a decision.
        $heldError = !class_exists('JaamStoreCore\\Pricing\\PricingHooks');
        try {
            if (!$heldError) {
                // Truncation meta travels with the rows (fix
                // round 4): row 501+ is announced, never silent.
                $view = \JaamStoreCore\Pricing\PricingHooks::batchService()->heldQueueView();
                $heldRows = (array) ($view['rows'] ?? []);
                $heldMeta = $view;
            }
        } catch (\Throwable) {
            $heldRows = [];
            $heldError = true;
        }
        $categories = [];
        if (function_exists('get_terms')) {
            // Capped id=>name map (fix round 2, seo-perf §3): never
            // an unbounded term-object load for a filter select. A
            // selected category beyond the cap still renders via
            // the unknown-category option in html().
            $terms = get_terms([
                'taxonomy' => 'product_cat', 'hide_empty' => false,
                'number' => self::CATEGORY_CAP, 'fields' => 'id=>name',
                'orderby' => 'name', 'order' => 'ASC',
            ]);
            foreach (is_array($terms) ? $terms : [] as $id => $name) {
                $categories[] = is_object($name)
                    ? ['id' => (int) $name->term_id, 'name' => (string) $name->name]
                    : ['id' => (int) $id, 'name' => (string) $name];
            }
        }
        $matrix = 'JaamStoreCore\\Roles\\CapabilityMatrix';
        $canApplyHeld = class_exists($matrix)
            ? $matrix::currentUserAllows('apply_held_prices')
            : (function_exists('current_user_can') && current_user_can('manage_options'));
        // Persistent blocked queue (r9, held-queue pattern):
        // rollback_blocked batches are rediscoverable from
        // data, never only from the 600s result transient.
        // Core contract (A, synthesis): batchService()->
        // blockedQueueView(actorId, isAdmin, limit) returning
        // rows/batches + total/truncated; each row carries
        // batch_id, conflict_count, conflicts[{id,title,sku,
        // new_regular,new_sale,new_stock_status}],
        // blocked_at and deadline. Only BLOCKED_QUEUE_CAP
        // batches are requested (r10 payload bound); total
        // still counts the whole queue for the announcement.
        // A missing/throwing core query is a visible alert,
        // never an empty queue.
        $blockedRows = [];
        $blockedMeta = null;
        $blockedError = !class_exists('JaamStoreCore\\Pricing\\PricingHooks');
        try {
            if (!$blockedError) {
                $view = self::blockedQueueView($userId, $canApplyHeld);
                $blockedRows = (array) ($view['rows'] ?? []);
                $blockedMeta = $view;
            }
        } catch (\Throwable) {
            $blockedRows = [];
            $blockedError = true;
        }
        // Conflict identity lookup (r8/r9, bounded r10,
        // coordinated r11): only titles/SKUs for lines
        // that will actually render are looked up — the
        // immediate result's first CONFLICT_LINE_CAP
        // conflicts and the first BLOCKED_QUEUE_CAP queue
        // batches — in one bounded lookup (500 ids total).
        // A queue conflict whose title AND sku keys core
        // already supplied (either may be empty: core
        // looked/filled, empty sku = no SKU or deleted)
        // is NOT looked up again (r11 seo-perf duplicate
        // lookup when sku is empty); if core ever omits
        // either key, the theme lookup resumes and fills
        // both. The product-number fallback stands. A
        // lookup failure falls back to numbers/SKUs core
        // already supplied.
        if (class_exists('JaamStoreCore\\Pricing\\WooPriceRepository')) {
            try {
                $ids = [];
                $collect = static function (array $conflicts, bool $queue) use (&$ids): void {
                    foreach (array_slice($conflicts, 0, self::CONFLICT_LINE_CAP) as $c) {
                        $c = (array) $c;
                        $id = (int) ($c['id'] ?? 0);
                        $coreSupplied = array_key_exists('title', $c)
                            && array_key_exists('sku', $c);
                        $needsLookup = $queue
                            ? !$coreSupplied
                            : empty($c['title']);
                        if ($needsLookup && $id > 0
                            && count($ids) < 500) {
                            $ids[$id] = $id;
                        }
                    }
                };
                $hasResultConflicts = is_array($result)
                    && is_array($result['result']['conflicts'] ?? null);
                if ($hasResultConflicts) {
                    $collect((array) $result['result']['conflicts'], false);
                }
                foreach (array_slice($blockedRows, 0, self::BLOCKED_QUEUE_CAP) as $batch) {
                    $collect(self::conflictRowsOf((array) $batch), true);
                }
                if ([] !== $ids) {
                    $found = [];
                    foreach (\JaamStoreCore\Pricing\WooPriceRepository::rowsByIds(array_values($ids)) as $row) {
                        $found[(int) ($row['id'] ?? 0)] = $row;
                    }
                    $fill = static function (array $conflicts) use ($found): array {
                        foreach (array_slice($conflicts, 0, self::CONFLICT_LINE_CAP, true) as $i => $c) {
                            $c = (array) $c;
                            $row = (array) ($found[(int) ($c['id'] ?? 0)] ?? []);
                            if ('' !== (string) ($row['title'] ?? '')
                                && empty($c['title'])) {
                                $conflicts[$i]['title'] = (string) $row['title'];
                            }
                            if ('' !== (string) ($row['sku'] ?? '')
                                && empty($c['sku'])) {
                                $conflicts[$i]['sku'] = (string) $row['sku'];
                            }
                        }
                        return $conflicts;
                    };
                    if ($hasResultConflicts) {
                        $result['result']['conflicts'] = $fill(
                            (array) $result['result']['conflicts']);
                    }
                    foreach (array_slice($blockedRows, 0, self::BLOCKED_QUEUE_CAP, true) as $i => $batch) {
                        $batch = (array) $batch;
                        if (is_array($batch['conflicts'] ?? null)) {
                            $blockedRows[$i]['conflicts'] = $fill(
                                (array) $batch['conflicts']);
                        }
                    }
                }
            } catch (\Throwable) {
                // Names are guidance; numbers still render.
            }
        }
        echo self::html($page, $filter, is_array($result) ? $result : null, $categories, $canApplyHeld, $heldRows, $heldMeta, $heldError, $blockedRows, $blockedMeta, $blockedError);
    }

    /**
     * Pure HTML builder (unit/e2e fixture friendly).
     *
     * @param array{rows:array,total:int,page:int,pages:int,row_cap?:int,truncated?:bool,omitted_rows?:int} $page
     * @param array<string,mixed> $filter
     * @param array<string,mixed>|null $result last handler result
     * @param list<array{id:int,name:string}> $categories filter choices
     */
    /**
     * Blocked-queue query (core contract, r12): exactly
     * blockedQueueView(actorId, isAdmin, limit) returning
     * rows/total/truncated. No alias tolerance — grep
     * proved core emits no other spelling (audit r12
     * architect), and a missing/throwing query is the
     * visible alert in render(), never an empty queue.
     *
     * @return array{rows:array<int,mixed>,total:int,truncated:bool}
     */
    private static function blockedQueueView(int $userId, bool $isAdmin): array
    {
        $view = \JaamStoreCore\Pricing\PricingHooks::batchService()
            ->blockedQueueView($userId, $isAdmin,
                self::BLOCKED_QUEUE_CAP);
        if (!is_array($view) || !is_array($view['rows'] ?? null)) {
            throw new \RuntimeException('blocked queue shape invalid');
        }
        $rows = array_values($view['rows']);
        $total = max(count($rows),
            self::countOf($view, ['total']));
        return ['rows' => $rows, 'total' => $total,
            'truncated' => !empty($view['truncated'])
                || $total > count($rows)];
    }

    /**
     * Conflict rows under core's one key, `conflicts`
     * (r12: dead alias spellings removed, zero core
     * producers). `conflict_ids` is a real core sibling
     * key, so an ids-only row still lists by number.
     *
     * @param array<string,mixed> $row
     * @return array<int,mixed>
     */
    private static function conflictRowsOf(array $row): array
    {
        if (!empty($row['conflicts'])
            && is_array($row['conflicts'])) {
            return array_values($row['conflicts']);
        }
        if (!empty($row['conflict_ids'])
            && is_array($row['conflict_ids'])) {
            return array_map(
                static fn ($id): array => ['id' => (int) $id],
                array_values($row['conflict_ids']));
        }
        return [];
    }

    /**
     * Largest numeric count core supplied under a real
     * key, top-level or nested in `progress` (the one
     * nested map core emits: total/restored/conflicts).
     * Dead nested-map aliases removed in r12.
     *
     * @param array<string,mixed> $row
     * @param string[] $keys
     */
    private static function countOf(array $row, array $keys): int
    {
        $best = 0;
        foreach ($keys as $key) {
            if (isset($row[$key]) && is_numeric($row[$key])) {
                $best = max($best, (int) $row[$key]);
            }
        }
        if (is_array($row['progress'] ?? null)) {
            foreach ($keys as $key) {
                if (isset($row['progress'][$key])
                    && is_numeric($row['progress'][$key])) {
                    $best = max($best,
                        (int) $row['progress'][$key]);
                }
            }
        }
        return $best;
    }

    /**
     * True when some conflicts cannot be seen in the
     * capped list (count beyond the shown cap, or core
     * flags `conflicts_truncated` without a usable
     * count) — then guidance must be iterative, never
     * «fix all first».
     *
     * @param array<string,mixed> $row
     */
    private static function hasHiddenConflicts(
        array $row, int $shownCount, int $total
    ): bool {
        return $total > min($shownCount, self::CONFLICT_LINE_CAP)
            || !empty($row['conflicts_truncated']);
    }

    public static function html(array $page, array $filter, ?array $result, array $categories = [], bool $canApplyHeld = false, array $heldRows = [], ?array $heldMeta = null, bool $heldError = false, array $blockedRows = [], ?array $blockedMeta = null, bool $blockedError = false): string
    {
        $nonce = static fn (string $action): string => function_exists('wp_nonce_field')
            ? wp_nonce_field($action, '_wpnonce', true, false) : '<input type="hidden" name="_wpnonce" value="">';
        $post = function_exists('admin_url') ? admin_url('admin-post.php') : 'admin-post.php';
        $admin = function_exists('admin_url') ? admin_url('admin.php') : 'admin.php';
        $h = '<section class="jaam-price-editor" aria-label="ویرایشگر گروهی قیمت">';
        $h .= '<h2>ویرایشگر گروهی قیمت</h2>';

        // Filters: GET back to the panel, hash keeps tab 5 active.
        $h .= '<details class="jaam-price-filter-sheet" open><summary class="jaam-touch">فیلترها</summary>'
            . '<form method="get" action="' . esc_url($admin) . '#jaam-tab-shop"'
            . ' class="jaam-price-filters" role="search">'
            . '<input type="hidden" name="page" value="' . esc_attr(Panel::MENU_SLUG) . '">'
            . '<label for="jaam-price-q">جستجو</label>'
            . '<input type="search" id="jaam-price-q" name="jaam_q" class="jaam-touch" value="'
            . esc_attr((string) ($filter['search'] ?? '')) . '" placeholder="نام یا SKU محصول">'
            . '<label for="jaam-price-cat">دسته</label>'
            . '<select id="jaam-price-cat" name="jaam_cat" class="jaam-touch">'
            . '<option value="0">همه دسته‌ها</option>';
        $selectedCat = (int) ($filter['category_id'] ?? 0);
        $catKnown = false;
        foreach ($categories as $category) {
            $catKnown = $catKnown || $category['id'] === $selectedCat;
            $h .= '<option value="' . $category['id'] . '"'
                . ($category['id'] === $selectedCat ? ' selected' : '') . '>'
                . esc_html($category['name']) . '</option>';
        }
        if ($selectedCat > 0 && !$catKnown) {
            $h .= '<option value="' . $selectedCat . '" selected>'
                . esc_html('دسته ' . CoreOptions::faDigits((string) $selectedCat)) . '</option>';
        }
        $h .= '</select>'
            . '<label for="jaam-price-stock">موجودی</label>'
            . '<select id="jaam-price-stock" name="jaam_stock_filter" class="jaam-touch">'
            . '<option value="">همه</option>'
            . '<option value="instock"' . self::sel($filter, 'instock') . '>موجود</option>'
            . '<option value="outofstock"' . self::sel($filter, 'outofstock') . '>ناموجود</option>'
            . '<option value="onbackorder"' . self::sel($filter, 'onbackorder') . '>پیش‌فروش</option>'
            . '</select><button type="submit" class="button jaam-touch">فیلتر</button></form></details>';

        if (null !== $result) {
            $h .= self::resultHtml($result, $nonce, $post, $canApplyHeld);
        }
        $h .= self::heldQueueHtml($heldRows, $nonce, $post, $canApplyHeld, $heldMeta, $heldError);
        $h .= self::blockedQueueHtml($blockedRows, $nonce, $post, $blockedMeta, $blockedError);

        $rows = (array) ($page['rows'] ?? []);
        if (!empty($page['truncated'])) {
            // Row cap hit (fix round 3): say so, with counts —
            // omitted variation rows are reachable by narrowing
            // the filter/search, never silently dropped.
            $h .= '<p class="jaam-hint" role="status">'
                . esc_html(sprintf(
                    'این صفحه به سقف %s ردیف رسیده و %s ردیف (متغیر) از همین صفحه نشان داده نشده است؛ با جستجو یا فیلتر دسته، فهرست را محدود کنید تا به آن‌ها برسید.',
                    CoreOptions::faDigits((string) (int) ($page['row_cap'] ?? count($rows))),
                    CoreOptions::faDigits((string) (int) ($page['omitted_rows'] ?? 0))))
                . '</p>';
        }
        if ([] === $rows) {
            $h .= '<p class="jaam-hint" role="status">محصولی با این فیلتر پیدا نشد؛ '
                . 'جستجو یا دسته را عوض کنید.</p>';
        } else {
            $draftNonce = function_exists('wp_create_nonce')
                ? wp_create_nonce('jaam_price_draft') : '';
            $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-price-form'
                . ' data-jaam-draft-nonce="' . esc_attr($draftNonce) . '"'
                . ' data-jaam-draft-url="' . esc_url($post) . '">'
                . '<p class="jaam-hint" data-jaam-price-draft-status aria-live="polite"></p>'
                . '<input type="hidden" name="action" value="jaam_price_preview">'
                . $nonce('jaam_price_preview');
            $h .= '<div class="jaam-price-table-wrap"><table class="jaam-price-table">'
                . '<caption class="screen-reader-text">قیمت محصولات؛ فقط ردیف‌های انتخاب‌شده تغییر می‌کنند</caption>'
                . '<thead><tr>'
                . '<th scope="col"><label class="jaam-check" for="jaam-price-select-all">'
                . '<input type="checkbox" id="jaam-price-select-all" data-jaam-price-select-all>'
                . '<span class="screen-reader-text">انتخاب همه ردیف‌های این صفحه</span></label></th>'
                . '<th scope="col">محصول</th><th scope="col">SKU</th>'
                . '<th scope="col">قیمت عادی (تومان)</th>'
                . '<th scope="col">قیمت فروش ویژه (تومان)</th>'
                . '<th scope="col">موجودی</th></tr></thead><tbody>';
            foreach ($rows as $row) {
                $h .= '<tr>' . self::rowCells($row) . '</tr>';
            }
            $h .= '</tbody></table></div>';
            $h .= '<div class="jaam-price-applybar">'
                . '<span data-jaam-price-selected-count aria-live="polite">'
                . esc_html(CoreOptions::faDigits('0')) . ' ردیف انتخاب شده</span>'
                . '<label for="jaam-percent-regular">تغییر درصدی قیمت عادی</label>'
                . '<input type="number" step="0.1" id="jaam-percent-regular" class="jaam-touch"'
                . ' name="jaam_percent_regular" placeholder="مثلاً ۵ یا ۵-" dir="ltr">'
                . '<label for="jaam-percent-sale">تغییر درصدی فروش ویژه</label>'
                . '<input type="number" step="0.1" id="jaam-percent-sale" class="jaam-touch"'
                . ' name="jaam_percent_sale" placeholder="مثلاً ۵ یا ۵-" dir="ltr">'
                . '<button type="submit" class="button button-primary jaam-touch">پیش‌نمایش تفاوت</button>'
                . '<p class="jaam-hint">درصد فقط روی ردیف‌های انتخاب‌شده اعمال می‌شود؛ '
                . 'عدد مثبت یعنی گران‌تر و عدد منفی یعنی ارزان‌تر (مثلاً ۵ یعنی پنج درصد گران‌تر).</p>'
                . '</div></form>';
            $h .= self::paginationHtml($page, $filter, $admin);
        }

        $h .= '<h3>فایل قیمت، گزارش و پیش‌نویس</h3>'
            . '<p class="jaam-hint">برون‌بری و درون‌ریزی فایل قیمت، گزارش سلامت کد کالا و '
            . 'بازیابی پیش‌نویس ذخیره خودکار از این بخش انجام می‌شود.</p>';
        // CSV export/import (sibling forms, never nested).
        $h .= '<form method="post" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="jaam_price_csv_export">'
            . $nonce('jaam_price_csv_export')
            . '<button type="submit" class="button jaam-touch">برون‌بری CSV قیمت‌ها</button></form>';
        $h .= '<form method="post" enctype="multipart/form-data" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="jaam_price_csv_import">'
            . $nonce('jaam_price_csv_import')
            . '<label for="jaam-price-csv">درون‌ریزی CSV</label>'
            . '<input type="file" id="jaam-price-csv" class="jaam-touch" name="jaam_csv" accept=".csv">'
            . '<button type="submit" class="button jaam-touch">اعتبارسنجی و پیش‌نمایش CSV</button></form>';
        // SKU health report (T59) + draft recovery (T61): core
        // handlers existed with no UI (fix round 2 wiring).
        $h .= '<form method="post" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="jaam_price_sku_report">'
            . $nonce('jaam_price_sku_report')
            . '<button type="submit" class="button jaam-touch">گزارش سلامت SKU</button></form>';
        $h .= '<form method="post" action="' . esc_url($post) . '">'
            . '<input type="hidden" name="action" value="jaam_price_draft_recover">'
            . $nonce('jaam_price_draft_recover')
            . '<button type="submit" class="button jaam-touch">بازیابی پیش‌نویس قیمت</button>'
            . '<span class="jaam-hint">پیش‌نویس ذخیره خودکار شما (تا ۷ روز) روی جدول می‌نشیند؛ '
            . 'قیمت واقعی تا پیش‌نمایش و اعمال تغییر نمی‌کند.</span></form>';
        $h .= '</section>';
        return $h;
    }

    /**
     * Pagination links preserving the filter + tab hash.
     *
     * @param array{total:int,page:int,pages:int} $page
     * @param array<string,mixed> $filter
     */
    private static function paginationHtml(array $page, array $filter, string $admin): string
    {
        $current = max(1, (int) ($page['page'] ?? 1));
        $pages = max(1, (int) ($page['pages'] ?? 1));
        $total = (int) ($page['total'] ?? 0);
        $url = static function (int $target) use ($filter, $admin): string {
            $query = [
                'page' => Panel::MENU_SLUG,
                'jaam_page' => $target,
                'jaam_q' => (string) ($filter['search'] ?? ''),
                'jaam_cat' => (int) ($filter['category_id'] ?? 0),
                'jaam_stock_filter' => (string) ($filter['stock_status'] ?? ''),
            ];
            return $admin . '?' . http_build_query($query) . '#jaam-tab-shop';
        };
        $h = '<nav class="jaam-price-pagination" aria-label="صفحه‌بندی قیمت‌ها">'
            . '<span>صفحه ' . esc_html(CoreOptions::faDigits((string) $current))
            . ' از ' . esc_html(CoreOptions::faDigits((string) $pages))
            . ' — ' . esc_html(CoreOptions::faDigits((string) $total)) . ' محصول والد</span>';
        if ($current > 1) {
            $h .= '<a class="button jaam-touch" href="' . esc_url($url($current - 1)) . '">صفحه قبل</a>';
        }
        if ($current < $pages) {
            $h .= '<a class="button jaam-touch" href="' . esc_url($url($current + 1)) . '">صفحه بعد</a>';
        }
        return $h . '</nav>';
    }

    /** @param array<string,mixed> $filter */
    private static function sel(array $filter, string $value): string
    {
        return ($filter['stock_status'] ?? '') === $value ? ' selected' : '';
    }

    /** @param array<string,mixed> $row */
    private static function titleText(array $row): string
    {
        $title = (string) ($row['title'] ?? '');
        if ('variation' === ($row['type'] ?? '')) {
            $title .= ' (متغیر)';
        }
        return $title;
    }

    /** @param array<string,mixed> $row */
    private static function title(array $row): string
    {
        $title = esc_html(self::titleText($row));
        if (!empty($row['inquiry'])) {
            $title .= ' <span class="jaam-inquiry-badge">استعلامی</span>';
        }
        return $title;
    }

    /**
     * The single input set for a row, each labelled with the product
     * name so screen-reader and mobile-card users know the row.
     *
     * @param array<string,mixed> $row
     */
    private static function rowCells(array $row): string
    {
        $id = (int) $row['id'];
        $title = self::titleText($row);
        $check = '<label class="jaam-check"><input type="checkbox" name="jaam_selected[]" value="' . $id . '"'
            . ' data-jaam-price-select aria-label="' . esc_attr('انتخاب ' . $title) . '"></label>';
        $regular = '<input type="number" min="0" inputmode="numeric" class="jaam-touch"'
            . ' name="jaam_regular[' . $id . ']" aria-label="' . esc_attr('قیمت عادی ' . $title) . '"'
            . ' value="' . esc_attr(null === ($row['regular_price'] ?? null)
                ? '' : (string) (int) $row['regular_price']) . '">';
        $sale = '<input type="number" min="0" inputmode="numeric" class="jaam-touch"'
            . ' name="jaam_sale[' . $id . ']" aria-label="' . esc_attr('قیمت فروش ویژه ' . $title) . '"'
            . ' value="' . esc_attr(null === ($row['sale_price'] ?? null)
                ? '' : (string) (int) $row['sale_price']) . '">';
        $stock = '<select name="jaam_stock[' . $id . ']" class="jaam-touch"'
            . ' aria-label="' . esc_attr('موجودی ' . $title) . '">'
            . '<option value="instock"' . ('instock' === $row['stock_status'] ? ' selected' : '') . '>موجود</option>'
            . '<option value="outofstock"' . ('outofstock' === $row['stock_status'] ? ' selected' : '') . '>ناموجود</option>'
            . '<option value="onbackorder"' . ('onbackorder' === $row['stock_status'] ? ' selected' : '') . '>پیش‌فروش</option>'
            . '</select>';
        return '<td data-label="انتخاب">' . $check . '</td>'
            . '<td data-label="محصول">' . self::title($row) . '</td>'
            . '<td data-label="SKU" dir="ltr">' . esc_html((string) ($row['sku'] ?? '')) . '</td>'
            . '<td data-label="قیمت عادی (تومان)">' . $regular . '</td>'
            . '<td data-label="قیمت فروش ویژه (تومان)">' . $sale . '</td>'
            . '<td data-label="موجودی">' . $stock . '</td>';
    }

    /**
     * Diff preview / apply report with the canon wording:
     * «X ردیف اعمال می‌شود، Y ردیف ناهنجار نگه داشته می‌شود».
     * Applying asks the panel confirm dialog (§5.2) via
     * data-jaam-confirm-submit; the admin held-row override is an
     * explicit checkbox only manage_options sees.
     *
     * @param array<string,mixed> $result
     */
    private static function resultHtml(array $result, callable $nonce, string $post, bool $canApplyHeld): string
    {
        // Live region wraps only the summary text (JS focuses it);
        // interactive forms stay outside role=status (audit ux §1).
        $h = '<div class="jaam-price-result">'
            . '<p class="jaam-price-result-summary" role="status" tabindex="-1"'
            . ' data-jaam-price-result data-jaam-price-result-kind="'
            . esc_attr((string) ($result['kind'] ?? '')) . '">';
        $kind = (string) ($result['kind'] ?? '');
        if (isset($result['preview']) && is_array($result['preview'])) {
            $counts = (array) ($result['preview']['counts'] ?? []);
            $fa = static fn ($n): string => CoreOptions::faDigits((string) (int) $n);
            $h .= esc_html($fa($counts['changed'] ?? 0)) . ' ردیف اعمال می‌شود، '
                . esc_html($fa($counts['held'] ?? 0)) . ' ردیف ناهنجار نگه داشته می‌شود، '
                . esc_html($fa($counts['unchanged'] ?? 0)) . ' ردیف بدون تغییر، '
                . esc_html($fa($counts['invalid'] ?? 0)) . ' ردیف نامعتبر.</p>';
            // Sale price is never blind (fix round 5, UX §2):
            // old/new/percent carry BOTH regular and sale, the
            // reason a row is held is stated in plain Persian,
            // and same-named variations are told apart by SKU.
            $h .= '<div class="jaam-price-diff-wrap"><table class="jaam-price-diff">'
                . '<caption class="screen-reader-text">پیش‌نمایش تفاوت قیمت‌ها</caption>'
                . '<thead><tr><th scope="col">محصول</th><th scope="col">قیمت فعلی (تومان)</th>'
                . '<th scope="col">قیمت پیشنهادی (تومان)</th><th scope="col">درصد</th><th scope="col">وضعیت</th></tr></thead><tbody>';
            foreach ((array) $result['preview']['rows'] as $row) {
                $row = (array) $row;
                $h .= '<tr><td data-label="محصول">' . esc_html((string) ($row['title'] ?? ''))
                    . self::skuHtml($row) . '</td>'
                    . '<td data-label="قیمت فعلی (تومان)">' . self::pricePairHtml(
                        $row['expected_regular'] ?? null, $row['expected_sale'] ?? null) . '</td>'
                    . '<td data-label="قیمت پیشنهادی (تومان)">' . self::pricePairHtml(
                        $row['new_regular'] ?? null, $row['new_sale'] ?? null) . '</td>'
                    . '<td data-label="درصد">' . self::percentPairHtml($row) . '</td>'
                    . '<td data-label="وضعیت">' . esc_html(self::statusFa((string) ($row['status'] ?? '')))
                    . (!empty($row['inquiry']) ? ' — استعلامی (حفظ می‌شود)' : '')
                    . self::reasonsHtml($row)
                    . '</td></tr>';
            }
            $h .= '</tbody></table></div>';
            $h .= self::csvErrorsHtml((array) ($result['errors'] ?? []));
            $held = (int) ($counts['held'] ?? 0);
            $changed = (int) ($counts['changed'] ?? 0);
            $wait = self::applyWaitText($changed);
            $h .= '<p class="jaam-hint" role="note">' . esc_html($wait) . '</p>';
            $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                . ' data-jaam-confirm-title="اعمال قیمت‌ها"'
                . ' data-jaam-confirm-message="' . esc_attr(
                    $fa($changed) . ' ردیف اعمال می‌شود و '
                    . $fa($held) . ' ردیف ناهنجار نگه داشته می‌شود. قیمت‌های فعلی در گزارش دسته '
                    . 'ثبت می‌شود تا بازگردانی ممکن باشد. ' . $wait
                ) . '" data-jaam-confirm-ok="اعمال قیمت‌ها">'
                . '<input type="hidden" name="action" value="jaam_price_apply">'
                . $nonce('jaam_price_apply')
                . '<input type="hidden" name="batch_id" value="' . esc_attr((string) ($result['batch_id'] ?? '')) . '">'
                . '<input type="hidden" name="apply_token" value="' . esc_attr((string) ($result['token'] ?? '')) . '">';
            if ($canApplyHeld && $held > 0) {
                $h .= '<label class="jaam-check"><input type="checkbox" name="jaam_apply_held" value="1"> '
                    . 'ردیف‌های ناهنجار نگه‌داشته را هم اعمال کن (فقط مدیر کل)</label>';
            }
            $h .= '<button type="submit" class="button button-primary jaam-touch">تأیید پیش‌نمایش و اعمال</button></form>';
        } elseif ('held_reject' === $kind || 'held_approve' === $kind) {
            $error = (string) (($result['result'] ?? [])['error'] ?? '');
            $h .= !empty($result['ok'])
                ? ('held_reject' === $kind
                    ? 'ردیف نگه‌داشته رد شد و قیمت فعلی محصول سر جایش ماند؛ بقیه ردیف‌های صف همچنان منتظر تصمیم‌اند.</p>'
                    : 'قیمت نگه‌داشته این ردیف قبول و اعمال شد؛ بقیه ردیف‌های صف همچنان منتظر تصمیم‌اند.</p>')
                : esc_html(self::heldDecisionErrorFa($kind, $error)) . '</p>';
        } elseif ('csv_preview' === $kind
            && !is_array($result['preview'] ?? null)) {
            // File too large/missing: preview is null and the
            // only payload is the row-error list (r8) — the
            // Persian file sentence stands, never success.
            $errors = (array) ($result['errors'] ?? []);
            $first = (string) (($errors[0] ?? [])['error']
                ?? 'file_too_large_or_missing');
            // The file sentence prints once (r9 UX): the
            // summary already says it, so the file-level list
            // entry repeating it verbatim is dropped; any
            // further errors still list below.
            $rest = $errors;
            if ([] !== $rest
                && 0 === (int) (((array) $rest[0])['line'] ?? 0)) {
                array_shift($rest);
            }
            $h .= esc_html(self::csvErrorFa($first)) . '</p>'
                . self::csvErrorsHtml(array_values($rest));
        } elseif (in_array($kind, ['rollback_abandon',
            'blocked_abandon', 'rollback_accept'], true)) {
            // Audited abandon/accept of a blocked batch (r9):
            // terminal — conflict prices stay as they are and
            // the batch leaves the blocked queue for good.
            $error = (string) (($result['result'] ?? [])['error']
                ?? $result['error'] ?? '');
            $h .= (!empty($result['ok']) && '' === $error)
                ? 'بازگردانی این دسته کنار گذاشته شد و قیمت فعلی ردیف‌های تعارض سر جایشان ماند؛ '
                    . 'دسته از فهرست دسته‌های مسدود بیرون آمد و تصمیم با دلیلش در گزارش حسابرسی ثبت شد.</p>'
                : esc_html(self::resultErrorFa($kind,
                    '' !== $error ? $error : 'abandon_failed')) . '</p>';
        } elseif (false === ($result['ok'] ?? true)
            && '' !== (string) ($result['error'] ?? '')) {
            // Flat handler errors (r8): held-child and preview
            // percent errors arrive at top level, not under
            // `result`; they take the same Persian map and
            // must never fall through to a success sentence.
            $h .= esc_html(self::resultErrorFa(
                $kind, (string) $result['error'])) . '</p>'
                . self::csvErrorsHtml((array) ($result['errors'] ?? []));
        } elseif (isset($result['result']) && is_array($result['result'])) {
            $r = (array) $result['result'];
            $error = (string) ($r['error'] ?? '');
            $fa = static fn ($n): string => CoreOptions::faDigits((string) (int) $n);
            // Kind-aware summary (r7): a rollback slice never
            // reads «اعمال‌شده»; an error with no row outcomes
            // never reads as a misleading all-zero summary —
            // the Persian error sentence stands instead.
            $progress = (array) ($r['progress'] ?? []);
            // Cumulative restored (r9 merchant): slice 2+
            // must read «تا اینجا» over ALL slices, so the
            // summary takes core's cumulative progress count
            // (restored_cumulative / progress.restored),
            // never only this slice's restored list.
            $doneCount = 'rollback' === $kind
                ? self::cumulativeRestored($r, $progress)
                : count((array) ($r['applied'] ?? []));
            $heldN = count((array) ($r['held'] ?? []));
            $conflicts = self::conflictRowsOf($r);
            $conflictN = max(count($conflicts), self::countOf($r,
                ['conflict_count', 'conflicts']));
            // >100 conflicts (r11 UX): rows past the cap
            // have no visible applied target, so guidance
            // is iterative (fix shown, retry, hidden rows
            // surface in the same list, repeat) — never
            // «fix all before the first retry slice».
            $hiddenConflicts = self::hasHiddenConflicts(
                $r, count($conflicts), $conflictN);
            // Partial/all-conflict rollback seals rollback_blocked
            // in core (r8) with conflict rows retryable and a
            // non-ok result; accept every spelling of that
            // contract (core r8: partial = rollback_conflicts,
            // all = all_conflicts, both complete=true non-ok;
            // audit-failed blocked seal = audit_failed with
            // no rows remaining) so the retry surface renders
            // whichever exact shape core ships.
            $blockedConflicts = 'rollback' === $kind && $conflictN > 0
                && (!empty($r['complete'])
                    || in_array($error, ['all_conflicts',
                        'rollback_conflicts', 'partial_conflicts',
                        'rollback_partial_conflicts'], true)
                    || ('audit_failed' === $error
                        && 0 === (int) ($progress['remaining'] ?? -1)));
            $errorFa = '' !== $error ? self::resultErrorFa($kind, $error) : '';
            if ($blockedConflicts && $hiddenConflicts
                && in_array($error, ['all_conflicts',
                    'rollback_conflicts', 'partial_conflicts',
                    'rollback_partial_conflicts', ''], true)) {
                // Iterative summary (r11 UX): hidden rows
                // have no visible target yet, so the
                // all-rows sentence would be unexecutable.
                $errorFa = ($doneCount > 0
                    ? 'بازگردانی کامل نشد: بخشی از ردیف‌ها برگشت، ولی قیمت فعلی ردیف‌های تعارض از زمان اعمال عوض شده بود و بازنویسی نشد؛ '
                    : 'بازگردانی انجام نشد: قیمت فعلی ردیف‌های تعارض از زمان اعمال عوض شده است و هیچ قیمتی بازنویسی نشد؛ ')
                    . 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
                    . 'و تلاش دوباره را بزنید تا بقیه هم در همین فهرست دیده شوند.';
            }
            if ('audit_failed' === $error && $blockedConflicts) {
                // Blocked audit summary matches the retry
                // button + fix-first order (r9 UX): never
                // «press continue» before fixing prices.
                $errorFa = 'ثبت گزارش حسابرسی بازگردانی انجام نشد و دسته مسدود شده است؛ '
                    . ($hiddenConflicts
                        ? 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
                            . 'و «تلاش دوباره بازگردانی دسته» را بزنید تا بقیه هم در همین فهرست دیده شوند.'
                        : 'اول قیمت و وضعیت موجودی ردیف‌های تعارض را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید، '
                            . 'بعد «تلاش دوباره بازگردانی دسته» را بزنید.');
            }
            if ('' === $errorFa && $blockedConflicts) {
                $errorFa = self::resultErrorFa($kind,
                    $doneCount > 0 ? 'partial_conflicts' : 'all_conflicts');
            } elseif ('' === $errorFa && 'apply' === $kind
                && !empty($r['complete']) && $conflictN > 0) {
                // Final apply summary is never a bare count (r8).
                $errorFa = 'ردیف‌های تعارض بازنویسی نشدند؛ برای آن‌ها پیش‌نمایش تازه بگیرید.';
            }
            if ('' !== $errorFa && 0 === $doneCount + $heldN + $conflictN) {
                $h .= esc_html($errorFa) . '</p>';
            } else {
                $h .= ('rollback' === $kind
                    ? 'بازگردانده‌شده: ' . esc_html($fa($doneCount))
                    : 'اعمال‌شده: ' . esc_html($fa($doneCount))
                        . '، نگه‌داشته‌شده: ' . esc_html($fa($heldN)))
                    . '، تعارض: ' . esc_html($fa($conflictN))
                    . ('' !== $errorFa ? '. ' . esc_html($errorFa) : '')
                    . '</p>';
            }
            // Chunked apply, no-JS path (fix round 5 C): one
            // slice ran server-side; progress + same token render
            // a continue form (the JS loop normally drives this
            // without reloads). claim_lost/audit_failed keep the
            // same retry form (r7) — a double-click or a failed
            // audit slice is never a dead end. Held/rollback
            // forms below only make sense once the batch seals.
            $incomplete = 'apply' === $kind
                && empty($r['complete'])
                && (!empty($r['ok'])
                    || in_array($error, ['claim_lost', 'audit_failed'], true))
                && '' !== (string) ($result['token'] ?? '');
            if ($incomplete) {
                $hint = 'claim_lost' === $error
                    ? 'یک برش دیگر از اعمال همین دسته در حال اجراست؛ کمی بعد برای ادامه دکمه زیر را بزنید.'
                    : ('audit_failed' === $error
                        ? 'این برش ثبت نشد؛ برای ادامه دکمه «ادامه اعمال قیمت‌ها» را بزنید.'
                        : 'تا اینجا ' . $fa($progress['done'] ?? 0)
                            . ' از ' . $fa($progress['total'] ?? 0)
                            . ' ردیف انجام شده؛ برای ادامه دکمه زیر را بزنید.');
                $h .= '<p class="jaam-hint" data-jaam-apply-progress>'
                    . esc_html($hint) . '</p>'
                    . '<form method="post" action="' . esc_url($post)
                    . '" data-jaam-continue-submit>'
                    . '<input type="hidden" name="action" value="jaam_price_apply">'
                    . $nonce('jaam_price_apply')
                    . '<input type="hidden" name="batch_id" value="'
                    . esc_attr((string) ($result['batch_id'] ?? $r['batch_id'] ?? '')) . '">'
                    . '<input type="hidden" name="apply_token" value="'
                    . esc_attr((string) $result['token']) . '">'
                    . (!empty($result['apply_held'])
                        ? '<input type="hidden" name="jaam_apply_held" value="1">' : '')
                    . '<button type="submit" class="button button-primary jaam-touch">'
                    . 'ادامه اعمال قیمت‌ها</button></form>';
            }
            // Chunked rollback continuation (fix round 6 E):
            // resubmitting runs the next bounded slice.
            // Blocked conflicts (all or partial, r7+r8) are
            // retryable: nothing diverged was overwritten, and
            // fixing prices back to the applied values BEFORE
            // the first retry slice, then retrying, is the
            // merchant path — never a bare-count dead end.
            // Beyond the line cap that order is iterative
            // per visible page of rows (r11 UX).
            $batchId = (string) ($result['batch_id'] ?? $r['batch_id'] ?? '');
            $rollbackRetry = 'rollback' === $kind && '' !== $batchId
                && ((empty($r['complete'])
                        && (!empty($r['ok'])
                            || in_array($error, ['claim_lost', 'audit_failed'], true)))
                    || $blockedConflicts);
            if ($blockedConflicts
                || ('apply' === $kind && !empty($r['complete'])
                    && $conflictN > 0)) {
                // Blocked conflicts carry the applied
                // regular/sale/stock target per line (r10
                // merchant/UX); apply-complete conflicts
                // were never applied, so they name the
                // products + SKU only, never a false
                // «applied» amount.
                $h .= self::conflictLinesHtml($conflicts,
                    $conflictN, $blockedConflicts,
                    $hiddenConflicts);
            }
            if ($rollbackRetry) {
                $done = self::cumulativeRestored($r, $progress);
                $total = (int) ($progress['total'] ?? 0);
                $remaining = (int) ($progress['remaining'] ?? 0);
                $fixFirst = $hiddenConflicts
                    ? 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
                        . 'و دکمه زیر را بزنید؛ ردیف‌های بعدی بعد از آن در همین فهرست دیده می‌شوند '
                        . 'و همین کار را برای آن‌ها هم تکرار کنید تا تعارضی نماند. '
                        . 'اگر قیمت ردیفی را نمی‌توانید به مقدار اعمال‌شده برگردانید، آن را دستی اصلاح کنید.'
                    : 'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
                        . 'و اصلاح را پیش از نخستین برش تلاش دوباره کامل کنید؛ بعد دکمه زیر را بزنید. '
                        . 'اگر قیمت ردیفی را نمی‌توانید به مقدار اعمال‌شده برگردانید، آن را دستی اصلاح کنید.';
                $hint = $blockedConflicts && 'claim_lost' !== $error
                    ? $fixFirst
                    : ('claim_lost' === $error
                        ? 'یک برش دیگر از بازگردانی همین دسته در حال اجراست؛ کمی بعد برای ادامه دکمه زیر را بزنید.'
                        : ('audit_failed' === $error
                            ? 'ثبت گزارش این برش انجام نشد؛ برای ادامه دکمه «ادامه بازگردانی دسته» را بزنید.'
                            : 'تا اینجا ' . $fa($done)
                                . ($total > 0 ? ' از ' . $fa($total) : '')
                                . ' ردیف بازگردانده شده'
                                . ($remaining > 0
                                    ? ' و ' . $fa($remaining) . ' ردیف مانده است' : '')
                                . '؛ برای ادامه دکمه زیر را بزنید.'
                                . ($conflictN > 0
                                    ? ' ردیف‌های تعارض تا اینجا بازنویسی نشده‌اند؛ '
                                        . 'اول ادامه را تا پایان بزنید، بعد قیمت و وضعیت موجودی‌شان را به مقدار اعمال‌شده دسته برگردانید و تلاش دوباره را بزنید.'
                                    : '')));
                $h .= '<p class="jaam-hint" data-jaam-rollback-progress>'
                    . esc_html($hint) . '</p>'
                    . '<form method="post" action="' . esc_url($post)
                    . '" data-jaam-continue-submit>'
                    . '<input type="hidden" name="action" value="jaam_price_rollback">'
                    . $nonce('jaam_price_rollback')
                    . '<input type="hidden" name="batch_id" value="'
                    . esc_attr($batchId) . '">'
                    . '<button type="submit" class="button button-primary jaam-touch">'
                    . ($blockedConflicts
                        ? 'تلاش دوباره بازگردانی دسته' : 'ادامه بازگردانی دسته')
                    . '</button></form>';
            }
            // Batch rollback (7 days) + held child only for a
            // sealed, error-free apply (r7): an expired/failed
            // apply must not offer rolling back an unsealed
            // batch. Held rows: admin creates the child batch.
            $sealedApply = !$incomplete && '' === $error
                && 'apply' === $kind && '' !== $batchId;
            if ($sealedApply && $canApplyHeld && $heldN > 0) {
                $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                    . ' data-jaam-confirm-title="تصمیم ردیف‌های نگه‌داشته"'
                    . ' data-jaam-confirm-message="برای ردیف‌های ناهنجار نگه‌داشته یک دسته فرزند ساخته می‌شود تا جداگانه بررسی و اعمال شوند."'
                    . ' data-jaam-confirm-ok="ساخت دسته فرزند">'
                    . '<input type="hidden" name="action" value="jaam_price_held_child">'
                    . $nonce('jaam_price_held_child')
                    . '<input type="hidden" name="batch_id" value="' . esc_attr($batchId) . '">'
                    . '<button type="submit" class="button jaam-touch">بررسی ردیف‌های نگه‌داشته</button></form>';
            }
            if ($sealedApply) {
                $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                    . ' data-jaam-confirm-title="بازگردانی دسته قیمت"'
                    . ' data-jaam-confirm-message="قیمت و موجودی این دسته به مقدار پیش از اعمال برمی‌گردد؛ '
                    . 'ردیفی که بعداً دستی عوض شده باشد در گزارش تعارض می‌آید و بازنویسی نمی‌شود."'
                    . ' data-jaam-confirm-ok="بازگردانی دسته">'
                    . '<input type="hidden" name="action" value="jaam_price_rollback">'
                    . $nonce('jaam_price_rollback')
                    . '<input type="hidden" name="batch_id" value="' . esc_attr($batchId) . '">'
                    . '<button type="submit" class="button jaam-touch">بازگردانی این دسته</button></form>';
            }
        } elseif ('sku_report' === ($result['kind'] ?? '') && isset($result['report'])) {
            $report = (array) $result['report'];
            $fa = static fn ($n): string => CoreOptions::faDigits((string) (int) $n);
            $h .= 'گزارش سلامت SKU: از ' . esc_html($fa($report['total'] ?? 0)) . ' محصول، '
                . esc_html($fa(count((array) ($report['missing'] ?? [])))) . ' بدون SKU، '
                . esc_html($fa(count((array) ($report['duplicates'] ?? [])))) . ' SKU تکراری، '
                . esc_html($fa(count((array) ($report['invalid'] ?? [])))) . ' SKU نامعتبر.</p>';
            $fix = (array) ($report['fix_list'] ?? []);
            if ([] === $fix) {
                $h .= '<p class="jaam-success">موردی برای اصلاح نیست.</p>';
            } else {
                $issueFa = ['missing_sku' => 'SKU ندارد', 'duplicate_sku' => 'SKU تکراری',
                    'invalid_sku' => 'SKU نامعتبر'];
                $h .= '<ul class="jaam-sku-fix-list">';
                foreach (array_slice($fix, 0, 100) as $entry) {
                    $entry = (array) $entry;
                    $h .= '<li>' . esc_html((string) ($entry['title'] ?? ''))
                        . ' — ' . esc_html($issueFa[(string) ($entry['issue'] ?? '')] ?? 'نیازمند اصلاح')
                        . ('' !== (string) ($entry['sku'] ?? '')
                            ? ' (<span dir="ltr">' . esc_html((string) $entry['sku']) . '</span>)' : '')
                        . '</li>';
                }
                $h .= '</ul>';
                if (count($fix) > 100) {
                    $h .= '<p class="jaam-hint">فقط ۱۰۰ مورد اول نشان داده شد.</p>';
                }
            }
        } elseif ('draft_recover' === ($result['kind'] ?? '')) {
            $draft = is_array($result['draft'] ?? null) ? $result['draft'] : null;
            $changes = is_array($draft['changes'] ?? null) ? $draft['changes'] : [];
            if ([] === $changes) {
                $h .= 'پیش‌نویس ذخیره‌شده‌ای برای شما نیست یا منقضی شده است.</p>';
            } else {
                $savedAt = (int) ($draft['saved_at'] ?? 0);
                $h .= 'پیش‌نویس شما با '
                    . esc_html(CoreOptions::faDigits((string) count($changes)))
                    . ' ردیف پیدا شد'
                    . ($savedAt > 0 ? ' (سن پیش‌نویس: ' . esc_html(self::ageFa(time() - $savedAt)) . ')' : '')
                    . '.</p>'
                    . '<div data-jaam-price-draft="'
                    . esc_attr((string) (function_exists('wp_json_encode') ? wp_json_encode($changes) : json_encode($changes))) . '">'
                    . '<button type="button" class="button button-primary jaam-touch"'
                    . ' data-jaam-price-draft-apply>نشاندن پیش‌نویس روی جدول</button></div>';
            }
        } elseif ('draft_saved' === $kind) {
            $h .= !empty($result['ok'])
                ? 'پیش‌نویس قیمت‌ها ذخیره شد.</p>'
                : 'ذخیره پیش‌نویس انجام نشد؛ پیش‌نویس قبلی دست نخورد، دوباره تلاش کنید.</p>';
        } elseif (!empty($result['ok'])) {
            $h .= 'نتیجه انجام شد.</p>';
        } else {
            // Unknown/error shape (r8): honest uncertainty with
            // a next step, never a success sentence.
            $h .= 'نتیجه این اقدام مشخص نشد و موفقیتی ثبت نشده است؛ '
                . 'قیمت‌های فعلی را بررسی کنید و اگر لازم بود دوباره تلاش کنید.</p>';
        }
        return $h . '</div>';
    }

    /**
     * Persian sentence for every handler error code (r7+r8):
     * apply/rollback under `result`, held-child and preview
     * percent errors flat at top level. Raw codes never reach
     * the merchant; each sentence says what did NOT change
     * plus the next step. Unknown codes still get an honest
     * kind-aware generic sentence.
     */
    private static function resultErrorFa(string $kind, string $error): string
    {
        $rollback = 'rollback' === $kind;
        $abandon = in_array($kind, ['rollback_abandon',
            'blocked_abandon', 'rollback_accept'], true);
        return match ($error) {
            'all_conflicts' => 'بازگردانی انجام نشد: قیمت فعلی همه ردیف‌ها از زمان اعمال عوض شده است و هیچ قیمتی بازنویسی نشد؛ اول قیمت و وضعیت موجودی همه ردیف‌ها را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید، بعد تلاش دوباره را بزنید.',
            'rollback_conflicts', 'partial_conflicts', 'rollback_partial_conflicts' => 'بازگردانی کامل نشد: بخشی از ردیف‌ها برگشت، ولی قیمت فعلی ردیف‌های تعارض از زمان اعمال عوض شده بود و بازنویسی نشد؛ اول قیمت و وضعیت موجودی آن‌ها را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید، بعد تلاش دوباره را بزنید.',
            'rollback_window_expired' => 'بازگردانی انجام نشد: مهلت هفت‌روزه بازگردانی این دسته گذشته است؛ قیمت‌های فعلی سر جایشان ماندند و اگر لازم است آن‌ها را دستی اصلاح کنید.',
            'actor_mismatch' => $abandon
                ? 'کنار گذاشتن بازگردانی انجام نشد: این دسته را کاربر دیگری اعمال کرده است؛ تعیین تکلیف آن با همان کاربر یا مدیر کل است و دسته همچنان در فهرست دسته‌های مسدود است.'
                : ($rollback
                ? 'بازگردانی انجام نشد: این دسته را کاربر دیگری اعمال کرده است؛ بازگردانی آن با همان کاربر یا مدیر کل است.'
                : 'اعمال انجام نشد: این پیش‌نمایش را کاربر دیگری ساخته است؛ با همان کاربر ادامه دهید یا پیش‌نمایش تازه بگیرید.'),
            'batch_not_applied' => 'بازگردانی انجام نشد: این دسته اعمال‌شده نیست یا قبلاً بازگردانده شده است؛ قیمتی عوض نشد.',
            'claim_lost' => $abandon
                ? 'کنار گذاشتن بازگردانی انجام نشد: اقدام دیگری روی همین دسته در حال اجراست؛ چیزی نوشته نشد، کمی بعد فهرست دسته‌های مسدود را دوباره ببینید.'
                : ($rollback
                ? 'یک برش دیگر از بازگردانی همین دسته در حال اجراست؛ چیزی دوباره نوشته نشد، کمی بعد ادامه دهید.'
                : 'یک برش دیگر از اعمال همین دسته در حال اجراست؛ چیزی دوباره نوشته نشد، کمی بعد ادامه دهید.'),
            'token_expired' => 'مهلت ادامه این اعمال گذشته است؛ ردیف‌های اعمال‌شده سر جایشان می‌مانند و بقیه با بازیابی خودکار کامل می‌شود. برای تغییر تازه، پیش‌نمایش تازه بگیرید.',
            'audit_failed' => $rollback
                ? 'ثبت گزارش حسابرسی بازگردانی انجام نشد؛ برای ادامه دکمه «ادامه بازگردانی دسته» را بزنید.'
                : (in_array($kind, ['rollback_abandon',
                    'blocked_abandon', 'rollback_accept'], true)
                    ? 'ثبت گزارش حسابرسی کنار گذاشتن بازگردانی انجام نشد؛ دسته را در فهرست دسته‌های مسدود بررسی کنید و اگر هنوز آنجاست، دوباره تلاش کنید.'
                    : 'ثبت گزارش حسابرسی اعمال انجام نشد؛ قیمتی بی‌ثبت عوض نشد، برای تلاش دوباره ادامه دهید.'),
            'reason_required', 'abandon_reason_required' => 'کنار گذاشتن بازگردانی انجام نشد: دلیل تصمیم نوشته نشده است؛ دلیل را بنویسید و دوباره تلاش کنید، دسته همچنان در فهرست دسته‌های مسدود است.',
            'batch_not_blocked', 'not_blocked' => 'کنار گذاشتن بازگردانی انجام نشد: این دسته مسدود نیست یا قبلاً تعیین تکلیف شده است؛ قیمتی عوض نشد، صفحه را تازه کنید و فهرست دسته‌های مسدود را دوباره ببینید.',
            'already_terminal', 'already_abandoned' => 'این دسته قبلاً تعیین تکلیف شده است و دیگر در فهرست دسته‌های مسدود نیست؛ قیمتی عوض نشد.',
            'abandon_failed', 'accept_failed' => 'کنار گذاشتن بازگردانی انجام نشد؛ قیمت فعلی ردیف‌های تعارض سر جایشان ماند و دسته همچنان در فهرست دسته‌های مسدود است. دوباره تلاش کنید.',
            'batch_not_found' => $abandon
                ? 'کنار گذاشتن بازگردانی انجام نشد: این دسته پیدا نشد؛ قیمتی عوض نشد، صفحه را تازه کنید و فهرست دسته‌های مسدود را دوباره ببینید.'
                : 'این دسته پیدا نشد؛ قیمتی عوض نشد. صفحه را تازه کنید و پیش‌نمایش تازه بگیرید.',
            'token_consumed' => 'این پیش‌نمایش قبلاً اعمال شده است؛ برای تغییر تازه، پیش‌نمایش تازه بگیرید.',
            'token_invalid' => 'نشانه ادامه این اعمال معتبر نیست؛ قیمتی عوض نشد. پیش‌نمایش تازه بگیرید.',
            'too_many_rows' => 'تعداد ردیف‌های این دسته از سقف مجاز بیشتر است؛ قیمتی عوض نشد. دسته را کوچک‌تر کنید و پیش‌نمایش تازه بگیرید.',
            'parent_not_applied' => 'دسته فرزند ساخته نشد: دسته اصلی هنوز اعمال نشده است؛ اول دسته اصلی را اعمال کنید، بعد ردیف‌های نگه‌داشته را بررسی کنید.',
            'held_child_exists' => 'دسته فرزند تازه ساخته نشد: برای این دسته قبلاً دسته فرزند ساخته شده است؛ همان دسته فرزند را بررسی و تعیین تکلیف کنید.',
            'held_superseded' => 'دسته فرزند ساخته نشد: برای این محصول‌ها پیشنهاد تازه‌تری در صف تصمیم هست؛ همان ردیف‌های تازه‌تر را تعیین تکلیف کنید.',
            'no_held_rows' => 'دسته فرزند ساخته نشد: در این دسته ردیف نگه‌داشته‌ای برای بررسی نیست؛ قیمتی عوض نشد.',
            'held_row_not_found' => 'این ردیف نگه‌داشته پیدا نشد؛ شاید قبلاً تعیین تکلیف شده باشد. صفحه را تازه کنید و صف تصمیم را دوباره ببینید.',
            'percent_invalid' => 'پیش‌نمایش ساخته نشد: درصد واردشده معتبر نیست و قیمتی عوض نشد؛ درصد را به صورت عدد بنویسید (مثلاً ۵ یا ۵-) و دوباره پیش‌نمایش بگیرید.',
            'file_too_large_or_missing', 'file_too_large' => self::csvErrorFa($error),
            'forbidden' => 'اجازه این اقدام را ندارید؛ قیمتی عوض نشد. با مدیر کل هماهنگ کنید.',
            default => match ($kind) {
                'rollback_abandon', 'blocked_abandon', 'rollback_accept' => 'کنار گذاشتن بازگردانی انجام نشد؛ دسته همچنان در فهرست دسته‌های مسدود است و قیمت فعلی ردیف‌های تعارض سر جایشان ماند. دوباره تلاش کنید.',
                'rollback' => 'بازگردانی کامل نشد؛ قیمت‌های فعلی را بررسی کنید و دوباره تلاش کنید.',
                'held_child' => 'دسته فرزند ساخته نشد؛ قیمتی عوض نشد. صفحه را تازه کنید و دوباره تلاش کنید.',
                'preview', 'csv_preview' => 'پیش‌نمایش ساخته نشد؛ قیمتی عوض نشد. ورودی‌ها را بررسی کنید و دوباره پیش‌نمایش بگیرید.',
                default => 'اعمال کامل نشد؛ قیمت‌های فعلی را بررسی کنید و دوباره تلاش کنید.',
            },
        };
    }

    /**
     * Single held-row reject/approve errors (r8). Core
     * audit_failed here means the decision STANDS and only
     * the audit record failed (BulkPriceBatch reject/approve)
     * — the wording says done-but-audit-failed, never
     * not-done, so the admin does not decide twice.
     */
    private static function heldDecisionErrorFa(string $kind, string $error): string
    {
        $reject = 'held_reject' === $kind;
        return match ($error) {
            'audit_failed' => $reject
                ? 'ردیف نگه‌داشته رد شد و قیمت فعلی محصول سر جایش ماند، ولی ثبت گزارش حسابرسی انجام نشد؛ اقدام انجام شده است و دوباره ردش نکنید، با مدیر کل هماهنگ کنید.'
                : 'قیمت نگه‌داشته این ردیف قبول و اعمال شد، ولی ثبت گزارش حسابرسی انجام نشد؛ اقدام انجام شده است و دوباره قبولش نکنید، با مدیر کل هماهنگ کنید.',
            'forbidden' => 'اجازه تصمیم برای ردیف نگه‌داشته را ندارید؛ ردیف همچنان در صف تصمیم است و تصمیم با مدیر کل است.',
            'batch_not_found' => 'این دسته پیدا نشد؛ ردیف تعیین تکلیف نشد. صفحه را تازه کنید و صف تصمیم را دوباره ببینید.',
            'parent_not_applied' => 'تصمیم انجام نشد: دسته اصلی هنوز اعمال نشده است؛ اول دسته اصلی را اعمال کنید، بعد این ردیف را تعیین تکلیف کنید.',
            'held_row_not_found' => 'این ردیف نگه‌داشته پیدا نشد؛ شاید قبلاً تعیین تکلیف شده باشد. صفحه را تازه کنید و صف تصمیم را دوباره ببینید.',
            'held_child_applying' => 'تصمیم انجام نشد: دسته فرزند این ردیف در حال اعمال است؛ اول همان دسته را تعیین تکلیف کنید، بعد دوباره تلاش کنید.',
            'held_child_exists' => 'قبول ردیف انجام نشد: برای این دسته قبلاً دسته فرزند ساخته شده است؛ اول همان دسته فرزند را تعیین تکلیف کنید.',
            'reject_save_failed' => 'رد کردن ردیف ثبت نشد؛ ردیف همچنان در صف تصمیم است و قیمت فعلی محصول سر جایش ماند. دوباره تلاش کنید.',
            'held_conflict' => 'قبول ردیف انجام نشد: قیمت فعلی محصول از زمان نگه‌داشته‌شدن عوض شده است؛ ردیف را با قیمت تازه دوباره بررسی کنید.',
            'held_superseded' => 'قبول ردیف انجام نشد: برای همین محصول پیشنهاد تازه‌تری در صف هست؛ همان ردیف تازه‌تر را تعیین تکلیف کنید.',
            'held_writer_error' => 'قبول ردیف انجام نشد: هنگام ثبت قیمت خطای داخلی رخ داد؛ قیمت فعلی محصول سر جایش ماند و ردیف همچنان در صف تصمیم است؛ دوباره تلاش کنید.',
            'held_row_invalid' => 'قبول ردیف انجام نشد: این ردیف دیگر معتبر نیست؛ قیمت فعلی محصول سر جایش ماند و ردیف همچنان در صف تصمیم است تا ردش کنید.',
            'held_approve_failed', 'no_held_rows' => 'قبول ردیف انجام نشد؛ قیمت فعلی محصول سر جایش ماند و ردیف همچنان در صف تصمیم است. صفحه را تازه کنید و دوباره تلاش کنید.',
            default => $reject
                ? 'رد کردن ردیف انجام نشد؛ ردیف همچنان در صف تصمیم است و قیمت فعلی محصول سر جایش ماند. صفحه را تازه کنید و دوباره تلاش کنید.'
                : self::resultErrorFa('apply', $error),
        };
    }

    /**
     * Persian sentence for every CSV import error code (r8):
     * PriceCsv::parseImport codes plus the handler's
     * file_too_large_or_missing. Raw codes never render;
     * each sentence names the fix and the next step.
     */
    private static function csvErrorFa(string $error): string
    {
        return match ($error) {
            'bad_header' => 'سربرگ فایل درست نیست و هیچ ردیفی خوانده نشد؛ ردیف اول فایل باید دقیقاً sku,regular_price,sale_price,stock_status باشد، فایل را اصلاح کنید و دوباره بارگذاری کنید.',
            'bad_column_count' => 'تعداد ستون‌های این ردیف درست نیست؛ هر ردیف باید چهار ستون داشته باشد، ردیف را اصلاح کنید و فایل را دوباره بارگذاری کنید.',
            'missing_sku' => 'کد کالا (SKU) این ردیف خالی است؛ کد محصول را بنویسید و فایل را دوباره بارگذاری کنید.',
            'duplicate_sku' => 'این کد کالا در فایل تکرار شده است؛ برای هر محصول فقط یک ردیف نگه دارید و فایل را دوباره بارگذاری کنید.',
            'duplicate_sku_in_catalog' => 'این کد کالا در فروشگاه روی چند محصول ثبت شده است؛ اول کدهای تکراری فروشگاه را اصلاح کنید، بعد فایل را دوباره بارگذاری کنید.',
            'unknown_sku' => 'این کد کالا در فروشگاه پیدا نشد؛ املای آن را با کد محصول در فروشگاه چک کنید و فایل را دوباره بارگذاری کنید.',
            'invalid_regular_price' => 'قیمت عادی این ردیف عدد معتبر نیست؛ قیمت را فقط به صورت عدد تومان و بدون جداکننده بنویسید و فایل را دوباره بارگذاری کنید.',
            'invalid_sale_price' => 'قیمت فروش ویژه این ردیف عدد معتبر نیست؛ قیمت را فقط به صورت عدد تومان و بدون جداکننده بنویسید و فایل را دوباره بارگذاری کنید.',
            'price_too_large' => 'قیمت این ردیف بیش از حد بزرگ است؛ عدد قیمت را چک کنید و فایل را دوباره بارگذاری کنید.',
            'sale_not_below_regular' => 'قیمت فروش ویژه این ردیف باید از قیمت عادی کمتر باشد؛ یکی از دو قیمت را اصلاح کنید و فایل را دوباره بارگذاری کنید.',
            'invalid_stock_status' => 'وضعیت موجودی این ردیف معتبر نیست؛ مقدار موجودی باید یکی از instock (موجود)، outofstock (ناموجود) یا onbackorder (پیش‌فروش) باشد، آن را اصلاح کنید و فایل را دوباره بارگذاری کنید.',
            'too_many_rows' => 'تعداد ردیف‌های فایل از سقف مجاز بیشتر است و هیچ ردیفی خوانده نشد؛ فایل را به چند بخش کوچک‌تر تقسیم کنید و هر بخش را جدا بارگذاری کنید.',
            'file_too_large' => 'حجم فایل از سقف مجاز (۲ مگابایت) بیشتر است و هیچ ردیفی خوانده نشد؛ فایل کوچک‌تری انتخاب کنید و دوباره بارگذاری کنید.',
            'file_too_large_or_missing' => 'فایل انتخاب نشده یا حجمش از سقف مجاز (۲ مگابایت) بیشتر است و هیچ ردیفی خوانده نشد؛ فایل CSV درست را انتخاب کنید و دوباره بارگذاری کنید.',
            default => 'این ردیف خوانده نشد؛ مقدارهای آن را با فایل نمونه چک کنید، اصلاح کنید و فایل را دوباره بارگذاری کنید.',
        };
    }

    /**
     * CSV row errors as «ردیف N: <Persian + next step>» (r8);
     * file-level errors (line 0) read «فایل: …». Bounded to
     * 100 shown rows with the remainder counted, never raw
     * English codes. The merchant's own SKU is named (bdi)
     * so the row can be found in the file.
     *
     * @param array<int,mixed> $errors
     */
    private static function csvErrorsHtml(array $errors): string
    {
        if ([] === $errors) {
            return '';
        }
        $hasRowError = false;
        foreach ($errors as $e) {
            $hasRowError = $hasRowError || (int) ((array) $e)['line'] > 0;
        }
        $h = ($hasRowError
            ? '<p class="jaam-hint">ردیف‌های خطادار زیر اعمال نمی‌شوند؛ آن‌ها را در فایل اصلاح کنید و فایل را دوباره بارگذاری کنید.</p>'
            : '')
            . '<ul class="jaam-csv-errors">';
        foreach (array_slice($errors, 0, 100) as $e) {
            $e = (array) $e;
            $line = (int) ($e['line'] ?? 0);
            $sku = trim((string) ($e['sku'] ?? ''));
            $h .= '<li>' . ($line > 0
                    ? 'ردیف ' . esc_html(CoreOptions::faDigits((string) $line))
                    : 'فایل')
                . ': ' . esc_html(self::csvErrorFa((string) ($e['error'] ?? '')))
                . ('' !== $sku
                    ? ' (کد کالا: <bdi dir="ltr">' . esc_html($sku) . '</bdi>)' : '')
                . '</li>';
        }
        $h .= '</ul>';
        if (count($errors) > 100) {
            $h .= '<p class="jaam-hint">'
                . esc_html(sprintf(
                    'فقط ۱۰۰ خطای اول نشان داده شد و %s خطای دیگر هم در فایل هست؛ فایل را اصلاح کنید و دوباره بارگذاری کنید.',
                    CoreOptions::faDigits((string) (count($errors) - 100))))
                . '</p>';
        }
        return $h;
    }

    /**
     * Cumulative restored rows across rollback slices (r9):
     * core A's progress count is cumulative; the restored
     * list may be slice-only, so the largest honest count
     * wins and slice 2 never reads backwards.
     *
     * @param array<string,mixed> $r
     * @param array<string,mixed> $progress
     */
    private static function cumulativeRestored(array $r, array $progress): int
    {
        return max(
            count((array) ($r['restored'] ?? [])),
            (int) ($progress['restored_cumulative']
                ?? $progress['restored_total'] ?? 0),
            (int) ($progress['restored'] ?? 0)
        );
    }

    /**
     * Bounded conflict lines (r8/r9 names, r10 applied
     * target): up to CONFLICT_LINE_CAP lines — name, SKU
     * in <bdi dir="ltr"> so same-named variations are
     * told apart, and for a blocked rollback the applied
     * regular/sale amounts (Persian تومان) plus applied
     * stock status in Persian — with the remainder
     * counted against the true conflict total. When
     * rows hide past the cap the guidance is iterative
     * (r11 UX: fix shown, retry, hidden rows surface
     * in the same list, repeat), never «fix all before
     * the first retry slice». Core A supplies
     * new_regular/new_sale/new_stock_status (queue and
     * immediate blocked result); absent keys are
     * omitted, never fabricated (r12: dead alias
     * tolerance removed, zero core producers). A present-but-null sale/regular reads
     * «ندارد»; an unknown stock code never prints raw.
     *
     * @param array<int,mixed> $conflicts
     */
    private static function conflictLinesHtml(array $conflicts, ?int $total = null, bool $applied = true, bool $hidden = false): string
    {
        $shown = array_slice($conflicts, 0, self::CONFLICT_LINE_CAP);
        $remainder = max(0, ($total ?? count($conflicts))
            - count($shown));
        // Hidden rows exist (r11 UX): the header/remainder
        // say fix-the-shown + retry + repeat, because the
        // hidden applied targets are not visible yet.
        $hidden = $hidden || $remainder > 0;
        $lines = '';
        foreach ($shown as $conflict) {
            $conflict = is_array($conflict) ? $conflict
                : ['id' => (int) $conflict];
            $name = trim((string) ($conflict['title'] ?? ''));
            if ('' === $name) {
                $name = 'محصول شماره ' . CoreOptions::faDigits(
                    (string) (int) ($conflict['id'] ?? 0));
            }
            $sku = trim((string) ($conflict['sku'] ?? ''));
            $line = esc_html($name)
                . ('' !== $sku
                    ? ' (کد کالا: <bdi dir="ltr">' . esc_html($sku) . '</bdi>)'
                    : '');
            if ($applied) {
                $regular = self::appliedValue($conflict, 'new_regular');
                $sale = self::appliedValue($conflict, 'new_sale');
                $parts = [];
                if ($regular[0]) {
                    $parts[] = 'عادی ' . (null === $regular[1]
                        ? 'ندارد' : self::money($regular[1]) . ' تومان');
                }
                if ($sale[0]) {
                    $parts[] = 'فروش ویژه ' . (null === $sale[1]
                        ? 'ندارد' : self::money($sale[1]) . ' تومان');
                }
                if ([] !== $parts) {
                    $line .= ' — قیمت اعمال‌شده دسته: '
                        . esc_html(implode('، ', $parts));
                }
                $stock = self::appliedValue($conflict,
                    'new_stock_status');
                $stockFa = $stock[0] ? [
                    'instock' => 'موجود',
                    'outofstock' => 'ناموجود',
                    'onbackorder' => 'پیش‌فروش',
                ][(string) $stock[1]] ?? '' : '';
                if ('' !== $stockFa) {
                    $line .= '؛ وضعیت موجودی اعمال‌شده: '
                        . esc_html($stockFa);
                }
            }
            $lines .= '<li>' . $line . '</li>';
        }
        $iterative = 'اول همین ردیف‌های دیده‌شده را اصلاح '
            . 'و تلاش دوباره را بزنید؛ بقیه بعد از آن در '
            . 'همین فهرست دیده می‌شوند و همین کار را تکرار '
            . 'کنید تا تعارضی نماند.';
        return '<p class="jaam-hint">محصول‌های تعارض:'
            . ($applied
                ? ($hidden
                    ? ' فقط همین ردیف‌ها اینجا دیده می‌شوند؛ قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده کنار نامشان برگردانید و تلاش دوباره را بزنید تا بقیه هم در همین فهرست دیده شوند.'
                    : ' قیمت و وضعیت موجودی هر ردیف را به مقدار اعمال‌شده کنار نامش برگردانید.')
                : '')
            . '</p><ul class="jaam-conflict-list" data-jaam-rollback-conflicts>'
            . $lines . '</ul>'
            . ($remainder > 0
                ? '<p class="jaam-hint">و ' . esc_html(CoreOptions::faDigits(
                    (string) $remainder)) . ' محصول دیگر هم در تعارض است'
                    . ($applied
                        ? ' که اینجا دیده نمی‌شود؛ قیمت فعلی این محصول‌ها بازنویسی نشد. '
                            . $iterative
                        : '؛ قیمت فعلی این محصول‌ها بازنویسی نشد.')
                    . '</p>'
                : ($hidden && $applied
                    // Core flagged truncation without a
                    // usable count: no number is invented.
                    ? '<p class="jaam-hint">محصول‌های تعارض دیگری هم هست که اینجا دیده نمی‌شود؛ '
                        . 'قیمت فعلی این محصول‌ها بازنویسی نشد. '
                        . $iterative . '</p>'
                    : '<p class="jaam-hint">قیمت فعلی این محصول‌ها بازنویسی نشد.</p>'));
    }

    /**
     * Applied-value read: [present, value] for core's
     * one key (new_regular/new_sale/new_stock_status);
     * a present null stays null («ندارد»), an absent
     * key is not invented. Numeric strings become
     * int تومان. Dead alias keys removed in r12.
     *
     * @param array<string,mixed> $row
     * @return array{0:bool,1:mixed}
     */
    private static function appliedValue(array $row, string $key): array
    {
        if (!array_key_exists($key, $row)) {
            return [false, null];
        }
        $value = $row[$key];
        return [true, is_numeric($value)
            ? (int) round((float) $value) : $value];
    }

    /**
     * Honest merchant instant (r10 UX): no Jalali helper
     * exists in theme/core, so the Gregorian date is
     * labelled «میلادی» with the exact time and the site
     * timezone — the retention deadline is an instant
     * (blocked_at + 90d), never end-of-day, and must not
     * read as a Jalali date.
     */
    private static function dateTimeFa(int $timestamp): string
    {
        if ($timestamp <= 0) {
            return '';
        }
        $tz = new \DateTimeZone('UTC');
        if (function_exists('wp_timezone')) {
            try {
                $candidate = wp_timezone();
                if ($candidate instanceof \DateTimeZone) {
                    $tz = $candidate;
                }
            } catch (\Throwable) {
                // UTC label below stays honest.
            }
        } elseif (function_exists('get_option')) {
            $name = (string) get_option('timezone_string', '');
            if ('' !== $name) {
                try {
                    $tz = new \DateTimeZone($name);
                } catch (\Throwable) {
                    // UTC label below stays honest.
                }
            }
        }
        $when = (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone($tz);
        return CoreOptions::faDigits($when->format('Y-m-d'))
            . ' میلادی، ساعت '
            . CoreOptions::faDigits($when->format('H:i'))
            . ' (منطقه زمانی <bdi dir="ltr">'
            . esc_html($tz->getName()) . '</bdi>)';
    }

    /**
     * Persistent blocked queue (r9, held-queue pattern):
     * rollback_blocked batches from core data — batch code,
     * conflict count + names, blocked date and retention
     * deadline — with retry and audited abandon/accept
     * forms, so a batch is rediscoverable next day, never
     * only inside the 600s result transient. Core seam:
     * retry posts jaam_price_rollback (existing); abandon
     * posts jaam_price_rollback_abandon + batch_id +
     * jaam_abandon_reason (required, audited by core).
     *
     * @param array<int,mixed> $blockedRows
     */
    private static function blockedQueueHtml(array $blockedRows, callable $nonce, string $post, ?array $blockedMeta = null, bool $blockedError = false): string
    {
        $fa = static fn ($n): string => CoreOptions::faDigits((string) (int) $n);
        $h = '<section class="jaam-blocked-queue" aria-label="دسته‌های بازگردانی مسدود">'
            . '<h3>دسته‌های بازگردانی مسدود'
            . ([] !== $blockedRows
                ? ' (' . esc_html($fa(max(count($blockedRows),
                    self::countOf((array) $blockedMeta,
                        ['total'])))) . ' دسته)' : '')
            . '</h3>';
        if ($blockedError) {
            // Visible failure (r8/r9): an unreadable queue
            // must never read as «nothing blocked».
            return $h . '<p class="jaam-hint" role="alert">'
                . 'فهرست دسته‌های بازگردانی مسدود خوانده نشد؛ '
                . 'ممکن است دسته‌هایی منتظر اصلاح قیمت و تلاش دوباره باشند و اینجا دیده نشوند. '
                . 'قیمتی با این خطا عوض نشد؛ صفحه را تازه کنید و اگر باز هم دیده نشد با مدیر کل هماهنگ کنید.</p></section>';
        }
        if ([] === $blockedRows) {
            return $h . '<p class="jaam-hint" role="status">'
                . 'دسته بازگردانی مسدودی نیست؛ اگر بازگردانی دسته‌ای به تعارض بخورد، '
                . 'همان دسته اینجا می‌ماند تا قیمت‌ها را اصلاح و تلاش دوباره را بزنید.</p></section>';
        }
        // Render bound (r10): only the first
        // BLOCKED_QUEUE_CAP batches (and their forms)
        // render, however many rows the caller passed;
        // the rest is announced, never silent.
        $shownRows = array_slice($blockedRows, 0, self::BLOCKED_QUEUE_CAP);
        $queueTotal = max(count($blockedRows), self::countOf(
            (array) $blockedMeta,
            ['total']));
        // Intro guidance is scoped per batch kind (r11
        // iterative >100, r12 mixed queue): the iterative
        // «next rows appear, repeat» promise applies ONLY
        // to shown batches actually hiding rows past the
        // line cap; a shown batch at/under the cap has
        // no hidden rows, so in a mixed queue it gets
        // its own fix-all-visible sentence and is never
        // promised next rows.
        $anyHidden = false;
        $anyComplete = false;
        foreach ($shownRows as $batch) {
            $batch = (array) $batch;
            $rows = self::conflictRowsOf($batch);
            $n = max(count($rows), self::countOf($batch,
                ['conflict_count', 'conflicts']));
            if (self::hasHiddenConflicts($batch, count($rows), $n)) {
                $anyHidden = true;
            } elseif ($n > 0) {
                $anyComplete = true;
            }
        }
        $intro = '';
        if ($anyHidden) {
            $intro .= 'در دسته‌هایی که تعارضشان از ردیف‌های دیده‌شده بیشتر است، '
                . 'اول قیمت و وضعیت موجودی همین ردیف‌های دیده‌شده را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید '
                . 'و تلاش دوباره همان دسته را بزنید؛ ردیف‌های بعدی همان دسته بعد از آن در همین فهرست دیده می‌شوند '
                . 'و همین کار را برای همان دسته تکرار کنید تا تعارضی نماند. ';
        }
        if ($anyComplete) {
            $intro .= ($anyHidden
                    ? 'در بقیه دسته‌های نشان‌داده‌شده همه ردیف‌های تعارض همین‌جا دیده می‌شوند و ردیف پنهانی ندارند؛ '
                    : '')
                . 'اول قیمت و وضعیت موجودی همه ردیف‌های تعارض'
                . ($anyHidden ? ' آن‌ها' : '')
                . ' را به مقدار اعمال‌شده دسته (کنار نام هر محصول) برگردانید و اصلاح را '
                . 'پیش از نخستین برش تلاش دوباره کامل کنید؛ بعد تلاش دوباره'
                . ($anyHidden ? ' همان دسته' : '')
                . ' را بزنید. ';
        }
        $h .= '<p class="jaam-hint">بازگردانی این دسته‌ها به تعارض خورده است: '
            . 'قیمت فعلی ردیف‌های تعارض از زمان اعمال عوض شده و بازنویسی نشده است. '
            . $intro
            . 'اگر قیمت فعلی را نگه می‌دارید، بازگردانی را با دلیل کنار بگذارید تا دسته تعیین تکلیف شود.</p>';
        if ($queueTotal > count($shownRows)) {
            $h .= '<p class="jaam-hint" role="status">'
                . esc_html(sprintf(
                    'فقط %s دسته اول از %s دسته نشان داده شده و %s دسته دیگر در صف هست؛ اول همین دسته‌ها را تعیین تکلیف کنید تا بقیه هم دیده شوند.',
                    $fa(count($shownRows)),
                    $fa($queueTotal),
                    $fa($queueTotal - count($shownRows))))
                . '</p>';
        }
        foreach ($shownRows as $index => $batch) {
            $batch = (array) $batch;
            $batchId = (string) ($batch['batch_id'] ?? '');
            $code = substr(preg_replace('/[^A-Za-z0-9]/', '', $batchId), -6);
            $conflicts = self::conflictRowsOf($batch);
            $conflictN = max(count($conflicts),
                self::countOf($batch,
                    ['conflict_count', 'conflicts']));
            $hidden = self::hasHiddenConflicts(
                $batch, count($conflicts), $conflictN);
            $restored = self::countOf($batch,
                ['restored_count', 'restored_total', 'restored']);
            $totalRows = self::countOf($batch,
                ['total_rows', 'total']);
            $blockedAt = (int) ($batch['blocked_at']
                ?? $batch['blocked_since'] ?? 0);
            $deadline = (int) ($batch['deadline']
                ?? $batch['retention_deadline'] ?? 0);
            $h .= '<article class="jaam-blocked-batch" data-jaam-blocked-batch>'
                . '<h4>دسته با کد <bdi dir="ltr">' . esc_html($code)
                . '</bdi> — ' . esc_html($fa($conflictN))
                . ' ردیف تعارض'
                . ($totalRows > 0
                    ? '، ' . esc_html($fa($restored)) . ' از '
                        . esc_html($fa($totalRows))
                        . ' ردیف بازگردانده شده' : '')
                . '</h4>'
                . ($blockedAt > 0
                    ? '<p class="jaam-hint">از ' . self::dateTimeFa($blockedAt)
                        . ' مسدود شده است'
                        . ($deadline > 0
                            ? ' و تا ' . self::dateTimeFa($deadline)
                                . ' برای اصلاح و تلاش دوباره در این فهرست می‌ماند؛ '
                                . 'پیش از آن لحظه تعیین تکلیفش کنید'
                            : '')
                        . '.</p>'
                    : ($deadline > 0
                        ? '<p class="jaam-hint">تا '
                            . self::dateTimeFa($deadline)
                            . ' برای اصلاح و تلاش دوباره در این فهرست می‌ماند؛ '
                            . 'پیش از آن لحظه تعیین تکلیفش کنید.</p>'
                        : ''))
                . ([] !== $conflicts
                    ? self::conflictLinesHtml($conflicts,
                        $conflictN, true, $hidden)
                    : '')
                . '<form method="post" action="' . esc_url($post)
                . '" data-jaam-continue-submit>'
                . '<input type="hidden" name="action" value="jaam_price_rollback">'
                . $nonce('jaam_price_rollback')
                . '<input type="hidden" name="batch_id" value="'
                . esc_attr($batchId) . '">'
                . '<button type="submit" class="button button-primary jaam-touch" aria-label="'
                . esc_attr('تلاش دوباره بازگردانی دسته با کد ' . $code) . '">'
                . 'تلاش دوباره بازگردانی دسته</button></form>'
                . '<form method="post" action="' . esc_url($post)
                . '" class="jaam-abandon-form" data-jaam-confirm-submit'
                . ' data-jaam-confirm-title="کنار گذاشتن بازگردانی دسته"'
                . ' data-jaam-confirm-message="' . esc_attr(
                    'بازگردانی دسته با کد ' . $code . ' برای همیشه کنار گذاشته می‌شود و '
                    . 'قیمت فعلی ' . $fa($conflictN) . ' ردیف تعارض سر جایش می‌ماند؛ '
                    . 'بعد از این دیگر بازگردانی این دسته ممکن نیست و تصمیم با دلیلی که '
                    . 'نوشته‌اید در گزارش حسابرسی ثبت می‌شود.') . '"'
                . ' data-jaam-confirm-ok="کنار گذاشتن بازگردانی">'
                . '<input type="hidden" name="action" value="jaam_price_rollback_abandon">'
                . $nonce('jaam_price_rollback_abandon')
                . '<input type="hidden" name="batch_id" value="'
                . esc_attr($batchId) . '">'
                . '<label for="jaam-abandon-reason-' . (int) $index . '">'
                . 'دلیل نگه داشتن قیمت فعلی (برای گزارش حسابرسی)</label>'
                . '<input type="text" id="jaam-abandon-reason-' . (int) $index
                . '" class="jaam-touch jaam-abandon-reason" name="jaam_abandon_reason" required maxlength="500"'
                . ' placeholder="مثلاً قیمت تازه درست است">'
                . '<button type="submit" class="button jaam-touch" aria-label="'
                . esc_attr('کنار گذاشتن بازگردانی دسته با کد ' . $code) . '">'
                . 'کنار گذاشتن بازگردانی</button></form></article>';
        }
        return $h . '</section>';
    }

    /** Human age in Persian digits (held queue + draft). */
    private static function ageFa(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $fa = static fn (int $n): string => CoreOptions::faDigits((string) $n);
        if ($seconds < 3600) {
            return $fa(max(1, intdiv($seconds, 60))) . ' دقیقه';
        }
        if ($seconds < 86400) {
            return $fa(intdiv($seconds, 3600)) . ' ساعت';
        }
        return $fa(intdiv($seconds, 86400)) . ' روز';
    }

    /**
     * Persistent held queue (fix round 2): rows awaiting an admin
     * decision, with age + overdue state, grouped by batch with
     * the child-batch decision form. Visible to price editors;
     * deciding stays manage_options (core re-checks).
     *
     * @param array<int,array<string,mixed>> $heldRows
     */
    private static function heldQueueHtml(array $heldRows, callable $nonce, string $post, bool $canApplyHeld, ?array $heldMeta = null, bool $heldError = false): string
    {
        if ($heldError) {
            // Visible failure (r8): an unreadable queue must
            // never read as «nothing held».
            return '<section class="jaam-held-queue" aria-label="قیمت در انتظار تصمیم">'
                . '<h3>قیمت در انتظار تصمیم</h3>'
                . '<p class="jaam-hint" role="alert">فهرست ردیف‌های نگه‌داشته خوانده نشد؛ '
                . 'ممکن است ردیف‌هایی منتظر تصمیم باشند و اینجا دیده نشوند. '
                . 'قیمتی با این خطا عوض نشد؛ صفحه را تازه کنید و اگر باز هم دیده نشد با مدیر کل هماهنگ کنید.</p></section>';
        }
        if ([] === $heldRows) {
            return '';
        }
        $total = (int) ($heldMeta['total'] ?? count($heldRows));
        $h = '<section class="jaam-held-queue" aria-label="قیمت در انتظار تصمیم">'
            . '<h3>قیمت در انتظار تصمیم (' . esc_html(CoreOptions::faDigits((string) $total))
            . ' ردیف)</h3>'
            . '<p class="jaam-hint">این ردیف‌ها به‌خاطر تغییر ناهنجار اعمال نشده‌اند و '
            . 'مشتری همان قیمت قبلی را می‌بیند؛ تصمیم با مدیر کل است. '
            . 'قبول و رد هر ردیف جدا انجام می‌شود؛ برای تصمیم دسته‌ای، '
            . 'مدیر کل با دکمه بررسی زیر جدول، دسته را جدا بازبینی و اعمال می‌کند.</p>'
            . (!empty($heldMeta['truncated'])
                ? '<p class="jaam-hint" role="status">'
                    . esc_html(sprintf(
                        'فقط %s ردیف اول از %s ردیف نشان داده شده و %s ردیف دیگر در صف هست؛ '
                        . 'اول همین ردیف‌ها را تعیین تکلیف کنید تا بقیه هم دیده شوند.',
                        CoreOptions::faDigits((string) count($heldRows)),
                        CoreOptions::faDigits((string) $total),
                        CoreOptions::faDigits((string) max(0, $total - count($heldRows)))))
                    . '</p>'
                : '')
            . '<div class="jaam-price-diff-wrap"><table class="jaam-price-diff">'
            . '<caption class="screen-reader-text">ردیف‌های قیمت نگه‌داشته‌شده</caption>'
            . '<thead><tr><th scope="col">محصول</th><th scope="col">قیمت فعلی (تومان)</th>'
            . '<th scope="col">قیمت پیشنهادی (تومان)</th><th scope="col">درصد</th>'
            . '<th scope="col">دلیل نگه‌داشتن</th>'
            . '<th scope="col">سن انتظار</th><th scope="col">وضعیت مهلت</th>'
            . ($canApplyHeld ? '<th scope="col">تصمیم این ردیف</th>' : '')
            . '</tr></thead><tbody>';
        $batches = [];
        foreach ($heldRows as $row) {
            $row = (array) $row;
            $batchId = (string) ($row['batch_id'] ?? '');
            $batches[$batchId] = [
                'count' => ($batches[$batchId]['count'] ?? 0) + 1,
                'oldest' => max($batches[$batchId]['oldest'] ?? 0,
                    (int) ($row['age_seconds'] ?? 0)),
            ];
            $h .= '<tr><td data-label="محصول">' . esc_html((string) ($row['title'] ?? ''))
                . self::skuHtml($row)
                . '</td><td data-label="قیمت فعلی (تومان)">' . self::pricePairHtml(
                    $row['expected_regular'] ?? null, $row['expected_sale'] ?? null)
                . '</td><td data-label="قیمت پیشنهادی (تومان)">' . self::pricePairHtml(
                    $row['new_regular'] ?? null, $row['new_sale'] ?? null)
                . '</td><td data-label="درصد">' . self::percentPairHtml($row)
                . '</td><td data-label="دلیل نگه‌داشتن">'
                . esc_html(self::reasonsText($row))
                . '</td><td data-label="سن انتظار">'
                . esc_html(self::ageFa((int) ($row['age_seconds'] ?? 0)))
                . '</td><td data-label="وضعیت مهلت">'
                . (!empty($row['overdue']) ? 'از مهلت تصمیم گذشته است' : 'در مهلت تصمیم')
                . '</td>';
            if ($canApplyHeld) {
                // Single-row reject (fix round 3, merchant §4):
                // the admin can refuse ONE held row without
                // deciding the whole batch; the rest stay queued.
                $title = (string) ($row['title'] ?? '');
                $who = self::whoText($row);
                // Single-row approve (fix round 4): core applies
                // only this row through a single-row held child.
                // Confirm is never blind to the sale price or the
                // hold reason (fix round 5): regular + sale the
                // customer will see, and why it was held.
                $h .= '<td data-label="تصمیم این ردیف">'
                    . '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                    . ' data-jaam-confirm-title="قبول این ردیف نگه‌داشته"'
                    . ' data-jaam-confirm-message="' . esc_attr(
                        'قیمت پیشنهادی «' . $who . '» اعمال می‌شود: قیمت عادی '
                        . self::money(isset($row['new_regular'])
                            ? (int) $row['new_regular'] : null)
                        . ' تومان و ' . self::saleText($row)
                        . '. دلیل نگه‌داشتن: ' . self::reasonsText($row)
                        . '. مشتری از این پس همین قیمت را می‌بیند؛ '
                        . 'بقیه ردیف‌های صف همچنان منتظر تصمیم می‌مانند.') . '"'
                    . ' data-jaam-confirm-ok="قبول و اعمال این ردیف">'
                    . '<input type="hidden" name="action" value="jaam_price_held_approve">'
                    . $nonce('jaam_price_held_approve')
                    . '<input type="hidden" name="batch_id" value="'
                    . esc_attr((string) ($row['batch_id'] ?? '')) . '">'
                    . '<input type="hidden" name="product_id" value="'
                    . esc_attr((string) (int) ($row['id'] ?? 0)) . '">'
                    . '<button type="submit" class="button jaam-touch" aria-label="'
                    . esc_attr('قبول ردیف نگه‌داشته ' . $who) . '">قبول این ردیف</button>'
                    . '</form>'
                    . '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                    . ' data-jaam-confirm-title="رد این ردیف نگه‌داشته"'
                    . ' data-jaam-confirm-message="' . esc_attr(
                        'قیمت پیشنهادی «' . $who . '» (عادی '
                        . self::money(isset($row['new_regular'])
                            ? (int) $row['new_regular'] : null)
                        . ' تومان و ' . self::saleText($row)
                        . ') رد می‌شود و قیمت فعلی سر جایش می‌ماند؛ '
                        . 'بقیه ردیف‌های صف همچنان منتظر تصمیم می‌مانند.') . '"'
                    . ' data-jaam-confirm-ok="رد این ردیف">'
                    . '<input type="hidden" name="action" value="jaam_price_held_reject">'
                    . $nonce('jaam_price_held_reject')
                    . '<input type="hidden" name="batch_id" value="'
                    . esc_attr((string) ($row['batch_id'] ?? '')) . '">'
                    . '<input type="hidden" name="product_id" value="'
                    . esc_attr((string) (int) ($row['id'] ?? 0)) . '">'
                    . '<button type="submit" class="button jaam-touch" aria-label="'
                    . esc_attr('رد ردیف نگه‌داشته ' . $who) . '">رد این ردیف</button>'
                    . '</form></td>';
            }
            $h .= '</tr>';
        }
        $h .= '</tbody></table></div>';
        if ($canApplyHeld) {
            // Each batch button is distinct (fix round 5):
            // ordinal + row count + oldest wait, so two batches
            // never read as the same button.
            $ordinal = 0;
            foreach ($batches as $batchId => $meta) {
                if ('' === $batchId) {
                    continue;
                }
                $ordinal++;
                // Stable short code from the batch id (r6): the
                // ordinal alone renumbers after a batch settles,
                // so a verbal/ticket reference would be lost.
                $code = substr(preg_replace('/[^A-Za-z0-9]/', '', $batchId), -6);
                $label = 'بررسی دسته ' . CoreOptions::faDigits((string) $ordinal)
                    . ' (کد ' . $code . '، '
                    . CoreOptions::faDigits((string) $meta['count'])
                    . ' ردیف، قدیمی‌ترین انتظار ' . self::ageFa($meta['oldest']) . ')';
                // Latin batch code isolated (r7): bdi+dir=ltr
                // keeps commas/parens from visually swapping.
                $labelHtml = 'بررسی دسته '
                    . esc_html(CoreOptions::faDigits((string) $ordinal))
                    . ' (کد <bdi dir="ltr">' . esc_html($code) . '</bdi>، '
                    . esc_html(CoreOptions::faDigits((string) $meta['count']))
                    . ' ردیف، قدیمی‌ترین انتظار '
                    . esc_html(self::ageFa($meta['oldest'])) . ')';
                $h .= '<form method="post" action="' . esc_url($post) . '" data-jaam-confirm-submit'
                    . ' data-jaam-confirm-title="تصمیم ردیف‌های نگه‌داشته"'
                    . ' data-jaam-confirm-message="' . esc_attr(
                        'برای ' . CoreOptions::faDigits((string) $meta['count'])
                        . ' ردیف نگه‌داشته دسته با کد ' . $code
                        . '، دسته فرزند ساخته می‌شود تا جداگانه بررسی و اعمال شوند.') . '"'
                    . ' data-jaam-confirm-ok="ساخت دسته فرزند">'
                    . '<input type="hidden" name="action" value="jaam_price_held_child">'
                    . $nonce('jaam_price_held_child')
                    . '<input type="hidden" name="batch_id" value="' . esc_attr($batchId) . '">'
                    . '<button type="submit" class="button jaam-touch" aria-label="'
                    . esc_attr($label . ' — بررسی و تصمیم ردیف‌های نگه‌داشته') . '">'
                    . $labelHtml . '</button></form>';
            }
        } else {
            $h .= '<p class="jaam-hint">تصمیم این ردیف‌ها با مدیر کل است.</p>';
        }
        return $h . '</section>';
    }

    /**
     * Persian percent (r6): «٫» decimal, no trailing «٫۰»
     * (۲۰٪ not ۲۰٫۰٪), U+2212 minus, non-finite is «—».
     */
    public static function faPercent(?float $v): string
    {
        if (null === $v || !is_finite($v)) {
            return '—';
        }
        $text = number_format($v, 1, '.', '');
        if (str_ends_with($text, '.0')) {
            $text = substr($text, 0, -2);
        }
        if ('-0' === $text) {
            $text = '0';
        }
        return CoreOptions::faDigits(str_replace(
            ['.', '-'], ['٫', '−'], $text)) . '٪';
    }

    /**
     * Plain-Persian apply-wait warning (fix round 5): estimated
     * wait from the row count + the safe bound, derived from
     * the core constants when present so text == mechanism.
     */
    public static function applyWaitText(int $rows): string
    {
        if ($rows <= 0) {
            return 'در این پیش‌نمایش ردیفی برای اعمال نیست.';
        }
        $fa = static fn (int $n): string => CoreOptions::faDigits((string) $n);
        $core = 'JaamStoreCore\\Pricing\\BulkPriceEditor';
        $chunk = null;
        $cap = null;
        if (class_exists($core)) {
            foreach (['APPLY_CHUNK_ROWS', 'APPLY_SLICE_ROWS', 'CHUNK_ROWS'] as $name) {
                if (defined($core . '::' . $name)) {
                    $chunk = (int) constant($core . '::' . $name);
                    break;
                }
            }
            foreach (['MAX_SAFE_APPLY_ROWS', 'SAFE_APPLY_ROWS', 'APPLY_SAFE_CAP'] as $name) {
                if (defined($core . '::' . $name)) {
                    $cap = (int) constant($core . '::' . $name);
                    break;
                }
            }
        }
        // Estimate from core's measured per-chunk seconds when
        // present (25 rows ≈ 10s), else the GW1 per-row rate.
        $perRow = null !== $chunk && $chunk > 0
            && class_exists($core)
            && defined($core . '::APPLY_CHUNK_EST_SECONDS')
            ? (float) constant($core . '::APPLY_CHUNK_EST_SECONDS') / $chunk
            : self::APPLY_SECONDS_PER_ROW;
        $seconds = max(1, (int) ceil($rows * $perRow));
        $wait = $seconds < 90
            ? 'حدود ' . $fa($seconds) . ' ثانیه'
            : 'حدود ' . $fa((int) ceil($seconds / 60)) . ' دقیقه';
        $bound = null !== $chunk && $chunk > 0
            ? 'قیمت‌ها در دسته‌های ' . $fa($chunk)
                . ' ردیفی اعمال می‌شوند تا صفحه گیر نکند.'
            : (null !== $cap && $cap > 0
                ? 'هر بار حداکثر ' . $fa($cap)
                    . ' ردیف اعمال می‌شود؛ بقیه را در دسته بعدی اعمال کنید.'
                : 'برای اینکه صفحه گیر نکند، هر بار حداکثر '
                    . $fa(self::APPLY_SAFE_ROWS_ADVICE)
                    . ' ردیف اعمال کنید و بقیه را در دسته بعدی بزنید.');
        return 'اعمال ' . $fa($rows) . ' ردیف ' . $wait
            . ' طول می‌کشد؛ تا پایان، این پنجره را نبندید و دکمه اعمال را دوباره نزنید. '
            . $bound;
    }

    /** @param array<string,mixed> $row title + SKU identity */
    private static function whoText(array $row): string
    {
        $title = (string) ($row['title'] ?? '');
        $sku = trim((string) ($row['sku'] ?? ''));
        return '' !== $sku ? $title . ' (SKU: ' . $sku . ')'
            : $title . ' (شناسه محصول '
                . CoreOptions::faDigits((string) (int) ($row['id'] ?? 0)) . ')';
    }

    /** @param array<string,mixed> $row */
    private static function skuHtml(array $row): string
    {
        $sku = trim((string) ($row['sku'] ?? ''));
        return '' === $sku ? ''
            : ' <span class="jaam-hint" dir="ltr">SKU: ' . esc_html($sku) . '</span>';
    }

    /** Regular + sale pair cell; sale absence stated, not blank. */
    private static function pricePairHtml($regular, $sale): string
    {
        return 'عادی: ' . esc_html(self::money(
                null === $regular ? null : (int) $regular))
            . '<br>فروش ویژه: ' . esc_html(null === $sale
                ? 'ندارد' : self::money((int) $sale));
    }

    /** @param array<string,mixed> $row both percents, fa decimal */
    private static function percentPairHtml(array $row): string
    {
        return 'عادی: ' . esc_html(self::faPercent(
                isset($row['percent_regular']) ? (float) $row['percent_regular'] : null))
            . '<br>فروش ویژه: ' . esc_html(self::faPercent(
                isset($row['percent_sale']) ? (float) $row['percent_sale'] : null));
    }

    /**
     * Sale-price sentence for confirms: what the customer will
     * see, including «عوض نمی‌شود» / removal / brand-new sale.
     *
     * @param array<string,mixed> $row
     */
    private static function saleText(array $row): string
    {
        $old = isset($row['expected_sale']) ? (int) $row['expected_sale'] : null;
        $new = isset($row['new_sale']) ? (int) $row['new_sale'] : null;
        if (null === $old && null === $new) {
            return 'قیمت فروش ویژه ندارد و عوض نمی‌شود';
        }
        if (null !== $old && null === $new) {
            return 'قیمت فروش ویژه حذف می‌شود (بود ' . self::money($old) . ' تومان)';
        }
        if (null === $old) {
            return 'قیمت فروش ویژه تازه ' . self::money($new) . ' تومان می‌شود';
        }
        if ($old === $new) {
            return 'قیمت فروش ویژه عوض نمی‌شود (' . self::money($new) . ' تومان)';
        }
        return 'قیمت فروش ویژه از ' . self::money($old) . ' به '
            . self::money($new) . ' تومان می‌رسد ('
            . self::faPercent(isset($row['percent_sale'])
                ? (float) $row['percent_sale'] : null) . ')';
    }

    /**
     * Hold reasons in plain Persian; raw codes never reach the
     * merchant, the deep-discount reason names the sale price.
     *
     * @param array<string,mixed> $row
     */
    private static function reasonsText(array $row): string
    {
        $map = [
            'new_sale_deep_discount' => 'تخفیف قیمت فروش ویژه خیلی عمیق است',
            'change_over_20_percent' => 'تغییر قیمت بیش از ۲۰ درصد است',
            'cumulative_drop_over_20_percent' => 'افت قیمت در یک ماه گذشته بیش از ۲۰ درصد است',
            'zero_or_negative' => 'قیمت تازه صفر یا منفی است',
            'sale_not_below_regular' => 'قیمت فروش ویژه از قیمت عادی کمتر نیست',
            'invalid_stock_status' => 'وضعیت موجودی معتبر نیست',
            'row_not_found' => 'محصول پیدا نشد',
            'held_row_invalid' => 'ردیف نگه‌داشته دیگر معتبر نیست',
        ];
        $out = [];
        foreach ((array) ($row['reasons'] ?? []) as $code) {
            $text = $map[(string) $code] ?? 'تغییر ناهنجار است';
            if (!in_array($text, $out, true)) {
                $out[] = $text;
            }
        }
        if (!empty($row['sale_removed'])) {
            $out[] = 'تخفیف فروش ویژه حذف می‌شود';
        }
        return [] === $out ? '—' : implode('؛ ', $out);
    }

    /** @param array<string,mixed> $row */
    private static function reasonsHtml(array $row): string
    {
        $text = self::reasonsText($row);
        return '—' === $text ? '' : ' — ' . esc_html($text);
    }

    /** Money with Persian thousands separator «٬» (r6). */
    private static function money(?int $v): string
    {
        return null === $v ? '—' : CoreOptions::faDigits(str_replace(
            [',', '-'], ['٬', '−'], number_format($v)));
    }

    private static function statusFa(string $status): string
    {
        return [
            'changed' => 'اعمال می‌شود',
            'held' => 'ناهنجار — نگه داشته می‌شود',
            'unchanged' => 'بدون تغییر',
            'invalid' => 'نامعتبر',
        ][$status] ?? $status;
    }
}
