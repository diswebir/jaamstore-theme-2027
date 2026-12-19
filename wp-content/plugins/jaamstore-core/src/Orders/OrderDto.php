<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * OrderDTO / totals / timeline shaping (governing 00/04 §4) and
 * the minimal trace response (doc 03 §5: status, Jalali date,
 * amount, item summary — never the full address). Totals
 * invariant: total = subtotal - discount + (shipping ?? 0) + tax,
 * shipping_unknown exactly when shipping is null («هزینه ارسال
 * پس از تماس», never silent zero).
 */
final class OrderDto
{
    /**
     * @param list<array{product_id:?int,title:string,variation_label:?string,quantity:int,unit_price_toman:int,line_total_toman:int}> $items
     * @param array{subtotal_toman:int,discount_toman:int,shipping_toman:?int,tax_toman:int,total_toman:int} $totals
     * @param array{method_id:?string,label:?string,cost_toman:?int}|null $shipping
     * @param list<array{status:string,label:string,at:string,note:?string}> $timeline
     */
    public static function build(
        ?string $code,
        string $codeLast4,
        bool $codeAlreadyShown,
        string $status,
        array $items,
        array $totals,
        ?array $shipping,
        string $createdAtIso,
        array $timeline
    ): array {
        $shippingToman = $totals['shipping_toman'] ?? null;
        return [
            'code' => $code,
            'code_last4' => $codeLast4,
            'code_already_shown' => $codeAlreadyShown,
            'status' => $status,
            'status_label' => OrderStatusRegistrar::label($status),
            'items' => array_values($items),
            'totals' => [
                'subtotal_toman' => (int) $totals['subtotal_toman'],
                'discount_toman' => (int) $totals['discount_toman'],
                'shipping_toman' => null === $shippingToman
                    ? null : (int) $shippingToman,
                'shipping_unknown' => null === $shippingToman,
                'tax_toman' => (int) $totals['tax_toman'],
                'total_toman' => (int) $totals['total_toman'],
            ],
            'shipping' => $shipping,
            'created_at' => $createdAtIso,
            'timeline' => array_values($timeline),
        ];
    }

    /** Totals invariant check (governing §4). */
    public static function totalsInvariantHolds(array $totals): bool
    {
        $expected = (int) $totals['subtotal_toman']
            - (int) $totals['discount_toman']
            + (int) ($totals['shipping_toman'] ?? 0)
            + (int) $totals['tax_toman'];
        return $expected === (int) $totals['total_toman']
            && (null === ($totals['shipping_toman'] ?? null))
                === !empty($totals['shipping_unknown']);
    }

