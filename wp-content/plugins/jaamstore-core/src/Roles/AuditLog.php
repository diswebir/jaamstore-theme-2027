<?php
declare(strict_types=1);

namespace JaamStoreCore\Roles;

/**
 * Fail-closed audit writer (plan 02/01 §7.1, JS-P2-T55/T57; fix
 * round 1 security S5 / architect A4).
 *
 * Closed event list: an unknown event is refused, never written
 * under a made-up name (the governing catalog is 00/05 §7; this
 * class is its phase-2 writer, not a second catalog). Details are
 * masked before storage: phone/email keep only a recognisable
 * fragment, secrets/tokens/passwords/recipients never land raw.
 *
 * Three caller classes, stated honestly (fix round 3, architect
 * C4 / security §3.3 — the previous docblock claimed every caller
 * aborts on false, which was false for rejections):
 *  1. Intent/completion (settings + import/export, role/capability,
 *     coupon save, bulk + single price, contact/external-link
 *     change, product trash/restore, system tools): record()
 *     returning false MUST abort or neutralize the operation.
 *     Intent rows are written before the operation and completion
 *     rows after (or inside the same DB transaction for core
 *     writes); an intent row whose CAS then loses is a record of
 *     an attempted save, not of a landed change.
 *  2. Rejection (refund/paid-order/price/coupon/substitute/trash
 *     attempts): the rejection stands regardless of the audit
 *     outcome — money stays fail-closed — but the result is
 *     CHECKED via recordRejection(): one retry, then a persistent
 *     admin alert (jaam_audit_failure_alert, manage_options) +
 *     error_log, so a refused attempt is never silently traceless.
 *  3. Escalation/recovery notices: checked the same way and the
 *     failure is surfaced in the outcome/alert, never swallowed.
 */
final class AuditLog
{
    public const TABLE_SUFFIX = 'jaam_audit_log';

    /**
     * Closed phase-2 event list (§7.1). Fix round 2 (audit B4 /
     * security T3): every event production code emits is listed —
     * sensitive_field_ignored, test_email_confirmed and
     * role_caps_synced were silently refused before — plus the
     * recovery/substitute/blocked-reset events this round adds.
     * A unit test scans src/ for record() literals and asserts the
     * set is a subset of this list, so the catalog cannot drift
     * from its callers again.
     */
    public const EVENTS = [
        'settings_saved', 'settings_save_intent', 'settings_sensitive_ignored',
        'settings_exported', 'settings_imported', 'settings_import_intent',
        'settings_rollback', 'settings_reset', 'settings_blocked_reset',
        'contact_changed', 'external_link_changed',
        'role_synced', 'role_caps_synced', 'role_deactivated', 'role_uninstalled',
        'app_passwords_revoked',
        'coupon_saved', 'coupon_cap_rejected', 'coupon_aggregate_rejected',
        'price_batch_applied', 'price_batch_intent', 'price_batch_chunk', 'price_batch_rolled_back',
        'price_batch_recovered', 'price_batch_rollback_blocked', 'price_batch_rollback_abandoned',
        'price_held_escalated', 'price_held_rejected',
        'price_held_approved', 'migration_banner_dismissed',
        'price_single_changed', 'price_single_rejected',
        'price_single_confirmed', 'substitute_product_rejected',
        'product_trashed', 'product_untrashed',
        'product_trash_rejected', 'refund_attempt_rejected',
        'paid_order_reduction_rejected', 'system_tool_run',
        'logo_svg_uploaded', 'meta_sensitive_ignored',
        'sensitive_field_ignored', 'test_email_confirmed',
        'audit_write_failed', 'order_note_deleted',
        'order_meta_changed', 'order_meta_rejected',
        'download_access_granted', 'download_access_revoked',
        'download_access_rejected', 'variation_bulk_changed',
        'order_action_rejected',
        // Phase 6 doc 03: tracking reissue, notification
        // escalation/resend, login lock, app-password create.
        'tracking_reissued', 'tracking_reissue_rejected',
        'tracking_reissue_alert_acked', 'notification_escalated',
        'notification_resent', 'login_account_locked',
        'app_password_created',
    ];

    /** Audit retention mechanism default (owner policy may shorten). */
    public const RETENTION_SECONDS = 63072000; // 2 years

    /** @var null|callable(string,int,array,string,int):bool test seam */
    private static $writer = null;

