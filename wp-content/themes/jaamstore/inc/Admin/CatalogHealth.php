<?php
declare(strict_types=1);

namespace JaamStore\Admin;

/**
 * Catalog health for the tools tab (JS-P3-T16 display side;
 * phase 3 step 1 §3.4/§3.7/§3.9). Presentation only, Persian and
 * plain for a non-technical seller: backfill progress that stays
 * on screen (done/total, Persian digits, live-polled while
 * running), the last drift-reconcile report, products whose brand
 * is unknown/ambiguous or whose manual brand is invalid/conflicting
 * with an edit link each, and alias slug collisions.
 *
 * Data contracts read here (writers are core builders):
 * - option jaam_catalog_backfill_state {done,total,finished,
 *   started_at,index_version,cursor_id,lock_token,lock_expires,
 *   schedule_error,schedule_failed_at,last_chunk_errors}
 *   (builder A BackfillRunner state shape);
 * - option jaam_catalog_reconcile_report {missing,orphan,stale,
 *   checked,started_at,duration} (builder A SelfHealReconciler);
 * - option jaam_catalog_brand_warnings: list of
 *   {product_id, code, message?, updated_at?} with code in
 *   manual_brand_invalid|manual_brand_conflict|ambiguous|unknown
 *   (builder A warning sink; a product_id => codes map is also
 *   accepted so the display never depends on one exact shape);
 * - option jaam_catalog_brand_warnings_overflow {count,last_at}
 *   (BrandWarningStore: warnings past the list cap);
 * - option jaam_catalog_pending_single {entries,overflow,dead}
 *   (IndexPendingQueue: waiting singles + dead letters);
 * - option jaam_catalog_missing_index {rows:[{product_id,title,
 *   brand_key,seen_at}],total,updated_at} (MissingRowSelfHeal:
 *   published products seen in search/archive without a row);
 * - option jaam_catalog_cache_cleanup_report {ledger_expired,
 *   transient_rows,lock_rows,degrade_rate_rows,
 *   rate_limits_expired,ledger_entries,ledger_bytes,
 *   generation_scopes,ran_at} (CacheCleanup::run() return +
 *   ran_at, stored by the integrator after each daily run);
 * - option jaam_alias_collisions: list of {key,label,alias,
 *   canonical,reason} (AliasRedirects);
 * - unknown-brand rows are also read live from the index table
 *   (brand_key IS NULL) so the list is correct even before the
 *   warning sink writes anything.
 *
 * Fix round 2 (merchant r2 ن۱ / UX r2 #4): scheduling failure,
 * dead letters, queue/brand-warning overflow and a stalled
 * backfill (expired lock or recorded schedule error) are shown
 * in plain Persian — the panel never claims «در پس‌زمینه ادامه
 * دارد» for a dead backfill, and polling stops in that state.
 */
final class CatalogHealth
{
    public const BACKFILL_OPTION = 'jaam_catalog_backfill_state';
    public const REPORT_OPTION = 'jaam_catalog_reconcile_report';
    public const WARNINGS_OPTION = 'jaam_catalog_brand_warnings';
    public const WARNINGS_OVERFLOW_OPTION = 'jaam_catalog_brand_warnings_overflow';
    public const PENDING_OPTION = 'jaam_catalog_pending_single';
    public const MISSING_OPTION = 'jaam_catalog_missing_index';
    public const CLEANUP_OPTION = 'jaam_catalog_cache_cleanup_report';
    public const COLLISION_OPTION = 'jaam_alias_collisions';
    public const MAX_LISTED = 50;

    private const CODE_LABELS = [
        'manual_brand_invalid' => 'برند دستی نامعتبر است و نادیده گرفته شد',
        'manual_brand_conflict' => 'برند دستی با برند ثبت‌شده محصول تعارض دارد',
        'ambiguous' => 'از عنوان محصول دو برند فهمیده می‌شود؛ برند نامشخص ماند',
        'unknown' => 'برند محصول مشخص نیست',
    ];

