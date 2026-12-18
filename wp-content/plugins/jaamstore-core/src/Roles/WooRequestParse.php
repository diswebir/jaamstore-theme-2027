<?php
declare(strict_types=1);

namespace JaamStoreCore\Roles;

/**
 * Parse request input EXACTLY as the WooCommerce handler
 * parses it (fix round 7, security §3.1/3.2 — the parse-
 * differential lesson). A priority-0 guard that reads
 * (int) $_POST['product_id'] and returns on <= 0 is bypassed
 * by product_id=-{id} when Woo reads absint() and executes
 * on the positive id; a guard that absints where Woo intvals
 * (download grant order_id) judges a different order than
 * Woo acts on. Every guard therefore reads ids/strings
 * through the same function Woo's handler uses:
 * absint(), intval(), wc_clean(wp_unslash(...)),
 * sanitize_text_field(wp_unslash(...)).
 *
 * Live WordPress/WooCommerce functions win when present;
 * the fallbacks mirror them for unit tests (WP absint is
 * abs(intval()); wc_clean is sanitize_text_field per scalar,
 * recursive over arrays; wp_unslash is stripslashes_deep).
 */
final class WooRequestParse
{
    /** WP absint(): abs(intval($value)). */
    public static function absint(mixed $value): int
    {
        return function_exists('absint')
            ? (int) absint($value) : abs((int) $value);
    }

    /** PHP intval() as Woo uses it for download order/product. */
    public static function intval(mixed $value): int
    {
        return (int) $value;
    }

    /** wp_unslash(): stripslashes_deep(). */
    public static function unslash(mixed $value): mixed
    {
        if (function_exists('wp_unslash')) {
            return wp_unslash($value);
        }
        if (is_array($value)) {
            return array_map([self::class, 'unslash'], $value);
        }
        return is_string($value) ? stripslashes($value) : $value;
    }

    /** wc_clean(wp_unslash($value)): recursive sanitize_text_field. */
    public static function clean(mixed $value): mixed
    {
        $value = self::unslash($value);
        if (function_exists('wc_clean')) {
            return wc_clean($value);
        }
        if (is_array($value)) {
            return array_map([self::class, 'cleanScalar'], $value);
        }
        return self::cleanScalar($value);
    }

    private static function cleanScalar(mixed $value): mixed
    {
        if (is_array($value)) {
            return array_map([self::class, 'cleanScalar'], $value);
        }
        if (!is_scalar($value)) {
            return $value;
        }
        if (function_exists('sanitize_text_field')) {
            return sanitize_text_field((string) $value);
        }
        // sanitize_text_field mirror for the shapes guards
        // judge: strip tags/octets, collapse whitespace runs.
        $text = strip_tags((string) $value);
        $text = (string) preg_replace('/[\r\n\t ]+/', ' ', $text);
        return trim($text);
    }

    /** sanitize_text_field(wp_unslash($value)) as a string. */
    public static function text(mixed $value): string
    {
        $clean = self::clean($value);
        return is_scalar($clean) ? (string) $clean : '';
    }

    /**
     * Written-reason value (fix round 10, security §3.2):
     * a non-scalar/bool reason is EMPTY, never the literal
     * "Array" a (string) cast produced — that cast let
     * jaam_abandon_reason[]=x satisfy the required-reason
     * gate and falsified the audit reason_text, and the
     * same cast satisfied the REST 10-20% second-confirm.
     * Scalar reasons are unslashed + trimmed.
     */
    public static function reasonText(mixed $value): string
    {
        if (!is_scalar($value) || is_bool($value)) {
            return '';
        }
        return trim((string) self::unslash($value));
    }

    /**
     * Nonce value as check_ajax_referer($action, $field)
     * reads it (fix round 8, security §3.1 — the seller
     * verdict): the named field when isset() (present-but-
     * empty does NOT fall back; present-but-null does),
     * else $_REQUEST['_ajax_nonce'], else
     * $_REQUEST['_wpnonce'] (wp-includes/pluggable.php
     * check_ajax_referer). A guard reading only the named
     * field returned early on a renamed seller nonce while
     * Woo verified it via the fallback and executed.
     * $fallback=false mirrors check_admin_referer (the
     * mark_order_status surface: _wpnonce only, no chain).
     * Delete-meta's no-arg check_ajax_referer is the pure
     * chain: nonce($request, '_ajax_nonce') reproduces it.
     */
    public static function nonce(
        array $request, string $field, bool $fallback = true
    ): string {
        if (isset($request[$field])) {
            $value = $request[$field];
        } elseif ($fallback && isset($request['_ajax_nonce'])) {
            $value = $request['_ajax_nonce'];
        } elseif ($fallback && isset($request['_wpnonce'])) {
            $value = $request['_wpnonce'];
        } else {
            return '';
        }
        return is_scalar($value)
            ? (string) self::unslash($value) : '';
    }

