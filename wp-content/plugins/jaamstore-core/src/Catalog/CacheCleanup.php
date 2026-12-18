<?php
declare(strict_types=1);

namespace JaamStoreCore\Catalog;

/**
 * Scheduled daily cleanup (phase 3 §3.4, fix round 1): expired
 * transient-ledger rows (+ their transient option rows), expired
 * lock/slot option rows, expired degrade-rate option rows,
 * expired jaam_rate_limits rows, and a count/bytes report for the
 * tools tab. Generation rows are NOT deleted (deleting one would
 * reset its generation to 0 and resurrect stale keys); old-scope
 * generations are reported, not purged.
 *
 * Scheduling mirrors BackfillScheduler: Action Scheduler group
 * `jaamstore-catalog`, fixed hook, FIXED EMPTY ARGS []; WP-Cron
 * daily fallback. The integrator calls register() +
 * scheduleDaily() from the post-guard bootstrap (CatalogWiring)
 * and unschedule() on deactivation.
 */
final class CacheCleanup
{
    public const GROUP = 'jaamstore-catalog';
    public const HOOK = 'jaam_catalog_cache_cleanup';
    /** Tools-tab report store (CatalogHealth reads it). */
    public const REPORT_OPTION = 'jaam_catalog_cache_cleanup_report';

    /** @var object wpdb-like */
    private object $db;

    public function __construct(object $wpdb)
    {
        $this->db = $wpdb;
    }

    /** Register the cleanup hook handler (integrator, post-guard). */
    public function register(): void
    {
        if (function_exists('add_action')) {
            add_action(self::HOOK, [$this, 'run']);
        }
    }

    /** Schedule the daily cleanup; idempotent. */
    public static function scheduleDaily(): bool
    {
        if (function_exists('as_schedule_recurring_action')) {
            if (function_exists('as_has_scheduled_action')
                && as_has_scheduled_action(self::HOOK, [], self::GROUP)) {
                return true;
            }
            $day = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
            return 0 !== (int) as_schedule_recurring_action(
                time() + $day, $day, self::HOOK, [], self::GROUP, true);
        }
        if (function_exists('wp_schedule_event')
            && function_exists('wp_next_scheduled')
            && !wp_next_scheduled(self::HOOK)) {
            return true === wp_schedule_event(
                time() + 86400, 'daily', self::HOOK, []);
        }
        return function_exists('wp_next_scheduled')
            && (bool) wp_next_scheduled(self::HOOK);
    }

    /** Deactivation: cancel the schedule, data stays. */
    public static function unschedule(): void
    {
        if (function_exists('as_unschedule_all_actions')) {
            as_unschedule_all_actions(self::HOOK, [], self::GROUP);
        }
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }

    /**
     * Run one cleanup pass.
     *
     * @return array{ledger_expired: int, transient_rows: int,
     *               lock_rows: int, degrade_rate_rows: int,
     *               rate_limits_expired: int,
     *               ledger_entries: int, ledger_bytes: int,
     *               generation_scopes: int}
     */
    public function run(): array
    {
        $prefix = (string) $this->db->prefix;
        $options = (string) $this->db->options;

        // Expired ledger rows: drop their transient option rows
        // first (value + timeout), then the ledger rows.
        $transientRows = $this->affected($this->db->query(
            "DELETE o FROM {$options} o"
            . " JOIN {$prefix}jaam_transient_ledger l"
            . " ON o.option_name IN (CONCAT('_transient_', l.transient_key),"
            . " CONCAT('_transient_timeout_', l.transient_key))"
            . ' WHERE l.expires_at <= UTC_TIMESTAMP()'
        ));
        $ledgerExpired = $this->affected($this->db->query(
            "DELETE FROM {$prefix}jaam_transient_ledger"
            . ' WHERE expires_at <= UTC_TIMESTAMP()'
        ));

        // Expired lock/slot rows (token:expiry in the past).
        $lockRows = (new CacheWpStore($this->db))->purgeExpiredLockRows();

        // Expired degrade-rate rows: key suffix is the minute
        // window; anything older than the previous minute is dead.
        $degradeRateRows = $this->affected($this->db->query(
            "DELETE FROM {$options}"
            . " WHERE option_name LIKE 'jaam\\_deg\\_rate\\_%'"
            . " AND autoload = 'off'"
            . " AND CAST(SUBSTRING_INDEX(option_name, '_', -1)"
            . ' AS UNSIGNED) < FLOOR(UNIX_TIMESTAMP() / 60) - 1'
        ));

        // Expired rate-limit buckets (bounded table growth).
        $rateLimitsExpired = $this->affected($this->db->query(
            "DELETE FROM {$prefix}jaam_rate_limits"
            . ' WHERE expires_at <= UTC_TIMESTAMP()'
        ));

        $ledger = $this->db->get_row(
            'SELECT COUNT(*) AS entries,'
            . ' COALESCE(SUM(byte_size), 0) AS bytes'
            . " FROM {$prefix}jaam_transient_ledger WHERE scope = 'catalog'"
        );
        $scopes = (int) $this->db->get_var(
            "SELECT COUNT(DISTINCT scope) FROM {$prefix}jaam_cache_generations"
        );

        $report = [
            'ledger_expired' => $ledgerExpired,
            'transient_rows' => $transientRows,
            'lock_rows' => $lockRows,
            'degrade_rate_rows' => $degradeRateRows,
            'rate_limits_expired' => $rateLimitsExpired,
            'ledger_entries' => is_object($ledger) ? (int) $ledger->entries : 0,
            'ledger_bytes' => is_object($ledger) ? (int) $ledger->bytes : 0,
            'generation_scopes' => $scopes,
        ];
        error_log('jaamstore catalog cache cleanup: '
            . (string) json_encode($report));
        // Persist for the tools tab (fix round 2 integration):
        // report + ran_at, autoload off (admin-only read).
        if (function_exists('update_option')) {
            update_option(self::REPORT_OPTION,
                $report + ['ran_at' => time()], false);
        }
        return $report;
    }

    private function affected(mixed $result): int
    {
        return false === $result || null === $result ? 0 : (int) $result;
    }
}
