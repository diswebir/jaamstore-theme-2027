<?php
declare(strict_types=1);

namespace JaamStoreCore\Pricing;

use JaamStoreCore\Roles\AuditLog;
use JaamStoreCore\Roles\WooRequestParse;

/**
 * REST sale-date bounds exactly as WooCommerce writes them
 * (fix round 9, wp-woo 2+3 / QA 2).
 *
 * Woo's product + variation REST controllers write FOUR keys
 * per bound pair, local first and _gmt second so _gmt wins
 * (class-wc-rest-products-controller.php prepare_object_for_
 * database, class-wc-rest-product-variations-controller.php):
 *   date_on_sale_from     -> set_date_on_sale_from(string)
 *   date_on_sale_from_gmt -> set_date_on_sale_from(
 *       $v ? strtotime($v) : null)   // numeric = absolute
 *   date_on_sale_to / date_on_sale_to_gmt likewise.
 * isset() semantics: a null value is NOT written at all; ''
 * clears. (The only other date keys those controllers write
 * are date_created/date_created_gmt on products via
 * rest_parse_date — no sale-window effect. Variable/grouped
 * products clear both bounds and ignore the posted keys;
 * judging them anyway is fail-closed.)
 *
 * The local string goes through WC_Data::set_date_prop(),
 * whose parse diverges from a plain instant parse: only the
 * strict YYYY-MM-DDTHH:MM:SS(Z|±HH:MM) shape takes the
 * offset branch (and WP's iso8601 offset reader drops
 * the :MM minutes — see offsetSeconds); every other string is double-shifted through
 * wc_string_to_timestamp(get_gmt_from_date(gmdate(...,
 * wc_string_to_timestamp($value)))) — a space separator,
 * fractional seconds or +0330 offset that rest_parse_date
 * accepts therefore stores 3.5h earlier (Tehran) than the
 * instant it names. parseLocal() mirrors set_date_prop
 * literally, so the guard judges the stored epoch, never
 * the named instant.
 *
 * Rejection restore: form handlers truncate a restored
 * Y-m-d bound to day-start/23:59:59, expanding a persisted
 * midday window on a REJECTED save. queueExactRestore()
 * re-asserts the exact persisted epochs (and _price) on
 * late hooks after Woo's save, with shutdown as the final
 * guarantee, on product/variation/quick-edit surfaces.
 */
final class RestSaleDates
{
    /** All sale-date keys Woo REST writes (local + _gmt). */
    public const KEYS = [
        'date_on_sale_from', 'date_on_sale_from_gmt',
        'date_on_sale_to', 'date_on_sale_to_gmt',
    ];

    /** True when Woo would write at least one bound (isset). */
    public static function posted(array $params): bool
    {
        foreach (self::KEYS as $key) {
            if (isset($params[$key])) {
                return true;
            }
        }
        return false;
    }

    /**
     * Crafted-type date field name, or null. Bool/array/
     * object values are refused fail-closed: Woo's _gmt
     * strtotime(array) fatals in batch subrequests (no
     * schema validation there) and set_date_prop silently
     * keeps the old bound for non-string locals — neither
     * is a shape a seller may ride.
     */
    public static function invalidField(array $params): ?string
    {
        foreach (self::KEYS as $key) {
            if (isset($params[$key])
                && (!is_scalar($params[$key])
                    || is_bool($params[$key]))) {
                return $key;
            }
        }
        return null;
    }

    /**
     * Effective bound Woo stores: _gmt (isset) overrides
     * local (isset); neither posted keeps the persisted
     * bound. $which is 'from' or 'to'.
     */
    public static function bound(
        array $params, string $which, ?int $persisted
    ): ?int {
        $gmt = 'date_on_sale_' . $which . '_gmt';
        if (isset($params[$gmt])) {
            return self::parseGmt($params[$gmt]);
        }
        $local = 'date_on_sale_' . $which;
        if (isset($params[$local])) {
            return self::parseLocal($params[$local]);
        }
        return $persisted;
    }

