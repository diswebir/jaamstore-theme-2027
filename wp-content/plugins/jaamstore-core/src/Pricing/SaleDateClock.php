<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

/**
 * Sale-date parse/format in the SITE timezone (fix round 6,
 * wp-woo §9). WooCommerce reads date strings as site-local
 * ("Strings are defined in local WP timezone",
 * abstract-wc-data.php) while PHP's default timezone in
 * WordPress is UTC, so the old strtotime()/gmdate() pair
 * judged an unchanged Tehran form repost as a window
 * expansion and the rejection restore walked the window one
 * day earlier on every save. Every sale-date boundary now
 * goes through this clock: naive strings are site-local,
 * offset/Z strings keep their instant, formatting is
 * site-local, so parse(format(ts)) is stable (no day-walk).
 */
final class SaleDateClock
{
    public static function timezone(): \DateTimeZone
    {
        if (function_exists('wp_timezone')) {
            $tz = wp_timezone();
            if ($tz instanceof \DateTimeZone) {
                return $tz;
            }
        }
        if (function_exists('get_option')) {
            $name = (string) get_option('timezone_string', '');
            if ('' !== $name) {
                try {
                    return new \DateTimeZone($name);
                } catch (\Throwable) {
                    // fall through to offset/UTC
                }
            }
            $offset = get_option('gmt_offset', 0);
            if (is_numeric($offset) && 0.0 !== (float) $offset) {
                $minutes = (int) round((float) $offset * 60);
                $sign = $minutes < 0 ? '-' : '+';
                $abs = abs($minutes);
                try {
                    return new \DateTimeZone(sprintf(
                        '%s%02d:%02d', $sign, intdiv($abs, 60), $abs % 60));
                } catch (\Throwable) {
                    // fall through to UTC
                }
            }
        }
        return new \DateTimeZone('UTC');
    }

    /**
     * Parse a posted sale date to a Unix timestamp.
     * $endOfDay mirrors Woo's own save semantics for the
     * *_dates_to fields (product/variation/quick/bulk forms
     * store "Y-m-d 23:59:59" site-local): a date-only "to"
     * value means the END of that site-local day, so an
     * unchanged repost equals the persisted window exactly.
     */
    public static function parse(mixed $value, bool $endOfDay = false): ?int
    {
        if (null === $value || '' === $value) {
            return null;
        }
        if (is_int($value)) {
            return $value;
        }
        if (is_object($value) && method_exists($value, 'getTimestamp')) {
            return (int) $value->getTimestamp();
        }
        if (!is_string($value)) {
            return null;
        }
        $text = trim($value);
        if ('' === $text) {
            return null;
        }
        $tz = self::timezone();
        // Date-only: site-local day boundary.
        if (1 === preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            $dt = \DateTimeImmutable::createFromFormat(
                '!Y-m-d', $text, $tz);
            if (false === $dt) {
                return null;
            }
            return $endOfDay
                ? $dt->setTime(23, 59, 59)->getTimestamp()
                : $dt->getTimestamp();
        }
        // Explicit offset / Z: the instant is already pinned.
        if (1 === preg_match('/(?:Z|[+-]\d{2}:?\d{2})$/i', $text)) {
            $ts = strtotime($text);
            return false === $ts ? null : $ts;
        }
        // Naive datetime: site-local, like Woo's setters.
        try {
            return (new \DateTimeImmutable($text, $tz))->getTimestamp();
        } catch (\Throwable) {
            $ts = strtotime($text);
            return false === $ts ? null : $ts;
        }
    }

    /**
     * Truncate a timestamp to the site-local day boundary
     * Woo's form handlers force: from = 00:00:00, to =
     * 23:59:59 of the same site-local day
     * (class-wc-meta-box-product-data.php, class-wc-ajax.php
     * variation_bulk_action_variable_sale_schedule).
     */
    public static function truncateToDay(int $ts, bool $endOfDay): int
    {
        $dt = (new \DateTimeImmutable('@' . $ts))
            ->setTimezone(self::timezone());
        return $endOfDay
            ? $dt->setTime(23, 59, 59)->getTimestamp()
            : $dt->setTime(0, 0, 0)->getTimestamp();
    }

    /**
     * Parse a FORM sale-date bound as Woo stores it (fix
     * round 7, wp-woo §2 / security §3.1b): product,
     * variation, quick-edit and variation-bulk forms all
     * truncate a timed string to the day boundary before
     * the setter reads it site-local, so the guard must
     * judge the truncated instant — a posted
     * "2026-12-20 18:00" from-bound is stored as
     * 2026-12-20 00:00 site-local, a 12-hour expansion the
     * untruncated parse called a shrink. REST does NOT
     * truncate (Woo keeps the posted instant there), so
     * REST callers keep using parse().
     */
    public static function parseFormBound(
        mixed $value, bool $endOfDay = false
    ): ?int {
        if (is_int($value)) {
            return self::parse(gmdate('Y-m-d', $value), $endOfDay);
        }
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }
        // Literal Woo mirror (fix round 8, wp-woo 3 /
        // security 3.3): the form handlers run
        // date('Y-m-d 00:00:00', strtotime(wc_clean($text)))
        // under WordPress's PHP-default UTC, then the
        // setter reads that Y-m-d site-local. Every form
        // therefore truncates on the UTC date of the
        // strtotime() instant: naive (written date),
        // offset/Z, named timezone (2026-12-20 01:00
        // Asia/Tehran -> 2026-12-19), GMT+3, @epoch and
        // relative strings alike. The r7 offset-only
        // special case judged the exotic forms one day
        // later than Woo stores them. wc_clean is mirrored
        // (tags stripped, whitespace collapsed) and the
        // default zone is pinned to UTC for the strtotime
        // so the mirror holds whatever the host default is.
        $text = trim((string) preg_replace('/[\r\n\t ]+/', ' ',
            strip_tags($value)));
        if ('' === $text) {
            return null;
        }
        $previous = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            $ts = strtotime($text);
        } finally {
            date_default_timezone_set($previous);
        }
        if (false === $ts) {
            return null;
        }
        return self::parse(gmdate('Y-m-d', $ts), $endOfDay);
    }

    /** Site-local Y-m-d for form restore ('' when unset). */
    public static function formatDate(?int $ts): string
    {
        return null === $ts ? '' : (new \DateTimeImmutable('@' . $ts))
            ->setTimezone(self::timezone())->format('Y-m-d');
    }

    /** Site-local Y-m-d H:i:s for object restore. */
    public static function formatDateTime(?int $ts): ?string
    {
        return null === $ts ? null : (new \DateTimeImmutable('@' . $ts))
            ->setTimezone(self::timezone())->format('Y-m-d H:i:s');
    }
}
