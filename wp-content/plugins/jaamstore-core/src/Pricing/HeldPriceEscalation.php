<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;

/**
 * Held-row escalation (JS-P2-T53): admin decision deadline is the
 * end of the next working day (Sat-Thu 9-17, governing definition
 * 00/04 §6; official holidays via jaam_working_day_holidays
 * filter). The recurring jaam_held_price_escalation_check runs at
 * 9 and 17 on working days, scans overdue held rows (and answers
 * overdue SKU-exemption requests recorded in the
 * jaam_sku_exemption_requests option), and raises a persistent
 * dashboard alert + admin email + audit row every working day
 * until decided. A held row is NEVER auto-applied.
 */
final class HeldPriceEscalation
{
    public const HOOK = 'jaam_held_price_escalation_check';
    public const GROUP = 'jaamstore-orders';

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action(self::HOOK, [self::class, 'run']);
        add_action('admin_init', [self::class, 'ensureScheduled']);
    }

    /** Activation entry point. */
    public static function schedule(): void
    {
        self::ensureScheduled();
    }

    public static function ensureScheduled(): void
    {
        if (!function_exists('wp_next_scheduled') || !function_exists('wp_schedule_event')) {
            return;
        }
        if (false === wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(self::nextSlot(time()), 'twicedaily', self::HOOK);
        }
    }

    public static function unschedule(): void
    {
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook(self::HOOK);
        }
    }

    private static function timezone(): \DateTimeZone
    {
        $name = function_exists('get_option') ? (string) get_option('timezone_string', '') : '';
        try {
            return new \DateTimeZone('' !== $name ? $name : 'Asia/Tehran');
        } catch (\Throwable) {
            return new \DateTimeZone('Asia/Tehran');
        }
    }

    /** Working day = Saturday..Thursday, not an official holiday. */
    public static function isWorkingDay(int $timestamp): bool
    {
        $day = new \DateTimeImmutable('@' . $timestamp);
        $day = $day->setTimezone(self::timezone());
        // PHP 'w': 0 Sunday .. 6 Saturday. Iran working week Sat-Thu.
        if (5 === (int) $day->format('w')) {
            return false; // Friday
        }
        $holidays = function_exists('apply_filters')
            ? (array) apply_filters('jaam_working_day_holidays', []) : [];
        return !in_array($day->format('Y-m-d'), $holidays, true);
    }

    /** End (17:00) of the next working day after $timestamp's day. */
    public static function deadline(int $timestamp): int
    {
        $day = (new \DateTimeImmutable('@' . $timestamp))
            ->setTimezone(self::timezone())->setTime(17, 0);
        do {
            $day = $day->modify('+1 day');
        } while (!self::isWorkingDay($day->getTimestamp()));
        return $day->getTimestamp();
    }

    /** Next 9:00/17:00 working-day slot after $now. */
    public static function nextSlot(int $now): int
    {
        $tz = self::timezone();
        $day = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        for ($i = 0; $i < 14; $i++) {
            foreach ([9, 17] as $hour) {
                $slot = $day->modify("+{$i} days")->setTime($hour, 0);
                if ($slot->getTimestamp() > $now && self::isWorkingDay($slot->getTimestamp())) {
                    return $slot->getTimestamp();
                }
            }
        }
        return $now + 86400;
    }

    /**
     * Scan + alert. Returns overdue held rows (view model for the
     * "قیمت در انتظار تصمیم" panel view, theme agent B).
     *
     * @return array<int,array<string,mixed>>
     */
    public static function run(?BulkPriceBatch $batch = null, ?int $now = null): array
    {
        $now = $now ?? time();
        if (!self::isWorkingDay($now)) {
            return [];
        }
        $batch = $batch ?? PricingHooks::batchService();
        // Cap explicit (fix round 3): oldest-first scan, and a
        // truncated queue is named in the alert/audit instead of
        // rows past the cap falling out of escalation silently.
        $queue = $batch->heldQueueView();
        $overdue = [];
        foreach ($queue['rows'] as $row) {
            if (!empty($row['overdue'])) {
                $overdue[] = $row;
            }
        }
        $skuOverdue = self::overdueSkuExemptions($now);
        if ([] === $overdue && [] === $skuOverdue) {
            if (function_exists('delete_option')) {
                delete_option('jaam_held_price_alert');
            }
            return [];
        }
        $message = 'قیمت در انتظار تصمیم: ' . count($overdue)
            . ' ردیف نگه‌داشته از مهلت تصمیم مدیر کل گذشته است'
            . ([] !== $skuOverdue ? ' و ' . count($skuOverdue) . ' درخواست معافیت SKU بی‌پاسخ مانده است' : '')
            . '. ردیف‌ها خودکار اعمال نمی‌شوند؛ در تب قیمت تصمیم بگیرید.'
            . ($queue['truncated']
                ? ' (صف نگه‌داشته ' . $queue['total'] . ' ردیف است و این بررسی '
                    . $queue['shown'] . ' ردیف قدیمی‌تر را دید.)' : '');
        if (function_exists('update_option')) {
            update_option('jaam_held_price_alert', [
                'message' => $message, 'count' => count($overdue), 'at' => $now,
            ], false);
        }
        if (function_exists('wp_mail') && function_exists('get_option')) {
            $admin = (string) get_option('admin_email', '');
            if ('' !== $admin) {
                wp_mail($admin, 'تشدید قیمت نگه‌داشته جم استور', $message);
            }
        }
        // If the audit row cannot be written the alert still
        // fires (a silent overdue queue is worse), but the
        // failure is surfaced in the alert message itself.
        $audited = AuditLog::recordChecked('price_held_escalated', 0, [
            'held_overdue' => count($overdue),
            'held_total' => $queue['total'],
            'held_truncated' => $queue['truncated'],
            'sku_exemptions_overdue' => count($skuOverdue),
            'batch_ids' => array_values(array_unique(array_map(
                static fn (array $r): string => (string) ($r['batch_id'] ?? ''), $overdue
            ))),
        ], 'price_batch');
        if (!$audited && function_exists('update_option')) {
            update_option('jaam_held_price_alert', [
                'message' => $message . ' (ثبت گزارش حسابرسی تشدید انجام نشد.)',
                'count' => count($overdue), 'at' => $now,
            ], false);
        }
        return $overdue;
    }

    /** @return array<int,array<string,mixed>> SKU exemption requests past 2 working days */
    public static function overdueSkuExemptions(int $now): array
    {
        $requests = function_exists('get_option')
            ? get_option('jaam_sku_exemption_requests', []) : [];
        if (!is_array($requests)) {
            return [];
        }
        $out = [];
        foreach ($requests as $request) {
            if (!is_array($request) || !empty($request['answered_at'])) {
                continue;
            }
            $requestedAt = (int) ($request['requested_at'] ?? 0);
            // 2 working days: deadline() twice.
            if ($requestedAt > 0 && $now > self::deadline(self::deadline($requestedAt))) {
                $out[] = $request;
            }
        }
        return $out;
    }
}