    /**
     * Gathered health snapshot (also the polling AJAX payload).
     *
     * @param array<string,mixed>|null $backfill injected state (tests)
     * @param array<string,mixed>|null $report injected report (tests)
     * @param mixed $warnings injected warnings option (tests)
     * @param list<array{product_id:int,title:string}>|null $unknownRows
     * @return array<string,mixed>
     */
    public static function snapshot(
        ?array $backfill = null,
        ?array $report = null,
        mixed $warnings = null,
        ?array $unknownRows = null,
        ?int $unknownTotal = null,
        mixed $collisions = null,
        ?array $queue = null,
        mixed $brandOverflow = null,
        ?array $cleanup = null,
        ?array $missing = null,
        ?int $now = null,
    ): array {
        $now ??= time();
        $backfill ??= self::optionArray(self::BACKFILL_OPTION);
        $report ??= self::optionArray(self::REPORT_OPTION);
        $warnings ??= self::option(self::WARNINGS_OPTION, []);
        $collisions ??= self::option(self::COLLISION_OPTION, []);
        $queue ??= self::optionArray(self::PENDING_OPTION);
        $brandOverflow ??= self::option(self::WARNINGS_OVERFLOW_OPTION, []);
        $cleanup ??= self::optionArray(self::CLEANUP_OPTION);
        $missing ??= self::optionArray(self::MISSING_OPTION);
        if (null === $unknownRows) {
            [$unknownRows, $unknownTotal] = self::unknownBrandRows();
        }
        $done = max(0, (int) ($backfill['done'] ?? 0));
        $total = max(0, (int) ($backfill['total'] ?? 0));
        $finished = !empty($backfill['finished']);
        $scheduleError = trim((string) ($backfill['schedule_error'] ?? ''));
        $lockExpires = (int) ($backfill['lock_expires'] ?? 0);
        $lockLive = '' !== (string) ($backfill['lock_token'] ?? '')
            && $lockExpires > $now;
        // Stalled is only claimed on proof (UX r2 #4): a recorded
        // scheduling failure, or a chunk lock that expired with
        // the backfill unfinished (worker died mid-chunk). The
        // brief no-lock gap between scheduled chunks is running.
        $stalled = !$finished && $total > 0 && $done < $total
            && ('' !== $scheduleError
                || ('' !== (string) ($backfill['lock_token'] ?? '')
                    && $lockExpires > 0 && $lockExpires <= $now));
        $running = !$finished && !$stalled && $total > 0
            && ($lockLive || $done < $total);
        $started = (int) ($backfill['started_at'] ?? 0) > 0 || $total > 0;
        $brandAll = self::brandIssuesAll($warnings, $unknownRows);
        $overflowCount = is_array($brandOverflow)
            ? max(0, (int) ($brandOverflow['count'] ?? 0)) : 0;
        // Total brand problems: merged list + unknown rows past
        // the fetched page + warnings past the store cap. The
        // «و N محصول دیگر» remainder comes from THIS total, not
        // from unknown_total alone (merchant r2 ن۱).
        $brandTotal = count($brandAll)
            + max(0, ($unknownTotal ?? count($unknownRows))
                - count($unknownRows))
            + $overflowCount;
        return [
            'backfill' => [
                'done' => $done, 'total' => $total,
                'finished' => $finished, 'running' => $running,
                'stalled' => $stalled,
                'schedule_error' => $scheduleError,
                'schedule_failed_at' => (int) ($backfill['schedule_failed_at'] ?? 0),
                'last_chunk_errors' => max(0, (int) ($backfill['last_chunk_errors'] ?? 0)),
                'started' => $started,
                'percent' => $total > 0
                    ? (int) floor(100 * min($done, $total) / $total) : 0,
                'started_at' => (int) ($backfill['started_at'] ?? 0),
            ],
            'report' => [] === $report ? null : [
                'missing' => max(0, (int) ($report['missing'] ?? 0)),
                'orphan' => max(0, (int) ($report['orphan'] ?? 0)),
                'stale' => max(0, (int) ($report['stale'] ?? 0)),
                'checked' => max(0, (int) ($report['checked'] ?? 0)),
                'started_at' => (int) ($report['started_at'] ?? 0),
                'duration' => max(0, (int) ($report['duration'] ?? 0)),
            ],
            'brand_issues' => array_slice($brandAll, 0, self::MAX_LISTED),
            'brand_total' => $brandTotal,
            'brand_overflow' => $overflowCount,
            'unknown_total' => $unknownTotal ?? count($unknownRows),
            'queue' => self::queueSummary($queue),
            'missing_index' => self::missingSummary($missing),
            'cleanup' => [] === $cleanup ? null : self::cleanupSummary($cleanup),
            'collisions' => self::collisionRows($collisions),
        ];
    }