    /**
     * _gmt value as Woo reads it: falsy clears; a string is
     * strtotime() under WordPress's UTC default and the
     * numeric setter stores that absolute epoch (invalid
     * string = false = cleared); a JSON number coerces to
     * its decimal string, which strtotime rejects = clear.
     */
    public static function parseGmt(mixed $value): ?int
    {
        if (!$value) {
            return null;
        }
        if (!is_string($value)) {
            $value = is_scalar($value) ? (string) $value : '';
        }
        $ts = self::strtotimeUtc($value);
        return false === $ts ? null : $ts;
    }

    /**
     * Local value as WC_Data::set_date_prop() stores it:
     * empty/'0000-00-00 00:00:00' clears, numeric is an
     * absolute UTC timestamp, the strict offset shape keeps
     * its instant, everything else double-shifts (see the
     * class docblock). An unparseable string stores the
     * epoch of 1970-01-01 00:00 site-local, exactly as
     * Woo's gmdate(false) -> get_gmt_from_date chain does.
     */
    public static function parseLocal(mixed $value): ?int
    {
        if (empty($value) || '0000-00-00 00:00:00' === $value) {
            return null;
        }
        if (is_numeric($value)) {
            return (int) $value;
        }
        if (!is_string($value)) {
            return null;
        }
        if (1 === preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})'
            . '(Z|((-|\+)\d{2}:\d{2}))$/', $value, $bits)) {
            $offset = 'Z' === $bits[7] ? 0
                : self::offsetSeconds($bits[7]);
            return (int) gmmktime(
                (int) $bits[4], (int) $bits[5], (int) $bits[6],
                (int) $bits[2], (int) $bits[3], (int) $bits[1]
            ) - $offset;
        }
        $ts = self::strtotimeUtc($value);
        $wall = gmdate('Y-m-d H:i:s', false === $ts ? 0 : $ts);
        // get_gmt_from_date(): wall time read site-local.
        $local = new \DateTimeImmutable($wall, SaleDateClock::timezone());
        return $local->getTimestamp();
    }

    /**
     * iso8601_timezone_to_offset() literal mirror for
     * ±HH:MM (E live-found): WP core reads minutes as
     * (int) substr($tz, 3, 4) — for '+03:30' that is
     * (int) ':30' = 0, so Woo stores a strict +03:30
     * bound 30 minutes LATER than the instant it names
     * (live: 13:00+03:30 stored 10:00Z, not 09:30Z).
     * Correct-math judging would wave a date_on_sale_to
     * extension of exactly those 30 minutes through.
     */
    private static function offsetSeconds(string $offset): int
    {
        $sign = str_starts_with($offset, '-') ? -1 : 1;
        $hours = (int) substr($offset, 1, 2);
        $minutes = (int) substr($offset, 3, 4) / 60;
        return (int) ($sign * 3600 * ($hours + $minutes));
    }

    /** strtotime() pinned to UTC, as WP/Woo run it. */
    private static function strtotimeUtc(string $value): int|false
    {
        $previous = date_default_timezone_get();
        date_default_timezone_set('UTC');
        try {
            return strtotime($value);
        } finally {
            date_default_timezone_set($previous);
        }
    }

    /**
     * Audit + refuse a crafted-type REST date field (r9).
     * True = invalid field present, caller returns 403.
     */
    public static function refuseInvalid(
        array $params, int $id, int $actorId, string $surface
    ): bool {
        $field = self::invalidField($params);
        if (null === $field) {
            return false;
        }
        AuditLog::recordRejectionRateLimited(
            'price_single_rejected', $actorId, [
                'product_id' => $id, 'surface' => $surface,
                'reasons' => ['sale_date_invalid_type'],
                'field' => $field,
            ], 'product', $id);
        return true;
    }

    /**
     * REST batch/single create id dispatch guard (E
     * live-found): Woo's products controller answers a
     * batch-create item carrying id:[9] with a 200
     * envelope + woocommerce_rest_product_exists error
     * item BEFORE the pre-insert filter runs, so the
     * seller refusal was neither 403 nor audited (object
     * 1 was untouched, but the contract is a clean 403).
     * rest_pre_dispatch sees the whole batch: create items
     * carrying any id, update items with a non-scalar id,
     * a top-level id riding into creates, and single
     * creates carrying an id are refused for non-admins
     * on products/coupons/variations, audited rate-limited.
     * The route match is suffix-anchored and
     * case-insensitive (r11 wp-woo §3 / security §3.1):
     * wc-analytics re-registers the v3 controllers under
     * its own namespace and WordPress matches routes with
     * @i, so neither a namespace nor a casing variant of
     * the same write may skip the refusal. Sibling bases
     * (products/categories, products/attributes, ...) do
     * not end in products/coupons/variations/batch and
     * are not matched.
     *
     * @param mixed $result @param mixed $server
     * @param mixed $request WP_REST_Request
     * @return mixed
     */
    public static function guardRestCreateIds(
        $result, $server = null, $request = null
    ) {
        if (null !== $result || !is_object($request)
            || !method_exists($request, 'get_route')
            || (function_exists('current_user_can')
                && current_user_can('manage_options'))) {
            return $result;
        }
        $route = (string) $request->get_route();
        $method = strtoupper((string) $request->get_method());
        if ('POST' !== $method || 1 !== preg_match(
                '#/(products|coupons)(/\d+/variations)?(/batch)?$#i',
                $route, $m)) {
            return $result;
        }
        $params = method_exists($request, 'get_params')
            ? (array) $request->get_params() : [];
        $violation = null;
        if (!empty($m[3])) {
            $creates = (array) ($params['create'] ?? []);
            if ([] !== $creates && isset($params['id'])) {
                $violation = WooRequestParse::restIdViolation(
                    $params, true);
            }
            foreach ($creates as $item) {
                if (null === $violation && is_array($item)) {
                    $violation = WooRequestParse::restIdViolation(
                        $item, true);
                }
            }
            foreach ((array) ($params['update'] ?? []) as $item) {
                if (null === $violation && is_array($item)
                    && isset($item['id'])
                    && (!is_scalar($item['id'])
                        || is_bool($item['id']))) {
                    $violation = 1;
                }
            }
        } else {
            $violation = WooRequestParse::restIdViolation(
                $params, true);
        }
        if (null === $violation) {
            return $result;
        }
        AuditLog::recordRejectionRateLimited(
            'price_single_rejected',
            function_exists('get_current_user_id')
                ? (int) get_current_user_id() : 0,
            ['surface' => 'rest_id_mismatch',
             'reason' => 'rest_create_with_id',
             'object_id' => $violation], 'product', 0);
        return class_exists('WP_Error')
            ? new \WP_Error('price_guard_rejected',
                'شناسه در بدنه درخواست با مسیر یکی نیست یا ساخت با شناسه موجود ممکن نیست؛ چیزی ذخیره نشد.',
                ['status' => 403,
                 'details' => ['reason' => 'rest_id_mismatch']])
            : $result;
    }

    /**
     * Restore persisted prices + exact sale bounds on a
     * variation object before Woo saves it (object setters
     * keep the exact epoch, unlike the Y-m-d form restore),
     * and queue the post-save exact re-assertion.
     *
     * @param array<string,mixed>|null $row persisted currentRow
     */
    public static function restoreVariationObject(
        object $variation, ?array $row
    ): void {
        $ts = static fn (string $key): ?int =>
            isset($row[$key]) ? (int) $row[$key] : null;
        if (method_exists($variation, 'set_date_on_sale_from')) {
            $variation->set_date_on_sale_from(
                SaleDateClock::formatDateTime($ts('sale_date_from')));
        }
        if (method_exists($variation, 'set_date_on_sale_to')) {
            $variation->set_date_on_sale_to(
                SaleDateClock::formatDateTime($ts('sale_date_to')));
        }
        foreach (['set_regular_price' => 'regular_price',
                  'set_sale_price' => 'sale_price'] as $setter => $key) {
            if (method_exists($variation, $setter)) {
                $variation->$setter(null === ($row[$key] ?? null)
                    ? '' : (string) $row[$key]);
            }
        }
        self::queueExactRestore(
            method_exists($variation, 'get_id')
                ? (int) $variation->get_id() : 0, $row);
    }

    /** @var array<int,array{from:?int,to:?int,price:?string}> */
    private static array $pendingRestore = [];
    private static bool $restoreHooks = false;

    /**
     * Queue exact persisted bounds for re-assertion after
     * Woo's form save truncates the restored Y-m-d values
     * (r9 QA 2). $row is the persisted currentRow; the
     * persisted _price is captured too because Woo syncs
     * it from the truncated window during the save.
     *
     * Grouped/variable parents are the exception (r17):
     * their _price is multi-row and derived from children,
     * owned by the unified sync queue — capturing the
     * first row and re-asserting it at flush priority 999
     * would clobber the exact validated rows the sync
     * just wrote on a price-refused form/quick save.
     * Dates still restore exact; _price is left alone
     * (price=null sentinel).
     *
     * @param array<string,mixed>|null $row
     */
    public static function queueExactRestore(int $id, ?array $row): void
    {
        if ($id <= 0 || null === $row) {
            return;
        }
        $price = null;
        if (!self::isGroupedVariableParent($id)) {
            $raw = function_exists('get_post_meta')
                ? get_post_meta($id, '_price', true) : '';
            $price = is_array($raw)
                ? (string) ($raw[0] ?? '') : (string) $raw;
        }
        self::$pendingRestore[$id] = [
            'from' => isset($row['sale_date_from'])
                ? (int) $row['sale_date_from'] : null,
            'to' => isset($row['sale_date_to'])
                ? (int) $row['sale_date_to'] : null,
            'price' => $price,
        ];
        if (!self::$restoreHooks && function_exists('add_action')) {
            self::$restoreHooks = true;
            // Late hooks after each Woo save handler
            // (product meta 10, bulk/quick 10, variation
            // save), shutdown as the final guarantee.
            foreach (['woocommerce_process_product_meta',
                      'woocommerce_product_bulk_and_quick_edit',
                      'woocommerce_product_quick_edit_save',
                      'woocommerce_save_product_variation'] as $hook) {
                add_action($hook, [self::class, 'flushExactRestore'], 999);
            }
            add_action('shutdown', [self::class, 'flushExactRestore'], 999);
        }
    }

    /**
     * Re-assert queued exact epochs. Idempotent; a product
     * deleted during the save is skipped (no orphan meta).
     * Returns the ids restored (unit seam).
     *
     * @return int[]
     */
    public static function flushExactRestore(): array
    {
        $pending = self::$pendingRestore;
        self::$pendingRestore = [];
        $done = [];
        foreach ($pending as $id => $bounds) {
            if (function_exists('get_post_status')
                && false === get_post_status($id)) {
                continue;
            }
            foreach (['_sale_price_dates_from' => $bounds['from'],
                      '_sale_price_dates_to' => $bounds['to']] as $key => $ts) {
                if (null === $ts) {
                    if (function_exists('delete_post_meta')) {
                        delete_post_meta($id, $key);
                    }
                } elseif (function_exists('update_post_meta')) {
                    update_post_meta($id, $key, (string) $ts);
                }
            }
            if (null === $bounds['price']) {
                // Grouped/variable parent: sync queue owns
                // the multi-row _price (see queue doc).
            } elseif ('' === $bounds['price']) {
                if (function_exists('delete_post_meta')) {
                    delete_post_meta($id, '_price');
                }
            } elseif (function_exists('update_post_meta')) {
                update_post_meta($id, '_price', $bounds['price']);
            }
            if (function_exists('wc_delete_product_transients')) {
                wc_delete_product_transients($id);
            }
            $done[] = $id;
        }
        return $done;
    }

    /** Persisted grouped/variable parent type proof. */
    private static function isGroupedVariableParent(
        int $id
    ): bool {
        if (function_exists('get_the_terms')) {
            $terms = get_the_terms($id, 'product_type');
            if (is_array($terms) && [] !== $terms) {
                $term = reset($terms);
                if (is_object($term) && isset($term->slug)) {
                    return in_array(
                        strtolower(trim((string) $term->slug)),
                        ['variable', 'grouped'], true);
                }
            }
        }
        if (function_exists('wc_get_product')) {
            try {
                $product = wc_get_product($id);
            } catch (\Throwable) {
                $product = null;
            }
            if (is_object($product)
                && method_exists($product, 'get_type')) {
                return in_array(
                    strtolower(trim(
                        (string) $product->get_type())),
                    ['variable', 'grouped'], true);
            }
        }
        return false;
    }

    /** Queued restore ids (unit seam / diagnostics). */
    public static function pendingRestoreIds(): array
    {
        return array_keys(self::$pendingRestore);
    }
}