    /**
     * Money/price value as Woo's setters store it (fix
     * round 8, wp-woo §2): wc_format_decimal() deletes
     * every character except [0-9.-] (after replacing the
     * configured decimal separator with '.'), so "95e4"
     * stores 954, "0xF4240" stores 4240 and a (float) cast
     * judging 950000/0 was a cap bypass with a falsified
     * audit row. Live wc_format_decimal() wins (separator
     * option + locale + wc_clean exact); the fallback
     * mirrors it. Null = no digits survive (Woo stores ''
     * / reads 0). Unlike MetaCapGuard::normalizeMoneyValue
     * this does NOT convert Persian/Arabic digits: Woo
     * strips them, and judging the converted value would
     * call a stored-clear price a full price.
     */
    /** wc_format_decimal() output, or null when no digit survives. */
    private static function formattedDecimal(mixed $value): ?string
    {
        if (!is_string($value) || '' === trim($value)) {
            return null;
        }
        if (function_exists('wc_format_decimal')) {
            $formatted = (string) wc_format_decimal($value);
        } else {
            $separators = ['.'];
            if (function_exists('get_option')) {
                $separators[] = (string) get_option(
                    'woocommerce_price_decimal_sep', '.');
            }
            $locale = localeconv();
            $separators[] = (string) ($locale['decimal_point'] ?? '.');
            $separators[] = (string) ($locale['mon_decimal_point'] ?? '.');
            $text = str_replace(array_filter(array_unique($separators)),
                '.', $value);
            $formatted = (string) preg_replace(
                '/\.(?![^.]+$)|[^0-9.-]/', '',
                (string) self::clean($text));
        }
        return 1 === preg_match('/\d/', $formatted) ? $formatted : null;
    }