    /** @param null|callable(string,int,array,string,int):bool $writer */
    public static function setWriterForTests(?callable $writer): void
    {
        self::$writer = $writer;
    }

    public static function tableName(object $wpdb): string
    {
        return (string) ($wpdb->prefix ?? 'wp_') . self::TABLE_SUFFIX;
    }

    /**
     * @param array<string,mixed> $details masked before storage
     */
    public static function record(
        string $event,
        int $actorId,
        array $details = [],
        string $objectType = '',
        int $objectId = 0
    ): bool {
        if (!in_array($event, self::EVENTS, true)) {
            return false; // closed list: no invented audit rows
        }
        $masked = self::mask($details);
        if (null !== self::$writer) {
            try {
                return (bool) (self::$writer)($event, $actorId, $masked, $objectType, $objectId);
            } catch (\Throwable) {
                return false;
            }
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'insert')) {
            return false; // no store = fail closed, never silent
        }
        $json = json_encode($masked, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (false === $json) {
            return false;
        }
        $result = $wpdb->insert(self::tableName($wpdb), [
            'event' => $event,
            'actor_id' => $actorId,
            'object_type' => substr($objectType, 0, 32),
            'object_id' => $objectId,
            'details' => $json,
            'created_at' => time(),
        ]);
        return false !== $result && 0 !== (int) $result;
    }

    /** Option holding the last audit-write failure for admins. */
    public const FAILURE_ALERT_OPTION = 'jaam_audit_failure_alert';

    /**
     * Checked audit write (fix round 3): one retry on failure,
     * then a persistent admin-visible alert + error_log. Returns
     * whether the row landed; callers in the intent/completion
     * class abort on false, rejection callers keep the rejection
     * and may surface audit_failed in their response shape.
     *
     * @param array<string,mixed> $details
     */
    public static function recordChecked(
        string $event,
        int $actorId,
        array $details = [],
        string $objectType = '',
        int $objectId = 0
    ): bool {
        if (self::record($event, $actorId, $details, $objectType, $objectId)) {
            return true;
        }
        if (self::record($event, $actorId, $details, $objectType, $objectId)) {
            return true; // transient store failure, row landed on retry
        }
        self::raiseFailureAlert($event, $actorId, $objectType, $objectId);
        return false;
    }

    /**
     * Rejection audit: same checked write; the rejection itself
     * is the caller's and stands even when this returns false.
     *
     * @param array<string,mixed> $details
     */
    public static function recordRejection(
        string $event,
        int $actorId,
        array $details = [],
        string $objectType = '',
        int $objectId = 0
    ): bool {
        return self::recordChecked($event, $actorId, $details, $objectType, $objectId);
    }

    /**
     * Rate-safe rejection audit (fix round 6, wp-woo §11):
     * identical refusals (same actor/event/object/surface/
     * reason) coalesce to one row per window, so a forged or
     * repeated POST cannot spam the audit table, while the
     * first refusal always lands checked. Suppression is not
     * silence: the coalesced row stands for the window and
     * the refusal itself is unaffected. Without transients
     * (unit seam) the checked write runs uncoalesced.
     *
     * @param array<string,mixed> $details
     */
    public static function recordRejectionRateLimited(
        string $event,
        int $actorId,
        array $details = [],
        string $objectType = '',
        int $objectId = 0,
        int $windowSeconds = 60
    ): bool {
        if (function_exists('get_transient')
            && function_exists('set_transient')) {
            $key = 'jaam_audit_rl_' . hash('sha256', implode('|', [
                $event, (string) $actorId, $objectType,
                (string) $objectId,
                (string) ($details['surface'] ?? ''),
                (string) ($details['reason'] ?? ''),
            ]));
            if (get_transient($key)) {
                return true; // coalesced into the window's row
            }
            set_transient($key, 1, max(1, $windowSeconds));
        }
        return self::recordRejection(
            $event, $actorId, $details, $objectType, $objectId);
    }

