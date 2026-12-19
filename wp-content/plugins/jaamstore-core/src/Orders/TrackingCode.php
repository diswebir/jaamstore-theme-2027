<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Tracking code JM… (phase 6 doc 03 §5/§5.1, ADR-022): JM + 26
 * chars from a 32-char unambiguous alphabet, derived from
 * random_bytes(16) (128-bit). Only hash_hmac('sha256', code,
 * wp_salt()) + last4 + mobile_hash persist in jaam_order_tracking
 * (PK order_id, UNIQUE code_hash); the raw code is shown once and
 * never enters email, logs, admin columns or stored responses.
 * Reissue (seller, jaam_manage_orders) is capped 3/24h per order,
 * 10 per order lifetime, 10/24h per seller — hard rejects, the
 * current code stays valid on reject, counts under named locks.
 */
final class TrackingCode
{
    /**
     * 32 symbols, no 0/O/1/I/l. Index = 5 bits of entropy.
     * Letters without I/L/O (23) + digits 2-9 (8) = 31, so the
     * 32nd unambiguous symbol is '-'; pure alphanumerics cannot
     * reach 32 under the governing exclusions.
     */
    public const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789-';
    public const LENGTH = 26;
    public const REISSUE_PER_DAY = 3;
    public const REISSUE_LIFETIME = 10;
    public const REISSUE_SELLER_PER_DAY = 10;

    /**
     * Generate one code. 26 chars × 5 bits = 130 bits drawn from
     * 17 random bytes; the first 16 bytes are the governing
     * random_bytes(16) floor, byte 17 covers the last 2 bits so
     * no symbol is biased. $bytes is the test seam.
     */
    public static function generate(?callable $bytes = null): string
    {
        $raw = null !== $bytes ? (string) $bytes(17) : random_bytes(17);
        $code = 'JM';
        $buffer = 0;
        $bits = 0;
        $offset = 0;
        while (strlen($code) < 2 + self::LENGTH) {
            while ($bits < 5) {
                $buffer = ($buffer << 8) | ord($raw[$offset++]);
                $bits += 8;
            }
            $bits -= 5;
            $code .= self::ALPHABET[($buffer >> $bits) & 31];
        }
        return $code;
    }

    /** Shape check before any lookup (uniform 404 either way). */
    public static function isWellFormed(string $code): bool
    {
        return 1 === preg_match(
            '/^JM[' . self::ALPHABET . ']{' . self::LENGTH . '}$/',
            strtoupper(trim($code))
        );
    }

    public static function normalize(string $code): string
    {
        return strtoupper(trim($code));
    }

    /** Stored hash; salt never leaves the server. */
    public static function hash(string $code, string $salt): string
    {
        return hash_hmac('sha256', self::normalize($code), $salt);
    }

    public static function last4(string $code): string
    {
        return substr(self::normalize($code), -4);
    }

    public static function mobileHash(string $mobile, string $salt): string
    {
        return hash_hmac('sha256', 'mobile:' . $mobile, $salt);
    }

    private static function salt(): string
    {
        return function_exists('wp_salt') ? (string) wp_salt() : '';
    }

    private static function table(object $wpdb): string
    {
        return (string) $wpdb->prefix . 'jaam_order_tracking';
    }