    /**
     * Pending-single queue summary: waiting count, dead letters
     * with edit links, overflow count (IndexPendingQueue shape;
     * the legacy list<int> shape counts as waiting).
     *
     * @param array<string,mixed> $queue
     * @return array{pending:int,dead:list<array{product_id:int,title:string,attempts:int,failed_at:int,edit_url:string}>,dead_total:int,overflow:int}
     */
    public static function queueSummary(array $queue): array
    {
        if ([] !== $queue && !isset($queue['entries'])
            && !isset($queue['dead']) && !isset($queue['overflow'])) {
            $pending = count(array_filter($queue,
                static fn ($id): bool => is_numeric($id) && (int) $id > 0));
            return ['pending' => $pending, 'dead' => [],
                'dead_total' => 0, 'overflow' => 0];
        }
        $dead = [];
        foreach ((array) ($queue['dead'] ?? []) as $id => $row) {
            if ((int) $id <= 0 || !is_array($row)) {
                continue;
            }
            $dead[] = [
                'product_id' => (int) $id,
                'title' => self::titleOf((int) $id, ''),
                'attempts' => max(0, (int) ($row['attempts'] ?? 0)),
                'failed_at' => (int) ($row['failed_at'] ?? 0),
                'edit_url' => self::editUrl((int) $id),
            ];
        }
        usort($dead, static fn (array $a, array $b): int =>
            $a['product_id'] <=> $b['product_id']);
        $overflow = is_array($queue['overflow'] ?? null)
            ? max(0, (int) ($queue['overflow']['count'] ?? 0)) : 0;
        return [
            'pending' => count((array) ($queue['entries'] ?? [])),
            'dead' => array_slice($dead, 0, self::MAX_LISTED),
            'dead_total' => count($dead),
            'overflow' => $overflow,
        ];
    }

    /**
     * Missing-row products recorded by MissingRowSelfHeal.
     *
     * @param array<string,mixed> $missing
     * @return array{rows:list<array{product_id:int,title:string,edit_url:string}>,total:int}
     */
    public static function missingSummary(array $missing): array
    {
        $rows = [];
        foreach ((array) ($missing['rows'] ?? []) as $row) {
            if (!is_array($row) || (int) ($row['product_id'] ?? 0) <= 0) {
                continue;
            }
            $id = (int) $row['product_id'];
            $rows[] = [
                'product_id' => $id,
                'title' => self::titleOf($id, (string) ($row['title'] ?? '')),
                'edit_url' => self::editUrl($id),
            ];
        }
        usort($rows, static fn (array $a, array $b): int =>
            $a['product_id'] <=> $b['product_id']);
        return [
            'rows' => array_slice($rows, 0, self::MAX_LISTED),
            'total' => max(count($rows),
                (int) ($missing['total'] ?? 0)),
        ];
    }

    /**
     * Daily cache-cleanup report (CacheCleanup::run shape).
     *
     * @param array<string,mixed> $cleanup
     * @return array<string,int>
     */
    public static function cleanupSummary(array $cleanup): array
    {
        $out = [];
        foreach (['ledger_expired', 'transient_rows', 'lock_rows',
                  'degrade_rate_rows', 'rate_limits_expired',
                  'ledger_entries', 'ledger_bytes',
                  'generation_scopes', 'ran_at'] as $key) {
            $out[$key] = max(0, (int) ($cleanup[$key] ?? 0));
        }
        return $out;
    }

    private static function titleOf(int $productId, string $title): string
    {
        if ('' === $title && function_exists('get_the_title')) {
            $title = (string) get_the_title($productId);
        }
        return '' !== $title ? $title
            : 'محصول شماره ' . self::fa($productId);
    }

    /**
     * Merge warning-sink rows with live unknown-brand rows.
     *
     * @param list<array{product_id:int,title:string}> $unknownRows
     * @return list<array{product_id:int,title:string,labels:list<string>,edit_url:string}>
     */
    public static function brandIssues(mixed $warnings, array $unknownRows): array
    {
        return array_slice(
            self::brandIssuesAll($warnings, $unknownRows),
            0, self::MAX_LISTED);
    }

