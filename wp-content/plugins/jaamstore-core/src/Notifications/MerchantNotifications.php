<?php
declare(strict_types=1);

namespace JaamStoreCore\Notifications;

use JaamStoreCore\Orders\OrderDto;
use JaamStoreCore\Orders\OrderMeta;
use JaamStoreCore\Orders\OrderStatusRegistrar;
use JaamStoreCore\Orders\TrackingCode;
use JaamStoreCore\Roles\AuditLog;

/**
 * Sole owner of order notification (JS-P6-T29, doc 03 §8):
 * live awaiting badge, at-most-once email via atomic claim rows
 * (UNIQUE order_id/event/channel), standard-email suppression
 * for the first event only via persistent suppress:{email_id}
 * claim rows consumed on the woocommerce_email_enabled_* filters
 * (deferred-email safe), retry 1/5/15 min for definite failure,
 * unknown after the 10-minute lease with admin alert + manual
 * resend, escalation check and monthly deliverability reminder.
 * No SMS in v1; jaam_order_notification_channels is the only
 * future channel hook. Settings live only in panel tab 6.
 */
final class MerchantNotifications
{
    public const GROUP = 'jaamstore-orders';
    public const RETRY_HOOK = 'jaam_notification_retry';
    public const ESCALATION_HOOK = 'jaam_notification_escalation_check';
    public const DELIVERABILITY_HOOK = 'jaam_deliverability_reminder';
    public const LEASE_SECONDS = 600; // governing 10 minutes
    public const RETRY_DELAYS = [60, 300, 900]; // 1/5/15 minutes
    // Aliases: keys owned by Orders\OrderMeta (fix2 #19).
    public const META_FIRST_EVENT_STATE = OrderMeta::FIRST_EVENT_STATE;
    public const META_MODE = OrderMeta::MODE;

    /** Standard emails suppressed per first-event transition. */
    public const SUPPRESS_MAP = [
        // from => to => email ids whose trigger exists for the pair
        'pending' => [
            'on-hold' => ['new_order', 'customer_on_hold_order'],
            'processing' => ['new_order', 'customer_processing_order'],
            'completed' => ['new_order', 'customer_completed_order'],
        ],
        'failed' => [
            'on-hold' => ['new_order', 'customer_on_hold_order'],
            'processing' => ['new_order', 'customer_processing_order'],
            'completed' => ['new_order', 'customer_completed_order'],
        ],
        'jaam-awaiting' => [
            // No standard trigger from jaam-awaiting to on-hold /
            // processing: no suppress row (no dangling suppress).
            'on-hold' => [],
            'processing' => [],
            'completed' => ['customer_completed_order'],
        ],
        '' => [ // direct creation in a final status
            'on-hold' => ['new_order', 'customer_on_hold_order'],
            'processing' => ['new_order', 'customer_processing_order'],
            'completed' => ['new_order', 'customer_completed_order'],
        ],
    ];

    /** @var array<string,true> manual-resend bypass, this request */
    private static array $resendBypass = [];

    public static function register(): void
    {
        if (!function_exists('add_action')) {
            return;
        }
        foreach (['jaam-awaiting', 'on-hold', 'processing', 'completed']
                 as $to) {
            // Priority 5: before Woo's standard email triggers (10)
            // on the specific transition action (§8 source order).
            add_action('woocommerce_order_status_' . $to,
                [self::class, 'dispatch'], 5, 2);
        }
        add_action('woocommerce_payment_complete',
            [self::class, 'paymentComplete']);
        add_action('woocommerce_order_status_cancelled',
            [self::class, 'onCancelled'], 5, 2);
        foreach (['new_order', 'customer_on_hold_order',
                  'customer_processing_order',
                  'customer_completed_order'] as $emailId) {
            add_filter('woocommerce_email_enabled_' . $emailId,
                static fn ($enabled, $order = null, $email = null) =>
                    self::emailEnabled($emailId, $enabled, $order),
                10, 3);
        }
        add_action('woocommerce_before_resend_order_emails',
            [self::class, 'beforeResend'], 10, 2);
        add_action(self::RETRY_HOOK, [self::class, 'retry'], 10, 3);
        add_action(self::ESCALATION_HOOK, [self::class, 'escalationCheck']);
        add_action(self::DELIVERABILITY_HOOK,
            [self::class, 'deliverabilityReminder']);
        add_action('admin_menu', [self::class, 'badge'], 99);
        add_action('admin_notices', [self::class, 'adminNotices']);
        add_action('admin_post_jaam_notification_resend',
            [self::class, 'handleResend']);
        add_action('init', [self::class, 'scheduleRecurring']);
    }

