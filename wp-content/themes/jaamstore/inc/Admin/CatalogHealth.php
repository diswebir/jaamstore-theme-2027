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
 *   started_at,index_version,cursor_id,lock_token,lock_expires}
 *   (builder A BackfillRunner::status shape);
 * - option jaam_catalog_reconcile_report {missing,orphan,stale,
 *   checked,started_at,duration} (builder A SelfHealReconciler);
 * - option jaam_catalog_brand_warnings: list of
 *   {product_id, code, message?, updated_at?} with code in
 *   manual_brand_invalid|manual_brand_conflict|ambiguous|unknown
 *   (builder A warning sink; a product_id => codes map is also
 *   accepted so the display never depends on one exact shape);
 * - option jaam_alias_collisions: list of {key,label,alias,
 *   canonical,reason} (AliasRedirects);
 * - unknown-brand rows are also read live from the index table
 *   (brand_key IS NULL) so the list is correct even before the
 *   warning sink writes anything.
 */
final class CatalogHealth
{
    public const BACKFILL_OPTION = 'jaam_catalog_backfill_state';
    public const REPORT_OPTION = 'jaam_catalog_reconcile_report';
    public const WARNINGS_OPTION = 'jaam_catalog_brand_warnings';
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
    ): array {
        $backfill ??= self::optionArray(self::BACKFILL_OPTION);
        $report ??= self::optionArray(self::REPORT_OPTION);
        $warnings ??= self::option(self::WARNINGS_OPTION, []);
        $collisions ??= self::option(self::COLLISION_OPTION, []);
        if (null === $unknownRows) {
            [$unknownRows, $unknownTotal] = self::unknownBrandRows();
        }
        $done = max(0, (int) ($backfill['done'] ?? 0));
        $total = max(0, (int) ($backfill['total'] ?? 0));
        $finished = !empty($backfill['finished']);
        $running = !$finished && $total > 0
            && ('' !== (string) ($backfill['lock_token'] ?? '')
                || $done < $total);
        $started = (int) ($backfill['started_at'] ?? 0) > 0 || $total > 0;
        return [
            'backfill' => [
                'done' => $done, 'total' => $total,
                'finished' => $finished, 'running' => $running,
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
            'brand_issues' => self::brandIssues($warnings, $unknownRows),
            'unknown_total' => $unknownTotal ?? count($unknownRows),
            'collisions' => self::collisionRows($collisions),
        ];
    }

    /**
     * Merge warning-sink rows with live unknown-brand rows.
     *
     * @param list<array{product_id:int,title:string}> $unknownRows
     * @return list<array{product_id:int,title:string,labels:list<string>,edit_url:string}>
     */
    public static function brandIssues(mixed $warnings, array $unknownRows): array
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
        return array_slice($issues, 0, self::MAX_LISTED);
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

        // Backfill progress — persistent, not a one-off click toast.
        $html .= '<p data-jaam-health-progress role="status" aria-live="polite">'
            . esc_html(self::progressText($backfill)) . '</p>';
        if ($backfill['total'] > 0) {
            $html .= '<progress max="100" value="' . (int) $backfill['percent'] . '"'
                . ' data-jaam-health-bar aria-label="پیشرفت بازسازی ایندکس">'
                . esc_html(self::fa($backfill['percent']) . '٪') . '</progress>';
        }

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
            if ($snapshot['unknown_total'] > count($issues)) {
                $html .= '<p class="jaam-hint">و '
                    . esc_html(self::fa($snapshot['unknown_total'] - count($issues)))
                    . ' محصول دیگر با برند نامشخص هست؛ پس از تعیین برند این‌ها،'
                    . ' بقیه در همین فهرست دیده می‌شوند.</p>';
            }
        }

        // Alias collisions.
        foreach ($snapshot['collisions'] as $collision) {
            $html .= '<p class="jaam-hint">نشانی مستعار «'
                . esc_html($collision['alias']) . '» (' . esc_html($collision['label'])
                . ') فعال نیست: ' . esc_html($collision['reason']) . '</p>';
        }
        return $html . '</section>';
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
