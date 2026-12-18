<?php
declare(strict_types=1);

namespace JaamStoreCore\Support;

/**
 * WP-CLI catalog health commands (JS-P3-T16; phase 3 step 1
 * §3.7/§3.9): `wp jaam catalog status|reindex|reconcile`.
 * Counted Persian output, same numbers the tools tab shows.
 * The index service is builder A's (CatalogWiring); this command
 * only drives its public backfill/reconciler surface — no second
 * index logic. --batch/--from-id are accepted for plan parity
 * but honestly reported as unsupported until BackfillRunner
 * grows them (chunk size stays its jaam_catalog_backfill_chunk
 * filter); reindex runs chunks synchronously to completion.
 */
final class CatalogCliCommand
{
    /** @var callable():?object */
    private $serviceProvider;

    /** @var callable(string):void */
    private $out;

    /**
     * @param null|callable():?object $serviceProvider IndexService
     * @param null|callable(string):void $out line sink (WP_CLI::log)
     */
    public function __construct(?callable $serviceProvider = null, ?callable $out = null)
    {
        $this->serviceProvider = $serviceProvider ?? static function (): ?object {
            return class_exists('JaamStoreCore\\Catalog\\CatalogWiring')
                ? \JaamStoreCore\Catalog\CatalogWiring::service() : null;
        };
        $this->out = $out ?? static function (string $line): void {
            if (class_exists('WP_CLI')) {
                \WP_CLI::log($line);
            } else {
                echo $line . "\n"; // phpcs:ignore -- CLI sink fallback
            }
        };
    }

    public static function register(): void
    {
        if (defined('WP_CLI') && WP_CLI && class_exists('WP_CLI')) {
            \WP_CLI::add_command('jaam catalog', new self());
        }
    }

    /**
     * Index health: backfill progress, last drift report,
     * unknown-brand and alias-collision counts.
     *
     * ## EXAMPLES
     *
     *     wp jaam catalog status
     *
     * @param list<string> $args
     * @param array<string,mixed> $assoc
     */
    public function status(array $args = [], array $assoc = []): void
    {
        $service = $this->service();
        $status = $service->backfill()->status();
        $this->line('ایندکس کاتالوگ: ' . self::fa((int) $status['done'])
            . ' از ' . self::fa((int) $status['total']) . ' محصول؛ '
            . (!empty($status['finished']) ? 'بازسازی تمام شده است.'
                : (!empty($status['running']) ? 'بازسازی در حال اجراست.'
                    : 'بازسازی در حال اجرا نیست.')));
        $report = function_exists('get_option')
            ? get_option('jaam_catalog_reconcile_report', []) : [];
        if (is_array($report) && [] !== $report) {
            $this->line('آخرین بررسی رانش: گمشده ' . self::fa((int) ($report['missing'] ?? 0))
                . '، یتیم ' . self::fa((int) ($report['orphan'] ?? 0))
                . '، کهنه ' . self::fa((int) ($report['stale'] ?? 0))
                . ' از ' . self::fa((int) ($report['checked'] ?? 0)) . ' محصول بررسی‌شده.');
        } else {
            $this->line('گزارش بررسی رانش هنوز ثبت نشده است.');
        }
        $this->line('محصول با برند نامشخص: ' . self::fa($this->unknownBrandCount()));
        $collisions = function_exists('get_option')
            ? get_option('jaam_alias_collisions', []) : [];
        $this->line('برخورد نشانی مستعار: '
            . self::fa(is_array($collisions) ? count($collisions) : 0));
    }

    /**
     * Rebuild the catalog index now (chunked, to completion).
     *
     * ## OPTIONS
     *
     * [--batch=<n>]
     * : Accepted for parity; not yet honoured by the runner.
     *
     * [--from-id=<n>]
     * : Accepted for parity; not yet honoured by the runner.
     *
     * ## EXAMPLES
     *
     *     wp jaam catalog reindex
     *
     * @param list<string> $args
     * @param array<string,mixed> $assoc
     */
    public function reindex(array $args = [], array $assoc = []): void
    {
        if (isset($assoc['batch']) || isset($assoc['from-id'])) {
            $this->line('هشدار: --batch و --from-id هنوز در موتور بک‌فیل پشتیبانی نمی‌شوند و نادیده گرفته شدند؛ اندازه تکه از فیلتر jaam_catalog_backfill_chunk می‌آید.');
        }
        $service = $this->service();
        $backfill = $service->backfill();
        $result = $backfill->start();
        if (empty($result['started']) && empty($result['finished'])) {
            $this->line('بازسازی از قبل در حال اجراست؛ چیزی شروع نشد.');
            return;
        }
        $config = method_exists($service, 'config') ? $service->config() : [];
        $guard = 0;
        do {
            $chunk = $backfill->runChunk(is_array($config) ? $config : []);
            $this->line('ایندکس کاتالوگ: ' . self::fa((int) $chunk['done'])
                . ' از ' . self::fa((int) $chunk['total']) . ' محصول');
            $guard++;
        } while (empty($chunk['finished']) && empty($chunk['locked']) && $guard < 10000);
        if (!empty($chunk['locked'])) {
            $this->line('بازسازی قفل است (اجرای هم‌زمان دیگری)؛ پس از پایان آن دوباره تلاش کنید.');
            return;
        }
        $this->line('بازسازی ایندکس تمام شد.');
    }

    /**
     * Drift reconcile now: missing/orphan/stale, counted.
     *
     * ## EXAMPLES
     *
     *     wp jaam catalog reconcile
     *
     * @param list<string> $args
     * @param array<string,mixed> $assoc
     */
    public function reconcile(array $args = [], array $assoc = []): void
    {
        $service = $this->service();
        $config = method_exists($service, 'config') ? $service->config() : [];
        $report = $service->reconciler()->reconcile(is_array($config) ? $config : []);
        $this->line('بررسی رانش تمام شد: گمشده ' . self::fa((int) $report['missing'])
            . '، یتیم ' . self::fa((int) $report['orphan'])
            . '، کهنه ' . self::fa((int) $report['stale'])
            . ' از ' . self::fa((int) $report['checked']) . ' محصول بررسی‌شده'
            . ' در ' . self::fa((int) $report['duration']) . ' ثانیه.');
    }

    private function service(): object
    {
        $service = ($this->serviceProvider)();
        if (!is_object($service)) {
            $message = 'سرویس ایندکس کاتالوگ ثبت نشده است؛ افزونه همراه و ووکامرس را بررسی کنید.';
            if (class_exists('WP_CLI')) {
                \WP_CLI::error($message);
            }
            throw new \RuntimeException($message);
        }
        return $service;
    }

    private function unknownBrandCount(): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'get_var')
            || !method_exists($wpdb, 'prepare')) {
            return 0;
        }
        $table = (string) ($wpdb->prefix ?? 'wp_') . 'jaam_catalog_index';
        if (!$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table))) {
            return 0;
        }
        return (int) $wpdb->get_var(
            "SELECT COUNT(*) FROM `{$table}` WHERE brand_key IS NULL");
    }

    private function line(string $text): void
    {
        ($this->out)($text);
    }

    public static function fa(int $value): string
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
}