    /**
     * Insert the tracking row for a new order, regenerating on the
     * (astronomically unlikely) UNIQUE(code_hash) collision.
     * Returns the raw code once, or '' when storage failed — the
     * caller must then not publish the order.
     */
    public static function issue(object $wpdb, int $orderId, string $mobile): string
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $code = self::generate();
            $ok = $wpdb->query($wpdb->prepare(
                'INSERT INTO ' . self::table($wpdb)
                . ' (order_id, code_hash, code_last4, mobile_hash,'
                . ' reissue_count, created_at) VALUES (%d, %s, %s, %s, 0, %s)',
                $orderId,
                self::hash($code, self::salt()),
                self::last4($code),
                self::mobileHash($mobile, self::salt()),
                gmdate('Y-m-d H:i:s')
            ));
            if (false !== $ok && 1 === (int) $ok) {
                return $code;
            }
            // Duplicate order row = already issued (replay path):
            // never mint a second code for the same order.
            if (self::rowForOrder($wpdb, $orderId)) {
                return '';
            }
        }
        return '';
    }

    /** @return array<string,mixed>|null */
    public static function rowForOrder(object $wpdb, int $orderId): ?array
    {
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT order_id, code_hash, code_last4, mobile_hash,'
            . ' reissue_count, created_at, reissued_at FROM '
            . self::table($wpdb) . ' WHERE order_id = %d',
            $orderId
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        return is_array($row) ? $row : null;
    }

    /** Order id for a full code (admin exact search), 0 if none. */
    public static function orderIdForCode(object $wpdb, string $code): int
    {
        if (!self::isWellFormed($code)) {
            return 0;
        }
        $id = $wpdb->get_var($wpdb->prepare(
            'SELECT order_id FROM ' . self::table($wpdb)
            . ' WHERE code_hash = %s',
            self::hash($code, self::salt())
        ));
        return null === $id ? 0 : (int) $id;
    }

    /**
     * Pure cap decision (§5.1): every cap is a hard reject and the
     * current code is NOT invalidated by a rejected attempt.
     *
     * @return array{ok:bool,reason:?string}
     */
    public static function reissueDecision(
        int $orderLast24h,
        int $orderLifetime,
        int $sellerLast24h
    ): array {
        if ($orderLifetime >= self::REISSUE_LIFETIME) {
            return ['ok' => false, 'reason' => 'lifetime_cap'];
        }
        if ($orderLast24h >= self::REISSUE_PER_DAY) {
            return ['ok' => false, 'reason' => 'order_day_cap'];
        }
        if ($sellerLast24h >= self::REISSUE_SELLER_PER_DAY) {
            return ['ok' => false, 'reason' => 'seller_day_cap'];
        }
        return ['ok' => true, 'reason' => null];
    }

    /**
     * Seller reissue under the two named locks, in fixed order
     * (order, then seller), released on every exit. Counts: 24h
     * windows from jaam_audit_log reissue rows (governing §8),
     * lifetime from reissue_count on the tracking row. The swap
     * is one UPDATE so the old code dies the same instant.
     *
     * @param callable(string,int,array,string,int):bool $audit
     * @return array{ok:bool,code:?string,reason:?string,last4:?string}
     */
    public static function reissue(
        object $wpdb,
        int $orderId,
        int $actorId,
        string $reason,
        callable $audit
    ): array {
        $fail = static fn (string $why): array => [
            'ok' => false, 'code' => null, 'reason' => $why, 'last4' => null,
        ];
        if ('' === trim($reason)) {
            return $fail('reason_required');
        }
        $locks = [
            'jaam_tracking_reissue_' . $orderId,
            'jaam_tracking_reissue_seller_' . $actorId,
        ];
        $held = [];
        try {
            foreach ($locks as $lock) {
                $got = $wpdb->get_var($wpdb->prepare(
                    'SELECT GET_LOCK(%s, 10)', $lock
                ));
                if (1 !== (int) $got) {
                    return $fail('lock_timeout');
                }
                $held[] = $lock;
            }
            $row = self::rowForOrder($wpdb, $orderId);
            if (null === $row) {
                return $fail('not_found');
            }
            $auditTable = (string) $wpdb->prefix . 'jaam_audit_log';
            $since = time() - 86400;
            $orderDay = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$auditTable} WHERE event = %s"
                . ' AND object_type = %s AND object_id = %d'
                . ' AND created_at >= %d',
                'tracking_reissued', 'order', $orderId, $since
            ));
            $sellerDay = (int) $wpdb->get_var($wpdb->prepare(
                "SELECT COUNT(*) FROM {$auditTable} WHERE event = %s"
                . ' AND actor_id = %d AND created_at >= %d',
                'tracking_reissued', $actorId, $since
            ));
            $decision = self::reissueDecision(
                $orderDay, (int) $row['reissue_count'], $sellerDay
            );
            if (!$decision['ok']) {
                $audit('tracking_reissue_rejected', $actorId,
                    ['reason' => $decision['reason']], 'order', $orderId);
                return $fail((string) $decision['reason']);
            }
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $code = self::generate();
                $ok = $wpdb->query($wpdb->prepare(
                    'UPDATE ' . self::table($wpdb)
                    . ' SET code_hash = %s, code_last4 = %s,'
                    . ' reissue_count = reissue_count + 1, reissued_at = %s'
                    . ' WHERE order_id = %d AND code_hash = %s',
                    self::hash($code, self::salt()),
                    self::last4($code),
                    gmdate('Y-m-d H:i:s'),
                    $orderId,
                    (string) $row['code_hash']
                ));
                if (1 === (int) $ok) {
                    $audit('tracking_reissued', $actorId,
                        ['reason' => trim($reason),
                         'last4' => self::last4($code)], 'order', $orderId);
                    return ['ok' => true, 'code' => $code,
                            'reason' => null, 'last4' => self::last4($code)];
                }
                if (false === $ok) {
                    continue; // hash collision: mint again
                }
                return $fail('conflict'); // row changed under us
            }
            return $fail('collision');
        } finally {
            foreach (array_reverse($held) as $lock) {
                $wpdb->query($wpdb->prepare(
                    'SELECT RELEASE_LOCK(%s)', $lock
                ));
            }
        }
    }

    /** Delete the row when a draft publish fails pre-publication. */
    public static function discard(object $wpdb, int $orderId): void
    {
        $wpdb->query($wpdb->prepare(
            'DELETE FROM ' . self::table($wpdb) . ' WHERE order_id = %d',
            $orderId
        ));
    }
}
