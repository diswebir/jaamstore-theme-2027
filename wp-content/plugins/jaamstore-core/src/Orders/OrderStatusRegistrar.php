<?php
declare(strict_types=1);

namespace JaamStoreCore\Orders;

/**
 * Custom status «در انتظار تماس و تأیید» (phase 6 doc 03 §6):
 * full slug wc-jaam-awaiting (16 chars, inside the varchar(20)
 * status column of both HPOS and compatibility storage),
 * registered on init for compatibility lists plus wc_order_statuses
 * for HPOS lists/filters/bulk/edit. Semantics ride named Woo
 * filters only: unpaid, editable, NOT payable via order-pay
 * before seller confirmation, excluded from definite-sales
 * reports, and counted by stock reservation (§7.1).
 */
final class OrderStatusRegistrar
{
    public const STATUS = 'jaam-awaiting';
    public const FULL_SLUG = 'wc-jaam-awaiting';
    public const LABEL = 'در انتظار تماس و تأیید';

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        add_action('init', [self::class, 'registerStatus']);
        add_filter('wc_order_statuses', [self::class, 'orderStatuses']);
        add_filter('woocommerce_register_shop_order_post_statuses',
            [self::class, 'postStatuses']);
        add_filter('wc_order_is_editable', [self::class, 'isEditable'], 10, 2);
        add_filter('woocommerce_order_is_paid_statuses',
            [self::class, 'paidStatuses']);
        add_filter('woocommerce_valid_order_statuses_for_payment',
            [self::class, 'payableStatuses']);
        add_filter('woocommerce_reports_order_statuses',
            [self::class, 'reportStatuses']);
        add_filter('woocommerce_reserved_stock_order_statuses',
            [self::class, 'reservedStockStatuses']);
        // WooCommerce Analytics revenue excludes awaiting
        // (phase6 fix1 #16): reports filter alone does not
        // cover the Analytics data store.
        add_filter('woocommerce_analytics_excluded_order_statuses',
            [self::class, 'analyticsExcludedStatuses']);
    }

    /** register_post_status args (compatibility storage). */
    public static function statusArgs(): array
    {
        return [
            'label' => self::LABEL,
            'public' => false,
            'exclude_from_search' => true,
            'show_in_admin_all_list' => true,
            'show_in_admin_status_list' => true,
            'label_count' => [
                'singular' => self::LABEL . ' (%s)',
                'plural' => self::LABEL . ' (%s)',
                'domain' => 'jaamstore-core',
                'context' => 'order status',
            ],
        ];
    }

    public static function registerStatus(): void
    {
        if (function_exists('register_post_status')) {
            register_post_status(self::FULL_SLUG, self::statusArgs());
        }
    }

    /** @param array<string,string> $statuses */
    public static function orderStatuses(array $statuses): array
    {
        // Insert after pending: workflow position is explicit.
        $out = [];
        foreach ($statuses as $slug => $label) {
            $out[$slug] = $label;
            if ('wc-pending' === $slug) {
                $out[self::FULL_SLUG] = self::LABEL;
            }
        }
        if (!isset($out[self::FULL_SLUG])) {
            $out[self::FULL_SLUG] = self::LABEL;
        }
        return $out;
    }

    /** @param array<string,array<string,mixed>> $statuses */
    public static function postStatuses(array $statuses): array
    {
        $statuses[self::FULL_SLUG] = self::statusArgs();
        return $statuses;
    }

    /** Editable while awaiting seller confirmation. */
    public static function isEditable($editable, $order = null): bool
    {
        if (is_object($order) && method_exists($order, 'get_status')
            && self::STATUS === (string) $order->get_status()) {
            return true;
        }
        return (bool) $editable;
    }

    /** Unpaid: never in the paid-status list. */
    public static function paidStatuses(array $statuses): array
    {
        return array_values(array_diff(
            $statuses, [self::STATUS, self::FULL_SLUG]));
    }

    /** Not payable online before seller confirmation (§6). */
    public static function payableStatuses(array $statuses): array
    {
        return array_values(array_diff(
            $statuses, [self::STATUS, self::FULL_SLUG]));
    }

    /** Not definite sales in reports/analytics (§6/§9). */
    public static function reportStatuses(array $statuses): array
    {
        return array_values(array_diff(
            $statuses, [self::STATUS, self::FULL_SLUG, 'wc-' . self::STATUS]));
    }

    /** Analytics: awaiting is never definite revenue. */
    public static function analyticsExcludedStatuses(array $statuses): array
    {
        foreach ([self::STATUS, self::FULL_SLUG] as $slug) {
            if (!in_array($slug, $statuses, true)) {
                $statuses[] = $slug;
            }
        }
        return array_values($statuses);
    }

    /** Reservation keeps counting after publication (§7.1). */
    public static function reservedStockStatuses(array $statuses): array
    {
        if (!in_array(self::FULL_SLUG, $statuses, true)
            && !in_array(self::STATUS, $statuses, true)) {
            $statuses[] = self::FULL_SLUG;
        }
        return $statuses;
    }

    /** Customer-facing label for any status slug. */
    public static function label(string $status): string
    {
        return match (str_replace('wc-', '', $status)) {
            self::STATUS => self::LABEL,
            'pending' => 'در انتظار پرداخت',
            'on-hold' => 'تأییدشده، در انتظار پرداخت/ارسال',
            'processing' => 'در حال آماده‌سازی',
            'completed' => 'تکمیل‌شده',
            'cancelled' => 'لغوشده',
            'failed' => 'پرداخت ناموفق',
            'refunded' => 'بازپرداخت‌شده',
            'checkout-draft' => 'پیش‌نویس',
            default => $status,
        };
    }
}