    /**
     * All merged brand issues, uncut (snapshot counts from this).
     *
     * @param list<array{product_id:int,title:string}> $unknownRows
     * @return list<array{product_id:int,title:string,labels:list<string>,edit_url:string}>
     */
    public static function brandIssuesAll(mixed $warnings, array $unknownRows): array
    {
        $byId = [];
        $add = static function (int $id, string $code, string $title = '') use (&$byId): void {
            if ($id <= 0) {
                return;
            }
            $byId[$id] ??= ['product_id' => $id, 'title' => $title, 'labels' => []];
            if ('' === $byId[$id]['title'] && '' !== $title) {
                $byId[$id]['title'] = $title;
            }
            $label = self::CODE_LABELS[$code] ?? $code;
            if (!in_array($label, $byId[$id]['labels'], true)) {
                $byId[$id]['labels'][] = $label;
            }
        };
        if (is_array($warnings)) {
            foreach ($warnings as $key => $row) {
                if (is_array($row) && isset($row['product_id'])) {
                    $codes = $row['codes'] ?? [$row['code'] ?? 'unknown'];
                    foreach ((array) $codes as $code) {
                        $add((int) $row['product_id'], (string) $code,
                            (string) ($row['title'] ?? ''));
                    }
                } elseif (is_array($row)) {
                    // product_id => [codes] map shape.
                    foreach ($row as $code) {
                        $add((int) $key, (string) $code);
                    }
                } elseif (is_string($row)) {
                    $add((int) $key, $row);
                }
            }
        }
        foreach ($unknownRows as $row) {
            $add((int) $row['product_id'], 'unknown', (string) $row['title']);
        }
        $issues = array_values($byId);
        usort($issues, static fn (array $a, array $b): int =>
            $a['product_id'] <=> $b['product_id']);
        foreach ($issues as &$issue) {
            if ('' === $issue['title'] && function_exists('get_the_title')) {
                $issue['title'] = (string) get_the_title($issue['product_id']);
            }
            if ('' === $issue['title']) {
                $issue['title'] = 'محصول شماره ' . self::fa($issue['product_id']);
            }
            $issue['edit_url'] = self::editUrl($issue['product_id']);
        }
        unset($issue);
        return $issues;
    }