    /**
     * Event decision (pure): which notification event a
     * transition is, given mode + first-event state.
     *
     * @return array{notify_event:?string,channels:list<string>,suppress:list<string>}
     */
    public static function eventFor(
        string $mode,
        string $from,
        string $to,
        string $firstEventState
    ): array {
        $none = ['notify_event' => null, 'channels' => [], 'suppress' => []];
        if ('jaam-awaiting' === $to) {
            // Publication (incl. sweep publish). Manual return to
            // awaiting reuses the same claim: no second email.
            return 'pending' === $firstEventState
                ? ['notify_event' => 'awaiting_published',
                   'channels' => ['seller_email', 'customer_email'],
                   'suppress' => []]
                : ['notify_event' => 'awaiting_published',
                   'channels' => ['seller_email', 'customer_email'],
                   'suppress' => []];
        }
        if (!in_array($to, ['on-hold', 'processing', 'completed'], true)) {
            return $none;
        }
        if ('consumed' === $firstEventState
            || 'closed' === $firstEventState) {
            return $none; // later lifecycle: standard emails stand
        }
        $suppress = self::SUPPRESS_MAP[$from][$to] ?? [];
        if ('inquiry' === $mode
            && OrderStatusRegistrar::STATUS === $from) {
            // First confirmation: customer only, seller acted.
            return ['notify_event' => 'first_confirmation',
                    'channels' => ['customer_email'],
                    'suppress' => $suppress];
        }
        if (in_array($from, ['pending', 'failed', ''], true)) {
            return ['notify_event' => 'payment_received',
                    'channels' => ['seller_email', 'customer_email'],
                    'suppress' => $suppress];
        }
        return $none;
    }

    /** woocommerce_order_status_{to} @5 dispatcher. */
    public static function dispatch($orderId, $transition = []): void
    {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (!is_object($order)) {
            return;
        }
        $mode = (string) $order->get_meta(self::META_MODE);
        if ('' === $mode) {
            return; // not a Jaam-marked order: standard flow stands
        }
        $from = is_array($transition)
            ? (string) ($transition['from'] ?? '') : '';
        $to = is_array($transition)
            ? (string) ($transition['to'] ?? $order->get_status())
            : (string) $order->get_status();
        $state = (string) $order->get_meta(self::META_FIRST_EVENT_STATE);
        if ('' === $state) {
            $state = 'pending';
        }
        $decision = self::eventFor($mode, $from, $to, $state);
        if (null === $decision['notify_event']) {
            return;
        }
        self::fire($order, $decision, $state);
    }

    public static function paymentComplete($orderId): void
    {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (!is_object($order)
            || '' === (string) $order->get_meta(self::META_MODE)) {
            return;
        }
        $state = (string) $order->get_meta(self::META_FIRST_EVENT_STATE)
            ?: 'pending';
        if ('pending' !== $state) {
            return; // status dispatcher already claimed the event
        }
        self::fire($order, [
            'notify_event' => 'payment_received',
            'channels' => ['seller_email', 'customer_email'],
            'suppress' => [],
        ], $state);
    }