    public static function decimal(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return is_finite((float) $value) ? (float) $value : null;
        }
        $formatted = self::formattedDecimal($value);
        if (null === $formatted) {
            return null;
        }
        // Overflow (r9 wp-woo 4): a 400-digit string floatvals
        // to INF, which bulk judged as a cleared price while
        // Woo stored the string. decimal() never returns a
        // non-finite value; amountState() separates overflow
        // from a genuine clear (no digits) for money judges.
        $amount = floatval($formatted);
        return is_finite($amount) ? $amount : null;
    }

    /** Sentinel priceInt() value for overflow/invalid amounts. */
    public const AMOUNT_INVALID = PHP_INT_MAX;

    /**
     * Amount shape for money judges (r9): 'clear' = Woo stores
     * '' (empty / no digits survive wc_format_decimal),
     * 'finite' = a judgeable number, 'overflow' = digits whose
     * magnitude is non-finite or beyond integer toman (Woo
     * stores the absurd string — refuse, never judge as
     * clear/0), 'invalid' = bool/array/object crafted type.
     */
    public static function amountState(mixed $value): string
    {
        if (is_bool($value) || is_array($value) || is_object($value)) {
            return 'invalid';
        }
        if (is_int($value)) {
            return 'finite';
        }
        if (is_float($value)) {
            return is_finite($value) && abs($value) <= 9.0e18
                ? 'finite' : 'overflow';
        }
        $formatted = self::formattedDecimal($value);
        if (null === $formatted) {
            return 'clear';
        }
        $amount = floatval($formatted);
        return is_finite($amount) && abs($amount) <= 9.0e18
            ? 'finite' : 'overflow';
    }

    /** Audit marker for a non-judgeable amount, else null. */
    public static function amountMarker(mixed $value): ?string
    {
        $state = self::amountState($value);
        return 'overflow' === $state || 'invalid' === $state
            ? $state : null;
    }

    /**
     * Decimal price as integer toman (null = cleared).
     * Overflow/invalid amounts return ±AMOUNT_INVALID so every
     * price decision refuses them fail-closed (r9) instead of
     * judging a clear or 0 while Woo stores the raw string;
     * audit layers map the sentinel back to 'overflow'.
     */
    public static function priceInt(mixed $value): ?int
    {
        $state = self::amountState($value);
        if ('overflow' === $state || 'invalid' === $state) {
            $negative = is_string($value)
                && str_starts_with(ltrim($value), '-')
                || is_float($value) && $value < 0;
            return $negative ? -self::AMOUNT_INVALID
                : self::AMOUNT_INVALID;
        }
        $decimal = self::decimal($value);
        return null === $decimal ? null : (int) round($decimal);
    }

    /**
     * REST id-source violation (fix round 8, security
     * §3.2): Woo acts on the EFFECTIVE id — JSON body >
     * POST > GET > URL route param, absint() in
     * prepare_object_for_database — while a guard judging
     * the route id (or treating create as first-pricing)
     * judged a different object. Fail-closed ruling for
     * the seller: a body/query id that differs from the
     * route id, or any id carried by a create, is refused
     * outright; the legitimate path is update-by-route-id
     * or create-without-id. Returns the offending
     * effective id, or null when the shape is clean.
     *
     * @param array<string,mixed> $params merged REST params
     */
    public static function restIdViolation(
        array $params, bool $creating, string $route = ''
    ): ?int {
        if (!array_key_exists('id', $params)
            || null === $params['id']) {
            return null;
        }
        if (!is_scalar($params['id']) || is_bool($params['id'])) {
            // Crafted type (r9 security 3.1): Woo absint()s a
            // non-empty array/object id to 1 in
            // prepare_object_for_database, so batch-create
            // id:[9] / id:{x:1} overwrote object 1 while the
            // scalar-only guard waved it through. Any
            // non-scalar/bool id is refused outright, create
            // or update, batch or single; 1 is the effective
            // id Woo would act on.
            return 1;
        }
        $effective = self::absint($params['id']);
        if (1 === preg_match('#/(\d+)$#', $route, $m)
            && (int) $params['id'] !== (int) $m[1]) {
            return $effective; // body/query id overrides route
        }
        return $creating && $effective > 0 ? $effective : null;
    }

    /**
     * Id list as Woo grant parses product_ids:
     * array_filter(array_map('absint', (array) wp_unslash())).
     *
     * @return int[]
     */
    public static function absintList(mixed $value): array
    {
        $ids = array_map(
            [self::class, 'absint'],
            (array) self::unslash($value));
        return array_values(array_filter($ids));
    }

    /**
     * REST order id-source violation (r8 security 3.2),
     * pure: single update whose effective (body/query) id
     * differs from the route id, single create carrying
     * any id, batch create item carrying any id, and a
     * batch top-level id (Woo copies query params into
     * batch-create sub-requests, so ?id={paid} rides into
     * every create item without its own id). Negative ids
     * count: prepare absint()s them onto the real order.
     * Route matches are case-insensitive (r11 security
     * §3.1): WordPress dispatches /wc/v3/ORDERS/batch to
     * the same handler as the lowercase spelling.
     *
     * @param array<string,mixed> $params
     * @return array{order_id:int,reason:string}|null
     */
    public static function restOrderIdViolation(
        string $route, string $method, array $params
    ): ?array {
        $method = strtoupper($method);
        if (1 === preg_match('#/orders/(\d+)$#i', $route, $m)) {
            $violation = self::restIdViolation(
                $params, false, $route);
            return null === $violation ? null : [
                'order_id' => $violation,
                'reason' => 'rest_id_mismatch'];
        }
        if (1 === preg_match('#/orders/batch$#i', $route)) {
            $creates = (array) ($params['create'] ?? []);
            if ([] !== $creates && isset($params['id'])) {
                // Non-scalar top-level id rides into every
                // create item and absint()s to order 1 (r9).
                $top = self::restIdViolation($params, true);
                if (null !== $top) {
                    return ['order_id' => $top,
                        'reason' => 'rest_create_with_id'];
                }
            }
            foreach ($creates as $item) {
                if (is_array($item)) {
                    $violation = self::restIdViolation(
                        $item, true);
                    if (null !== $violation) {
                        return ['order_id' => $violation,
                            'reason' => 'rest_create_with_id'];
                    }
                }
            }
            foreach ((array) ($params['update'] ?? []) as $item) {
                // Batch-update non-scalar id absint()s to
                // object 1 in Woo (r9): refuse the type.
                if (is_array($item) && isset($item['id'])
                    && (!is_scalar($item['id'])
                        || is_bool($item['id']))) {
                    return ['order_id' => 1,
                        'reason' => 'rest_id_mismatch'];
                }
            }
            return null;
        }
        if ('POST' === $method
            && 1 === preg_match('#/orders$#i', $route)) {
            $violation = self::restIdViolation(
                $params, true);
            return null === $violation ? null : [
                'order_id' => $violation,
                'reason' => 'rest_create_with_id'];
        }
        return null;
    }
}