    /**
     * Minimal trace payload from a Woo order object. Amounts are
     * Toman integers: Woo stores the shop currency unit; when the
     * shop currency is IRT the value is already Toman, IRR is
     * divided by 10 (never guessed the other way).
     */
    public static function fromOrder(
        object $order,
        ?string $code,
        string $codeLast4,
        bool $codeAlreadyShown
    ): array {
        $items = [];
        $subtotal = 0;
        foreach ($order->get_items() as $item) {
            $qty = max(1, (int) $item->get_quantity());
            $line = self::toman((float) $item->get_total()
                + (float) $item->get_total_tax(), $order);
            $subtotal += self::toman(
                (float) $item->get_subtotal(), $order);
            $items[] = [
                'product_id' => $item->get_product_id()
                    ? (int) $item->get_product_id() : null,
                'title' => (string) $item->get_name(),
                'variation_label' => null,
                'quantity' => $qty,
                'unit_price_toman' => (int) round($line / $qty),
                'line_total_toman' => $line,
            ];
        }
        $shippingUnknown = '1' === (string) $order->get_meta(
            '_jaam_shipping_unknown');
        $shippingToman = $shippingUnknown
            ? null
            : self::toman((float) $order->get_shipping_total(), $order);
        $totals = [
            'subtotal_toman' => $subtotal,
            'discount_toman' => self::toman(
                (float) $order->get_discount_total(), $order),
            'shipping_toman' => $shippingToman,
            'tax_toman' => self::toman(
                (float) $order->get_total_tax()
                - self::itemsTax($order), $order),
            'total_toman' => self::toman(
                (float) $order->get_total(), $order),
        ];
        // Reconcile rounding to the governing invariant exactly:
        // tax absorbs the sub-Toman remainder, never the total.
        $totals['tax_toman'] = $totals['total_toman']
            - $totals['subtotal_toman'] + $totals['discount_toman']
            - (int) ($shippingToman ?? 0);
        $created = $order->get_date_created();
        $createdIso = $created
            ? gmdate('Y-m-d\TH:i:s\Z', $created->getTimestamp())
            : '';
        $status = (string) $order->get_status();
        if ('cancelled' === $status && '1' === (string) $order->get_meta(
            ReservationExpiry::META_EXPIRED_REASON)) {
            $statusLabel = 'لغوشده به دلیل عدم تأیید';
        } else {
            $statusLabel = OrderStatusRegistrar::label($status);
        }
        $dto = self::build(
            $code, $codeLast4, $codeAlreadyShown, $status, $items,
            $totals,
            $shippingUnknown
                ? ['method_id' => null,
                   'label' => 'هزینه ارسال پس از تماس',
                   'cost_toman' => null]
                : ['method_id' => null, 'label' => null,
                   'cost_toman' => $shippingToman],
            $createdIso,
            [['status' => $status, 'label' => $statusLabel,
              'at' => $createdIso, 'note' => null]]
        );
        $dto['status_label'] = $statusLabel;
        $dto['created_at_jalali'] = $created
            ? self::jalali($created->getTimestamp()) : '';
        return $dto;
    }

    private static function itemsTax(object $order): float
    {
        $tax = 0.0;
        foreach ($order->get_items() as $item) {
            $tax += (float) $item->get_total_tax();
        }
        return $tax;
    }

    public static function toman(float $amount, ?object $order = null): int
    {
        $currency = '';
        if (null !== $order && method_exists($order, 'get_currency')) {
            $currency = (string) $order->get_currency();
        } elseif (function_exists('get_woocommerce_currency')) {
            $currency = (string) get_woocommerce_currency();
        }
        if ('IRR' === $currency) {
            $amount /= 10;
        }
        return (int) round($amount);
    }

    /** Gregorian timestamp -> Jalali Y/m/d (arithmetic calendar). */
    public static function jalali(int $timestamp): string
    {
        [$gy, $gm, $gd] = array_map('intval',
            explode('-', gmdate('Y-n-j', $timestamp)));
        $gDays = [31, ($gy % 4 === 0 && ($gy % 100 !== 0
            || $gy % 400 === 0)) ? 29 : 28,
            31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
        $dayOfYear = $gd;
        for ($i = 0; $i < $gm - 1; $i++) {
            $dayOfYear += $gDays[$i];
        }
        // Days since Jalali epoch offset for the arithmetic cycle.
        $jy = $gy - 621;
        $leap = self::jalaliLeap($jy);
        $march = $leap ? 20 : 21; // Farvardin 1 in March (approx cycle)
        $dayOfYear -= self::daysBeforeMarch($gy) + $march;
        if ($dayOfYear < 0) {
            $jy--;
            $dayOfYear += self::jalaliLeap($jy) ? 366 : 365;
        }
        $jDays = [31, 31, 31, 31, 31, 31, 30, 30, 30, 30, 30,
                  self::jalaliLeap($jy) ? 30 : 29];
        $jm = 1;
        while ($jm <= 12 && $dayOfYear >= $jDays[$jm - 1]) {
            $dayOfYear -= $jDays[$jm - 1];
            $jm++;
        }
        return sprintf('%04d/%02d/%02d', $jy, $jm, $dayOfYear + 1);
    }

    private static function daysBeforeMarch(int $gy): int
    {
        $leap = ($gy % 4 === 0 && ($gy % 100 !== 0 || $gy % 400 === 0));
        return 31 + ($leap ? 29 : 28);
    }

    /** 33-year arithmetic leap cycle. */
    private static function jalaliLeap(int $jy): bool
    {
        $r = $jy % 33;
        return in_array($r, [1, 5, 9, 13, 17, 22, 26, 30], true);
    }
}