    /** Persistent fallback trace when the audit store itself fails. */
    private static function raiseFailureAlert(
        string $event,
        int $actorId,
        string $objectType,
        int $objectId
    ): void {
        error_log('[jaamstore-core] audit_write_failed event=' . $event
            . ' actor=' . $actorId . ' object=' . $objectType . ':' . $objectId);
        if (!function_exists('update_option')) {
            return;
        }
        $previous = function_exists('get_option')
            ? get_option(self::FAILURE_ALERT_OPTION) : null;
        $count = is_array($previous) ? (int) ($previous['count'] ?? 0) + 1 : 1;
        update_option(self::FAILURE_ALERT_OPTION, [
            'message' => 'ثبت گزارش حسابرسی انجام نشد (' . $event
                . ')؛ عملیات رد/متوقف شد ولی ردیف حسابرسی نوشته نشد. '
                . 'جدول حسابرسی و سلامت دیتابیس را بررسی کنید.',
            'event' => $event,
            'actor_id' => $actorId,
            'object_type' => $objectType,
            'object_id' => $objectId,
            'count' => $count,
            'at' => time(),
        ], false);
    }

    /**
     * Mask sensitive values recursively. Keys naming a secret are
     * fully hidden; phone/email-shaped values keep only last-4 /
     * first-letter+domain so an admin can recognise the change
     * without the audit log becoming a contact directory.
     *
     * @param array<string,mixed> $details
     * @return array<string,mixed>
     */
    public static function mask(array $details): array
    {
        $out = [];
        foreach ($details as $key => $value) {
            $k = (string) $key;
            if (is_array($value)) {
                $out[$k] = self::mask($value);
                continue;
            }
            if (1 === preg_match('/token|secret|password|api[_-]?key|recipient/i', $k)) {
                $out[$k] = '***';
                continue;
            }
            if (is_string($value)) {
                $out[$k] = self::maskValue($k, $value);
                continue;
            }
            $out[$k] = $value;
        }
        return $out;
    }

    private static function maskValue(string $key, string $value): string
    {
        if (1 === preg_match('/^[^\s@]+@[^\s@]+\.[^\s@]+$/', $value)) {
            [$local, $domain] = explode('@', $value, 2);
            return substr($local, 0, 1) . '***@' . $domain;
        }
        $digits = (string) preg_replace('/\D+/', '', $value);
        if ((1 === preg_match('/phone|mobile|tel/i', $key) && strlen($digits) >= 7)
            || (1 === preg_match('/^\+?\d[\d\s\-()]{8,}\d$/', $value) && strlen($digits) >= 10)) {
            return '***' . substr($digits, -4);
        }
        // Free text (reason_text, notes, labels): a phone/email
        // embedded in a sentence is masked too (security T3) —
        // the audit log must not become a contact directory via
        // the reason field. Persian/Arabic digits are folded for
        // detection; the replacement keeps only the last 4.
        $masked = (string) preg_replace_callback(
            '/[^\s@]+@[^\s@]+\.[^\s@]+/u',
            static function (array $m): string {
                [$local, $domain] = explode('@', $m[0], 2);
                return substr($local, 0, 1) . '***@' . $domain;
            },
            $value
        );
        $masked = (string) preg_replace_callback(
            '/(?<![\d۰-۹٠-٩])\+?[\d۰-۹٠-٩][\d۰-۹٠-٩\s\-()]{8,}[\d۰-۹٠-٩](?![\d۰-۹٠-٩])/u',
            static function (array $m): string {
                $folded = strtr($m[0], [
                    '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
                    '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
                    '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
                    '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
                ]);
                $only = (string) preg_replace('/\D+/', '', $folded);
                return strlen($only) >= 10 ? '***' . substr($only, -4) : $m[0];
            },
            $masked
        );
        return $masked;
    }

    /**
     * Retention prune (seo-perf #6): delete audit rows older than
     * $cutoff. Returns rows deleted, or -1 when no store is
     * reachable (caller logs; pruning is never fail-open for the
     * audited operation itself, it runs on the maintenance cron).
     */
    public static function pruneOlderThan(int $cutoff): int
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !method_exists($wpdb, 'query')
            || !method_exists($wpdb, 'prepare')) {
            return -1;
        }
        // Bounded chunks (fix round 3, seo-perf §6): at most
        // 5 x 1000 rows per cron call; backlog drains later.
        $total = 0;
        for ($chunk = 0; $chunk < 5; $chunk++) {
            $deleted = $wpdb->query($wpdb->prepare(
                'DELETE FROM ' . self::tableName($wpdb)
                . ' WHERE created_at < %d LIMIT %d',
                $cutoff, 1000
            ));
            if (false === $deleted) {
                return 0 === $total ? -1 : $total;
            }
            $total += (int) $deleted;
            if ((int) $deleted < 1000) {
                break;
            }
        }
        return $total;
    }
}