    /** Cancel before first event closes it; revival gets no custom mail. */
    public static function onCancelled($orderId, $transition = []): void
    {
        if (!function_exists('wc_get_order')) {
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (!is_object($order)
            || '' === (string) $order->get_meta(self::META_MODE)) {
            return;
        }
        if ('pending' === (string) $order->get_meta(
            self::META_FIRST_EVENT_STATE)) {
            $order->update_meta_data(self::META_FIRST_EVENT_STATE, 'closed');
            $order->save_meta_data();
        }
    }

    /**
     * Consume first event, insert suppress rows, claim + send.
     * Tab-6 off switch: still consumed + suppressed (zero mail
     * from ALL Woo emails for the event), no custom claim/send.
     */
    private static function fire(
        object $order,
        array $decision,
        string $state
    ): void {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb)) {
            return;
        }
        $orderId = (int) $order->get_id();
        $event = (string) $decision['notify_event'];
        $isFirst = 'awaiting_published' !== $event;
        if ($isFirst && 'pending' === $state) {
            $order->update_meta_data(self::META_FIRST_EVENT_STATE, 'consumed');
            $order->save_meta_data();
            foreach ($decision['suppress'] as $emailId) {
                self::insertClaim($wpdb, $orderId, $event,
                    'suppress:' . $emailId, true);
            }
        }
        $settings = OrderNotificationSettings::load();
        $channels = ['email'];
        if (function_exists('apply_filters')) {
            $channels = (array) apply_filters(
                'jaam_order_notification_channels', $channels, $event, $order);
        }
        if (!in_array('email', $channels, true)) {
            return;
        }
        foreach ($decision['channels'] as $channel) {
            $enabled = 'seller_email' === $channel
                ? !empty($settings['admin_enabled'])
                : !empty($settings['customer_enabled']);
            if (!$enabled) {
                continue;
            }
            if ('customer_email' === $channel
                && '' === (string) $order->get_billing_email()) {
                continue;
            }
            if ('seller_email' === $channel
                && [] === (array) $settings['recipients']) {
                // Never silent (phase6 fix1 #17): a failed
                // claim row + order note + admin notice, so
                // the missing recipient is impossible to miss.
                if (self::insertClaim(
                    $wpdb, $orderId, $event, $channel, false)) {
                    $table = (string) $wpdb->prefix
                        . 'jaam_notification_claims';
                    $wpdb->query($wpdb->prepare(
                        "UPDATE {$table} SET status = 'failed',"
                        . ' lease_expires_at = NULL,'
                        . " last_error = 'no_recipients',"
                        . ' updated_at = %s WHERE order_id = %d'
                        . ' AND event = %s AND channel = %s',
                        gmdate('Y-m-d H:i:s'), $orderId, $event,
                        $channel));
                    $order->add_order_note(
                        'گیرنده‌ای برای اعلان فروشنده تنظیم نشده'
                        . ' است؛ ایمیل اعلان ارسال نشد.');
                }
                continue;
            }
            if (self::insertClaim($wpdb, $orderId, $event, $channel, false)) {
                self::attemptSend($wpdb, $order, $event, $channel, $settings);
            }
        }
    }

    /**
     * Atomic claim insert; true only for the winning inserter.
     * Suppress rows: lease/retry NULL, attempts 0, never retried.
     */
    public static function insertClaim(
        object $wpdb,
        int $orderId,
        string $event,
        string $channel,
        bool $suppress
    ): bool {
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $now = gmdate('Y-m-d H:i:s');
        $lease = $suppress ? null
            : gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS);
        $ok = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$table}"
            . ' (order_id, event, channel, status, attempts,'
            . ' lease_expires_at, next_retry_at, last_error,'
            . ' created_at, updated_at)'
            . " VALUES (%d, %s, %s, 'sending', 0, %s, NULL, NULL, %s, %s)",
            $orderId, $event, $channel, $lease, $now, $now
        ));
        return 1 === (int) $ok;
    }

    /** One send attempt on an owned claim row. */
    private static function attemptSend(
        object $wpdb,
        object $order,
        string $event,
        string $channel,
        array $settings
    ): void {
        $orderId = (int) $order->get_id();
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $last4 = self::last4($wpdb, $orderId);
        $data = [
            'customer_name' => trim(
                $order->get_billing_first_name() . ' '
                . $order->get_billing_last_name()),
            'amount' => OrderDto::toman((float) $order->get_total(), $order),
            // last4 only: render() reduces, and we never pass raw.
            'tracking_code' => $last4,
        ];
        $subject = OrderNotificationMailer::render(
            (string) $settings['subject'], $data);
        // Header injection: subject is single-line, CR/LF stripped.
        $subject = trim(str_replace(["\r", "\n"], ' ', $subject));
        $body = OrderNotificationMailer::render(
            (string) $settings['body'], $data);
        if ('seller_email' === $channel) {
            $items = [];
            foreach ($order->get_items() as $item) {
                $items[] = $item->get_name() . ' × ' . $item->get_quantity();
            }
            $adminUrl = function_exists('admin_url')
                ? admin_url('admin.php?page=wc-orders&action=edit&id='
                    . $orderId) : '';
            $body .= "\nموبایل مشتری: " . $order->get_billing_phone()
                . "\nاقلام: " . implode('، ', $items)
                . "\nمشاهده سفارش: " . $adminUrl;
            $recipients = (array) $settings['recipients'];
            $email = new JaamSellerEmail();
        } else {
            $body .= "\nرسید سفارش شما ثبت شد. کد پیگیری کامل فقط"
                . ' در صفحه موفقیت نمایش داده شده است؛ چهار رقم آخر: '
                . $last4
                . "\nبرای بازیابی کد با فروشگاه تماس بگیرید.";
            $recipients = [(string) $order->get_billing_email()];
            $email = new JaamCustomerEmail();
        }
        // Per-recipient sub-claims (phase6 fix1 #17, corrected
        // fix2 #16): a retry re-sends ONLY to recipients not
        // yet sent. Three claim outcomes: 'send' (we own it),
        // 'sent' (already delivered — counts as done, never
        // re-mailed), 'held' (live lease elsewhere — NOT done,
        // main claim must not turn sent). Empty recipient set
        // is a failure, never vacuous success.
        $sent = [] !== $recipients;
        foreach ($recipients as $to) {
            $to = (string) $to;
            if ('seller_email' === $channel) {
                $claim = self::claimRecipient($wpdb, $orderId, $event, $to);
                if ('sent' === $claim) {
                    continue;
                }
                if ('held' === $claim) {
                    $sent = false;
                    continue;
                }
            }
            $ok = function_exists('wp_mail')
                ? (bool) wp_mail($to, $subject, $body) : false;
            if ('seller_email' === $channel) {
                if ($ok) {
                    self::markRecipientSent($wpdb, $orderId, $event, $to);
                } else {
                    // Definite failure frees the sub-claim at
                    // once (fix2 #16): leaving it 'sending'
                    // under the 600s lease made the 60/300s
                    // retries skip it forever.
                    self::markRecipientFailed($wpdb, $orderId, $event, $to);
                }
            }
            $sent = $sent && $ok;
        }
        $attempts = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT attempts FROM {$table} WHERE order_id = %d"
            . ' AND event = %s AND channel = %s',
            $orderId, $event, $channel)) + 1;
        if ($sent) {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status = 'sent', attempts = %d,"
                . ' lease_expires_at = NULL, next_retry_at = NULL,'
                . ' updated_at = %s WHERE order_id = %d AND event = %s'
                . ' AND channel = %s',
                $attempts, gmdate('Y-m-d H:i:s'),
                $orderId, $event, $channel));
            return;
        }
        // Definite failure: retry 1/5/15, then failed + alert.
        if ($attempts <= count(self::RETRY_DELAYS)) {
            $delay = self::RETRY_DELAYS[$attempts - 1];
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status = 'sending', attempts = %d,"
                . ' lease_expires_at = %s, next_retry_at = %s,'
                . ' last_error = %s, updated_at = %s'
                . ' WHERE order_id = %d AND event = %s AND channel = %s',
                $attempts,
                gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
                gmdate('Y-m-d H:i:s', time() + $delay),
                'wp_mail_false', gmdate('Y-m-d H:i:s'),
                $orderId, $event, $channel));
            if (function_exists('as_schedule_single_action')) {
                as_schedule_single_action(time() + $delay,
                    self::RETRY_HOOK, [$orderId, $event, $channel],
                    self::GROUP);
            }
        } else {
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status = 'failed', attempts = %d,"
                . ' lease_expires_at = NULL, next_retry_at = NULL,'
                . ' last_error = %s, updated_at = %s'
                . ' WHERE order_id = %d AND event = %s AND channel = %s',
                $attempts, 'wp_mail_false', gmdate('Y-m-d H:i:s'),
                $orderId, $event, $channel));
            $order->add_order_note(
                'ارسال ایمیل اعلان پس از تلاش‌های مجدد ناموفق بود.');
        }
    }

    private static function recipientChannel(string $email): string
    {
        return 'seller_email:'
            . substr(hash('sha256', strtolower(trim($email))), 0, 16);
    }

    /**
     * Claim one recipient (phase6 fix2 #16):
     *  'send' — we own the sub-claim, mail now;
     *  'sent' — already delivered, never mail again (the old
     *           condition re-claimed sent rows because their
     *           lease is NULL);
     *  'held' — a live lease owns it, not done.
     * Takeover only from failed/unknown or an expired
     * 'sending' lease, by conditional update.
     *
     * @return 'send'|'sent'|'held'
     */
    private static function claimRecipient(
        object $wpdb,
        int $orderId,
        string $event,
        string $email
    ): string {
        $channel = self::recipientChannel($email);
        if (self::insertClaim($wpdb, $orderId, $event, $channel, false)) {
            return 'send';
        }
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $taken = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'sending',"
            . ' lease_expires_at = %s, updated_at = %s'
            . ' WHERE order_id = %d AND event = %s AND channel = %s'
            . " AND (status IN ('failed','unknown')"
            . " OR (status = 'sending'"
            . ' AND lease_expires_at IS NOT NULL'
            . ' AND lease_expires_at < %s))',
            gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
            gmdate('Y-m-d H:i:s'), $orderId, $event, $channel,
            gmdate('Y-m-d H:i:s')));
        if (1 === (int) $taken) {
            return 'send';
        }
        $status = (string) $wpdb->get_var($wpdb->prepare(
            "SELECT status FROM {$table} WHERE order_id = %d"
            . ' AND event = %s AND channel = %s',
            $orderId, $event, $channel));
        return 'sent' === $status ? 'sent' : 'held';
    }

    /** Definite wp_mail failure: sub-claim claimable at once. */
    private static function markRecipientFailed(
        object $wpdb,
        int $orderId,
        string $event,
        string $email
    ): void {
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'failed',"
            . ' lease_expires_at = NULL, last_error = %s,'
            . ' updated_at = %s'
            . ' WHERE order_id = %d AND event = %s AND channel = %s',
            'wp_mail_false', gmdate('Y-m-d H:i:s'),
            $orderId, $event, self::recipientChannel($email)));
    }

    private static function markRecipientSent(
        object $wpdb,
        int $orderId,
        string $event,
        string $email
    ): void {
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'sent',"
            . ' lease_expires_at = NULL, updated_at = %s'
            . ' WHERE order_id = %d AND event = %s AND channel = %s',
            gmdate('Y-m-d H:i:s'), $orderId, $event,
            self::recipientChannel($email)));
    }

    private static function last4(object $wpdb, int $orderId): string
    {
        $row = TrackingCode::rowForOrder($wpdb, $orderId);
        return null === $row ? '' : (string) $row['code_last4'];
    }

    /** Retry worker: never touches suppress rows. */
    public static function retry($orderId = 0, $event = '', $channel = ''): void
    {
        $channel = (string) $channel;
        if (str_starts_with($channel, 'suppress:')) {
            return;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb) || !function_exists('wc_get_order')) {
            return;
        }
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT status, lease_expires_at FROM {$table}"
            . ' WHERE order_id = %d AND event = %s AND channel = %s',
            (int) $orderId, (string) $event, $channel
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        if (!is_array($row) || 'sending' !== $row['status']) {
            return;
        }
        $order = wc_get_order((int) $orderId);
        if (is_object($order)) {
            self::attemptSend($wpdb, $order, (string) $event, $channel,
                OrderNotificationSettings::load());
        }
    }

    /**
     * Standard-email guard: consume a pending suppress row
     * atomically (sending->sent, one winner) and disable.
     * Manual admin resend bypasses for that order+email+request.
     */
    public static function emailEnabled(
        string $emailId,
        $enabled,
        $order = null
    ) {
        if (!is_object($order)
            || '' === (string) $order->get_meta(self::META_MODE)) {
            return $enabled;
        }
        $orderId = (int) $order->get_id();
        if (isset(self::$resendBypass[$orderId . ':' . $emailId])) {
            return $enabled;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb)) {
            return $enabled;
        }
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'sent', updated_at = %s"
            . " WHERE order_id = %d AND channel = %s AND status = 'sending'",
            gmdate('Y-m-d H:i:s'), $orderId, 'suppress:' . $emailId
        ));
        return 1 === (int) $updated ? false : $enabled;
    }

    public static function beforeResend($order = null, $emails = []): void
    {
        if (!is_object($order)) {
            return;
        }
        foreach ((array) $emails as $emailId) {
            self::$resendBypass[(int) $order->get_id() . ':' . $emailId] = true;
        }
    }

    /** Live awaiting count via Woo order API, no cache (T09). */
    public static function awaitingCount(?object $wpdb = null): int
    {
        if (!function_exists('wc_get_orders')) {
            return 0;
        }
        return count((array) wc_get_orders([
            'status' => [OrderStatusRegistrar::STATUS],
            'limit' => -1, 'return' => 'ids',
        ]));
    }

    /** Badge on the WooCommerce menu only, jaam_manage_orders only. */
    public static function badge(): void
    {
        if (!function_exists('current_user_can')
            || !current_user_can('jaam_manage_orders')
            || !isset($GLOBALS['menu']) || !is_array($GLOBALS['menu'])) {
            return;
        }
        $count = self::awaitingCount();
        if ($count <= 0) {
            return;
        }
        foreach ($GLOBALS['menu'] as $i => $item) {
            if (isset($item[2]) && 'woocommerce' === $item[2]) {
                $GLOBALS['menu'][$i][0] .= ' <span class="awaiting-mod">'
                    . '<span class="pending-count">' . $count
                    . '</span></span>';
                break;
            }
        }
    }

    /** Unknown/failed + reissue alerts (reissue: manage_options only). */
    public static function adminNotices(): void
    {
        if (!function_exists('current_user_can')) {
            return;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (current_user_can('jaam_manage_orders') && is_object($wpdb)) {
            $table = (string) $wpdb->prefix . 'jaam_notification_claims';
            $bad = (int) $wpdb->get_var(
                "SELECT COUNT(*) FROM {$table}"
                . " WHERE status IN ('unknown','failed')"
                . " AND channel NOT LIKE 'suppress:%'");
            if ($bad > 0) {
                echo '<div class="notice notice-warning"><p>'
                    . 'اعلان سفارش نامعلوم/ناموفق: ' . $bad
                    . ' مورد نیازمند رسیدگی و ارسال دوباره دستی است.'
                    . '</p></div>';
            }
        }
        if (current_user_can('jaam_manage_orders')) {
            $settings = OrderNotificationSettings::load();
            if (!empty($settings['admin_enabled'])
                && [] === (array) $settings['recipients']) {
                echo '<div class="notice notice-error"><p>'
                    . 'گیرنده‌ای برای ایمیل اعلان سفارش تنظیم نشده'
                    . ' است؛ فروشنده از سفارش‌های تازه باخبر'
                    . ' نمی‌شود. در تنظیمات فروشگاه، تب سفارش‌ها،'
                    . ' گیرنده اضافه کنید.'
                    . '</p></div>';
            }
        }
        if (current_user_can('manage_options')
            && function_exists('get_option')) {
            $alert = get_option('jaam_tracking_reissue_alert');
            if (is_array($alert) && !empty($alert['order_id'])) {
                echo '<div class="notice notice-warning"><p>'
                    . 'کد پیگیری سفارش ' . (int) $alert['order_id']
                    . ' دوباره صادر شده است؛ بررسی کنید.</p></div>';
            }
            $lock = get_option('jaam_login_lock_alert');
            if (is_array($lock) && !empty($lock['account'])) {
                echo '<div class="notice notice-warning"><p>'
                    . 'یک حساب به دلیل تلاش‌های ناموفق ورود قفل شده است.'
                    . '</p></div>';
            }
        }
    }

    /** Manual resend of unknown/failed claim (cap + nonce + audit). */
    public static function handleResend(): void
    {
        if (!function_exists('current_user_can')
            || !current_user_can('jaam_manage_orders')
            || !isset($_REQUEST['_wpnonce'])
            || !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_REQUEST['_wpnonce'])),
                'jaam_notification_resend')) {
            if (function_exists('wp_die')) {
                wp_die('دسترسی مجاز نیست.');
            }
            return;
        }
        $wpdb = $GLOBALS['wpdb'] ?? null;
        $orderId = (int) ($_REQUEST['order_id'] ?? 0);
        $event = sanitize_text_field(wp_unslash($_REQUEST['event'] ?? ''));
        $channel = sanitize_text_field(wp_unslash($_REQUEST['channel'] ?? ''));
        if (is_object($wpdb) && $orderId > 0
            && !str_starts_with($channel, 'suppress:')
            && function_exists('wc_get_order')) {
            $table = (string) $wpdb->prefix . 'jaam_notification_claims';
            // Conditional takeover: only unknown/failed rows.
            $taken = $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET status = 'sending',"
                . ' lease_expires_at = %s, updated_at = %s'
                . ' WHERE order_id = %d AND event = %s AND channel = %s'
                . " AND status IN ('unknown','failed')",
                gmdate('Y-m-d H:i:s', time() + self::LEASE_SECONDS),
                gmdate('Y-m-d H:i:s'), $orderId, $event, $channel));
            if (1 === (int) $taken) {
                AuditLog::record('notification_resent',
                    (int) get_current_user_id(),
                    ['notify_event' => $event, 'channel' => $channel],
                    'order', $orderId);
                $order = wc_get_order($orderId);
                if (is_object($order)) {
                    self::attemptSend($wpdb, $order, $event, $channel,
                        OrderNotificationSettings::load());
                }
            }
        }
        if (function_exists('wp_safe_redirect')) {
            wp_safe_redirect(admin_url(
                'admin.php?page=wc-orders&action=edit&id=' . $orderId));
        }
    }

    public static function scheduleRecurring(): void
    {
        if (!function_exists('as_schedule_recurring_action')
            || !function_exists('as_has_scheduled_action')) {
            return;
        }
        if (!as_has_scheduled_action(self::ESCALATION_HOOK, [], self::GROUP)) {
            as_schedule_recurring_action(time() + 900, 900,
                self::ESCALATION_HOOK, [], self::GROUP);
        }
        if (!as_has_scheduled_action(
            self::DELIVERABILITY_HOOK, [], self::GROUP)) {
            as_schedule_recurring_action(time() + 2592000, 2592000,
                self::DELIVERABILITY_HOOK, [], self::GROUP);
        }
    }

    /**
     * Escalation sweep (15 min): expired-lease sending ->
     * unknown (never suppress rows), stale suppress cleanup,
     * overdue unknown/failed escalates to admin (persistent
     * notice + email + audit, reminded every 4 working hours).
     */
    public static function escalationCheck(): void
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;
        if (!is_object($wpdb)) {
            return;
        }
        $table = (string) $wpdb->prefix . 'jaam_notification_claims';
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'unknown', updated_at = %s"
            . " WHERE status = 'sending'"
            . " AND channel NOT LIKE 'suppress:%'"
            . ' AND lease_expires_at IS NOT NULL'
            . ' AND lease_expires_at < %s'
            . ' AND (next_retry_at IS NULL OR next_retry_at < %s)',
            gmdate('Y-m-d H:i:s'), gmdate('Y-m-d H:i:s'),
            gmdate('Y-m-d H:i:s')));
        // Dangling suppress rows older than a day: consumed
        // without sending, so health reports stay clean (§8).
        $wpdb->query($wpdb->prepare(
            "UPDATE {$table} SET status = 'sent', updated_at = %s"
            . " WHERE status = 'sending'"
            . " AND channel LIKE 'suppress:%' AND created_at < %s",
            gmdate('Y-m-d H:i:s'),
            gmdate('Y-m-d H:i:s', time() - 86400)));
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT order_id, event, channel, updated_at FROM {$table}"
            . " WHERE status IN ('unknown','failed')"
            . " AND channel NOT LIKE 'suppress:%'"
            . " AND channel NOT LIKE 'seller_email:%'"
            . ' AND updated_at < %s LIMIT 50',
            gmdate('Y-m-d H:i:s', time() - 4 * 3600)
        ), defined('ARRAY_A') ? ARRAY_A : 'ARRAY_A');
        foreach ((array) $rows as $row) {
            if (!self::escalationDue(
                strtotime((string) $row['updated_at']) ?: time(), time())) {
                continue;
            }
            // Marker (phase6 fix1 #17): touch updated_at so
            // the next reminder is due after another 4
            // working hours, not every 15-minute sweep.
            $wpdb->query($wpdb->prepare(
                "UPDATE {$table} SET updated_at = %s,"
                . " last_error = 'escalated'"
                . ' WHERE order_id = %d AND event = %s'
                . ' AND channel = %s',
                gmdate('Y-m-d H:i:s'), (int) $row['order_id'],
                (string) $row['event'], (string) $row['channel']));
            AuditLog::record('notification_escalated', 0,
                ['event' => (string) $row['event'],
                 'channel' => (string) $row['channel']],
                'order', (int) $row['order_id']);
            if (function_exists('wp_mail')
                && function_exists('get_option')) {
                wp_mail((string) get_option('admin_email'),
                    'تشدید اعلان سفارش جم‌استور',
                    'اعلان سفارش ' . (int) $row['order_id']
                    . ' هنوز رسیدگی نشده است.');
            }
        }
    }

    /**
     * Working-hours deadline (Sat–Thu 09–17 Tehran): due after
     * 4 working hours, night orders by 10:00 next working day.
     * Simplified to elapsed working seconds; holidays are the
     * phase-8 calendar's concern.
     */
    public static function escalationDue(int $since, int $now): bool
    {
        return self::workingSecondsBetween($since, $now) >= 4 * 3600;
    }

    public static function workingSecondsBetween(int $from, int $to): int
    {
        if ($to <= $from) {
            return 0;
        }
        $tz = new \DateTimeZone('Asia/Tehran');
        $cursor = (new \DateTimeImmutable('@' . $from))->setTimezone($tz);
        $end = (new \DateTimeImmutable('@' . $to))->setTimezone($tz);
        // Official holidays (Tehran Y-m-d list): panel/owner
        // supplies via option or filter; empty = Fridays only.
        $holidays = function_exists('get_option')
            ? (array) get_option('jaamstore_holidays', []) : [];
        if (function_exists('apply_filters')) {
            $holidays = (array) apply_filters(
                'jaam_working_holidays', $holidays);
        }
        $seconds = 0;
        $guard = 0;
        while ($cursor < $end && $guard++ < 40) {
            $day = $cursor->setTime(0, 0);
            $weekday = (int) $cursor->format('N'); // 5=Fri
            if (5 !== $weekday
                && !in_array($cursor->format('Y-m-d'), $holidays, true)) {
                $open = $day->setTime(9, 0);
                $close = $day->setTime(17, 0);
                $start = max($cursor->getTimestamp(), $open->getTimestamp());
                $stop = min($end->getTimestamp(), $close->getTimestamp());
                if ($stop > $start) {
                    $seconds += $stop - $start;
                }
            }
            $cursor = $day->modify('+1 day');
        }
        return $seconds;
    }

    /** Monthly deliverability reminder + monitoring record (§8). */
    public static function deliverabilityReminder(): void
    {
        if (function_exists('update_option')) {
            update_option('jaam_deliverability_record', [
                'reminded_at' => time(),
                'checklist' => ['SPF', 'DKIM', 'DMARC',
                                'test_delivery', 'spam_bounce_review'],
                'status' => 'pending_owner_check',
            ], false);
        }
        if (function_exists('wp_mail') && function_exists('get_option')) {
            wp_mail((string) get_option('admin_email'),
                'یادآوری ماهانه تحویل‌پذیری ایمیل جم‌استور',
                'SPF و DKIM و DMARC را بررسی و تست تحویل به گیرنده'
                . ' اعلان را در رکورد پایش ثبت کنید.');
        }
    }
}