    /** @return list<array{label:string,alias:string,reason:string}> */
    public static function collisionRows(mixed $collisions): array
    {
        $out = [];
        foreach ((array) $collisions as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'label' => (string) ($row['label'] ?? $row['key'] ?? ''),
                'alias' => (string) ($row['alias'] ?? ''),
                'reason' => (string) ($row['reason'] ?? ''),
            ];
        }
        return $out;
    }

    /** Tools-tab section HTML (admin-only caller gates access). */
    public static function html(?array $snapshot = null): string
    {
        $snapshot ??= self::snapshot();
        $backfill = $snapshot['backfill'];
        $html = '<section class="jaam-tools jaam-catalog-health"'
            . ' aria-label="سلامت کاتالوگ" data-jaam-catalog-health'
            . ' data-jaam-health-running="' . ($backfill['running'] ? '1' : '0') . '">'
            . '<h3>سلامت کاتالوگ و ایندکس جستجو</h3>';

        // Backfill progress — persistent, not a one-off click
        // toast. No aria-live here: polling must not announce
        // every 5 seconds to a screen reader (UX r2 #4); the JS
        // announces only the final state once.
        $html .= '<p data-jaam-health-progress>'
            . esc_html(self::progressText($backfill)) . '</p>';
        if ($backfill['total'] > 0) {
            $html .= '<progress max="100" value="' . (int) $backfill['percent'] . '"'
                . ' data-jaam-health-bar aria-label="پیشرفت بازسازی ایندکس">'
                . esc_html(self::fa($backfill['percent']) . '٪') . '</progress>';
        }
        $html .= self::alertsHtml($snapshot);

        // Drift report.
        $report = $snapshot['report'];
        if (null === $report) {
            $html .= '<p class="jaam-hint">گزارش بررسی روزانه ایندکس هنوز ثبت نشده است؛'
                . ' پس از نخستین بررسی خودکار، نتیجه‌اش همین‌جا دیده می‌شود.</p>';
        } else {
            $drift = $report['missing'] + $report['orphan'] + $report['stale'];
            $html .= '<p data-jaam-health-report>'
                . esc_html(0 === $drift
                    ? 'آخرین بررسی ایندکس: همه‌چیز سالم بود؛ محصول گمشده یا اضافه‌ای پیدا نشد.'
                    : 'آخرین بررسی ایندکس: ' . self::fa($report['missing'])
                        . ' محصول در ایندکس نبود، ' . self::fa($report['orphan'])
                        . ' ردیف اضافه و ' . self::fa($report['stale'])
                        . ' ردیف کهنه پیدا و اصلاح شد.')
                . ' (' . esc_html(self::fa($report['checked'])) . ' محصول بررسی شد'
                . ($report['started_at'] > 0
                    ? '، در ' . esc_html(self::dateFa($report['started_at'])) : '')
                . ')</p>';
        }

        // Brand issues with edit links.
        $issues = $snapshot['brand_issues'];
        if ([] === $issues) {
            $html .= '<p>برند همه محصولات مشخص است؛ محصولی برای تعیین برند دستی نیست.</p>';
        } else {
            $html .= '<p>برند این محصولات نیاز به تعیین دارد؛ روی نام هر محصول بزنید'
                . ' و در بخش «برند محصول» برند درست را انتخاب کنید:</p><ul>';
            foreach ($issues as $issue) {
                $html .= '<li><a href="' . esc_url($issue['edit_url']) . '">'
                    . esc_html($issue['title']) . '</a> — '
                    . esc_html(implode('؛ ', $issue['labels'])) . '</li>';
            }
            $html .= '</ul>';
            // Remainder from the TOTAL of all brand problems
            // (warnings + unknown + overflow), never silently
            // cut at the list cap (merchant r2 ن۱).
            $brandTotal = (int) ($snapshot['brand_total']
                ?? $snapshot['unknown_total'] ?? count($issues));
            if ($brandTotal > count($issues)) {
                $html .= '<p class="jaam-hint">و '
                    . esc_html(self::fa($brandTotal - count($issues)))
                    . ' محصول دیگر هم مشکل برند دارد؛ پس از تعیین برند این‌ها،'
                    . ' بقیه در همین فهرست دیده می‌شوند.</p>';
            }
        }

        // Daily cache-cleanup report (§3.4 tools-tab display).
        $cleanup = $snapshot['cleanup'] ?? null;
        if (null === $cleanup) {
            $html .= '<p class="jaam-hint">گزارش پاک‌سازی روزانه کش هنوز ثبت نشده است؛'
                . ' پس از نخستین پاک‌سازی خودکار، نتیجه‌اش همین‌جا دیده می‌شود.</p>';
        } else {
            $removed = $cleanup['ledger_expired'] + $cleanup['transient_rows']
                + $cleanup['lock_rows'] + $cleanup['degrade_rate_rows']
                + $cleanup['rate_limits_expired'];
            $html .= '<p data-jaam-health-cleanup>'
                . esc_html('آخرین پاک‌سازی روزانه کش: '
                    . self::fa($removed) . ' ردیف کهنه پاک شد؛ دفتر کش '
                    . self::fa($cleanup['ledger_entries']) . ' ردیف و '
                    . self::fa($cleanup['ledger_bytes']) . ' بایت است.')
                . ($cleanup['ran_at'] > 0
                    ? ' (' . esc_html(self::dateFa($cleanup['ran_at'])) . ')' : '')
                . '</p>';
        }

        // Alias collisions.
        foreach ($snapshot['collisions'] as $collision) {
            $html .= '<p class="jaam-hint">نشانی مستعار «'
                . esc_html($collision['alias']) . '» (' . esc_html($collision['label'])
                . ') فعال نیست: ' . esc_html($collision['reason']) . '</p>';
        }
        return $html . '</section>';
    }

    /**
     * Plain-Persian alerts (merchant r2 ن۱): scheduling failure,
     * stalled backfill, chunk errors, waiting/dead-letter queue,
     * overflows and missing-row products. Nothing here is silent:
     * every recorded failure state gets a visible line, with edit
     * links where a product needs the seller.
     *
     * @param array<string,mixed> $snapshot
     */
    public static function alertsHtml(array $snapshot): string
    {
        $backfill = $snapshot['backfill'];
        $queue = $snapshot['queue']
            ?? ['pending' => 0, 'dead' => [], 'dead_total' => 0, 'overflow' => 0];
        $missing = $snapshot['missing_index']
            ?? ['rows' => [], 'total' => 0];
        $html = '';
        $alert = static function (string $text) use (&$html): void {
            $html .= '<p class="jaam-hint" data-jaam-health-alert role="alert">'
                . esc_html($text) . '</p>';
        };
        if ('' !== (string) ($backfill['schedule_error'] ?? '')) {
            $alert('هشدار: زمان‌بندی بازسازی ایندکس انجام نشد'
                . ((int) ($backfill['schedule_failed_at'] ?? 0) > 0
                    ? ' (در ' . self::dateFa((int) $backfill['schedule_failed_at']) . ')'
                    : '')
                . ' و بازسازی متوقف شده است؛ دکمه «بازسازی ایندکس جستجو» را بزنید.'
                . ' اگر دوباره همین هشدار آمد، به پشتیبانی فنی خبر بدهید.');
        } elseif (!empty($backfill['stalled'])) {
            $alert('هشدار: بازسازی ایندکس متوقف شده است و در پس‌زمینه ادامه ندارد؛'
                . ' دکمه «بازسازی ایندکس جستجو» را بزنید تا از همان‌جا ادامه پیدا کند.');
        }
        if ((int) ($backfill['last_chunk_errors'] ?? 0) > 0) {
            $alert('در بخش آخر بازسازی، ایندکس '
                . self::fa((int) $backfill['last_chunk_errors'])
                . ' محصول با خطا روبه‌رو شد؛ این محصولات در صف تلاش دوباره هستند'
                . ' و اگر باز هم نشد، نامشان پایین همین بخش می‌آید.');
        }
        if ((int) $queue['pending'] > 0) {
            $html .= '<p data-jaam-health-pending>'
                . esc_html(self::fa((int) $queue['pending'])
                    . ' محصول در صف ایندکس منتظر است و خودکار ایندکس می‌شود.')
                . '</p>';
        }
        if ((int) $queue['overflow'] > 0) {
            $alert('صف ایندکس پر شده بود و '
                . self::fa((int) $queue['overflow'])
                . ' محصول در صف جا نشد؛ برای جبران، بازسازی کامل ایندکس شروع شده است.');
        }
        if ([] !== $queue['dead']) {
            $html .= '<p>ایندکس این محصولات پس از چند تلاش انجام نشد؛'
                . ' روی نام هر محصول بزنید، آن را بررسی و دوباره ذخیره کنید:</p><ul>';
            foreach ($queue['dead'] as $row) {
                $html .= '<li><a href="' . esc_url($row['edit_url']) . '">'
                    . esc_html($row['title']) . '</a> — '
                    . esc_html(self::fa($row['attempts']) . ' تلاش ناموفق')
                    . ($row['failed_at'] > 0
                        ? esc_html('، آخرین تلاش در '
                            . self::dateFa($row['failed_at'])) : '')
                    . '</li>';
            }
            $html .= '</ul>';
            if ((int) $queue['dead_total'] > count($queue['dead'])) {
                $html .= '<p class="jaam-hint">و '
                    . esc_html(self::fa(
                        (int) $queue['dead_total'] - count($queue['dead'])))
                    . ' محصول دیگر هم همین وضعیت را دارد.</p>';
            }
        }
        if ([] !== $missing['rows']) {
            $html .= '<p>این محصولات منتشر شده‌اند ولی هنوز ردیف ایندکس ندارند؛'
                . ' در جستجو و فروشگاه با اطلاعات زنده دیده می‌شوند و ایندکس'
                . ' تکی‌شان زمان‌بندی شده است. اگر در این فهرست ماندند،'
                . ' دکمه «بازسازی ایندکس جستجو» را بزنید:</p><ul>';
            foreach ($missing['rows'] as $row) {
                $html .= '<li><a href="' . esc_url($row['edit_url']) . '">'
                    . esc_html($row['title']) . '</a></li>';
            }
            $html .= '</ul>';
            if ((int) $missing['total'] > count($missing['rows'])) {
                $html .= '<p class="jaam-hint">و '
                    . esc_html(self::fa(
                        (int) $missing['total'] - count($missing['rows'])))
                    . ' محصول دیگر هم هنوز ردیف ایندکس ندارد.</p>';
            }
        }
        if ((int) ($snapshot['brand_overflow'] ?? 0) > 0) {
            $alert('هشدار برند '
                . self::fa((int) $snapshot['brand_overflow'])
                . ' محصول در فهرست جا نشد؛ پس از تعیین برند محصولات بالا،'
                . ' بقیه هم در همین فهرست دیده می‌شوند.');
        }
        return '' === $html ? ''
            : '<div data-jaam-health-alerts>' . $html . '</div>';
    }

    /** @param array<string,mixed> $backfill */
    public static function progressText(array $backfill): string
    {
        if (empty($backfill['started'])) {
            return 'ایندکس کاتالوگ هنوز بازسازی نشده است؛ با دکمه «بازسازی ایندکس جستجو» شروع می‌شود.';
        }
        $counts = 'ایندکس کاتالوگ: ' . self::fa((int) $backfill['done'])
            . ' از ' . self::fa((int) $backfill['total']) . ' محصول';
        if (!empty($backfill['finished'])) {
            return $counts . ' — بازسازی تمام شده است.';
        }
        if (!empty($backfill['stalled'])
            || '' !== (string) ($backfill['schedule_error'] ?? '')) {
            // Never claim a dead backfill is still running.
            return $counts . ' (' . self::fa((int) $backfill['percent'])
                . '٪) — بازسازی متوقف شده است؛ هشدار پایین را ببینید.';
        }
        return $counts . ' (' . self::fa((int) $backfill['percent'])
            . '٪) — بازسازی در پس‌زمینه ادامه دارد؛ این بخش خودکار تازه می‌شود.';
    }

    public static function fa(int|string $value): string
    {
        // Persian digits with thousand separator («۱٬۲۴۰», §3.7).
        $digits = is_int($value) && $value >= 1000
            ? number_format($value, 0, '.', '٬') : (string) $value;
        return CoreOptions::faDigits($digits);
    }

    private static function dateFa(int $timestamp): string
    {
        $date = function_exists('date_i18n')
            ? (string) date_i18n('Y/m/d H:i', $timestamp)
            : gmdate('Y/m/d H:i', $timestamp);
        return self::fa($date);
    }

    private static function editUrl(int $productId): string
    {
        if (function_exists('get_edit_post_link')) {
            $url = get_edit_post_link($productId, 'raw');
            if (is_string($url) && '' !== $url) {
                return $url;
            }
        }
        $base = function_exists('admin_url') ? admin_url('post.php') : 'post.php';
        return $base . '?post=' . $productId . '&action=edit';
    }

    /**
     * Live unknown-brand rows via the core filter contract
     * jaam_catalog_unknown_brand(limit): {rows:[{product_id,title}],
     * total:int} — the theme never touches the database itself
     * (presentation only, T09 lint).
     *
     * @return array{0:list<array{product_id:int,title:string}>,1:int}
     */
    private static function unknownBrandRows(): array
    {
        if (!function_exists('apply_filters')) {
            return [[], 0];
        }
        $result = apply_filters('jaam_catalog_unknown_brand', null, self::MAX_LISTED);
        if (!is_array($result)) {
            return [[], 0];
        }
        $rows = [];
        foreach ((array) ($result['rows'] ?? []) as $row) {
            if (is_array($row) && (int) ($row['product_id'] ?? 0) > 0) {
                $rows[] = ['product_id' => (int) $row['product_id'],
                    'title' => (string) ($row['title'] ?? '')];
            }
        }
        return [$rows, max(0, (int) ($result['total'] ?? count($rows)))];
    }

    private static function option(string $name, mixed $default): mixed
    {
        return function_exists('get_option') ? get_option($name, $default) : $default;
    }

    /** @return array<string,mixed> */
    private static function optionArray(string $name): array
    {
        $value = self::option($name, []);
        return is_array($value) ? $value : [];
    }
}
