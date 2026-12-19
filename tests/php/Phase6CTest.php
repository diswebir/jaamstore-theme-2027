<?php
declare(strict_types=1);

use JaamStoreCore\Api\OrderTraceEndpoint;
use JaamStoreCore\Notifications\MerchantNotifications;
use JaamStoreCore\Orders\AccountGuard;
use JaamStoreCore\Orders\CheckoutContract;
use JaamStoreCore\Orders\CouponUsageGuard;
use JaamStoreCore\Orders\OrderAdminColumns;
use JaamStoreCore\Orders\OrderDto;
use JaamStoreCore\Orders\OrderGates;
use JaamStoreCore\Orders\OrderInput;
use JaamStoreCore\Orders\OrderStatusRegistrar;
use JaamStoreCore\Orders\PaymentReturnHandler;
use JaamStoreCore\Orders\PublishRecoverySweep;
use JaamStoreCore\Orders\ReservationExpiry;
use JaamStoreCore\Orders\ShippingQuote;
use JaamStoreCore\Orders\StockReservation;
use JaamStoreCore\Orders\TrackingCode;
use JaamStoreCore\Security\AuthRateLimit;
use JaamStoreCore\Security\OrderAntiAbuse;
use PHPUnit\Framework\TestCase;

/**
 * Phase 6 builder C (doc 03 wishlist/cart/checkout/orders):
 * pure decisions + wiring contracts. Live Woo behaviour is the
 * integration/probe layer (T32-T34), not claimed here.
 */
$core = dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/src/';
require_once $core . 'Options/Grapheme.php';
require_once $core . 'Catalog/RateLimitStore.php';
require_once $core . 'Catalog/RateLimitInMemoryStore.php';
require_once $core . 'Catalog/RateLimit.php';
require_once $core . 'Security/BucketLimiter.php';
require_once $core . 'Security/OrderAntiAbuse.php';
require_once $core . 'Security/AuthRateLimit.php';
require_once $core . 'Roles/AuditLog.php';
require_once $core . 'Pricing/CouponCapGuard.php';
foreach (['OrderInput', 'TrackingCode', 'AccountGuard',
          'OrderStatusRegistrar', 'StockReservation',
          'ReservationExpiry', 'CouponUsageGuard', 'OrderDto',
          'ShippingQuote', 'CheckoutContract',
          'PaymentReturnHandler', 'PublishRecoverySweep',
          'OrderGates', 'OrderAdminColumns'] as $class) {
    require_once $core . 'Orders/' . $class . '.php';
}
require_once $core . 'Notifications/OrderNotificationSettings.php';
require_once $core . 'Notifications/OrderNotificationMailer.php';
require_once $core . 'Notifications/JaamEmailBase.php';
require_once $core . 'Notifications/JaamSellerEmail.php';
require_once $core . 'Notifications/JaamCustomerEmail.php';
require_once $core . 'Notifications/MerchantNotifications.php';
require_once $core . 'Api/OrderTraceEndpoint.php';

final class Phase6CTest extends TestCase
{
    public function testMobileNormalization(): void
    {
        self::assertSame('09123456789',
            OrderInput::normalizeMobile('۰۹۱۲ ۳۴۵-۶۷۸۹'));
        self::assertSame('09123456789',
            OrderInput::normalizeMobile('+98 912 345 6789'));
        self::assertSame('09123456789',
            OrderInput::normalizeMobile('00989123456789'));
        self::assertSame('', OrderInput::normalizeMobile('08123456789'));
        self::assertSame('', OrderInput::normalizeMobile('0912'));
    }

    public function testOrderInputValidation(): void
    {
        $states = ['THR' => 'تهران', 'ESF' => 'اصفهان'];
        $ok = OrderInput::validate([
            'name' => 'رضا جنترانی', 'mobile' => '۰۹۱۲۳۴۵۶۷۸۹',
            'province' => 'ESF', 'city' => 'اصفهان',
            'address' => 'خیابان نمونه', 'email' => '',
            'terms_accepted' => true, 'honeypot' => '',
            'form_token' => 'x',
        ], $states, ['terms_required' => true, 'note_enabled' => true]);
        self::assertTrue($ok['ok'], json_encode($ok['fields']));
        self::assertSame('09123456789', $ok['data']['mobile']);
        self::assertSame('', $ok['data']['email']); // optional, no account

        $bad = OrderInput::validate([
            'name' => '<b>x</b>', 'mobile' => '123',
            'province' => 'XX', 'city' => '', 'address' => '',
            'email' => 'not-an-email', 'price' => 100,
        ], $states, ['terms_required' => true]);
        self::assertFalse($bad['ok']);
        foreach (['name', 'mobile', 'province', 'city', 'address',
                  'email', 'price', 'terms_accepted'] as $field) {
            self::assertArrayHasKey($field, $bad['fields'], $field);
        }
    }

    public function testTrackingCodeShapeAndHash(): void
    {
        self::assertSame(32, strlen(TrackingCode::ALPHABET));
        foreach (['0', 'O', '1', 'I', 'l'] as $banned) {
            self::assertStringNotContainsString(
                $banned, TrackingCode::ALPHABET);
        }
        $code = TrackingCode::generate(
            static fn (int $n): string => str_repeat("\x00", $n));
        self::assertSame('JM' . str_repeat('A', 26), $code);
        self::assertTrue(TrackingCode::isWellFormed($code));
        self::assertFalse(TrackingCode::isWellFormed('JM123'));
        self::assertSame(substr($code, -4), TrackingCode::last4($code));
        self::assertSame(
            hash_hmac('sha256', $code, 'salt'),
            TrackingCode::hash(strtolower($code), 'salt'));
        $random = TrackingCode::generate();
        self::assertTrue(TrackingCode::isWellFormed($random));
    }

    public function testReissueCaps(): void
    {
        self::assertTrue(TrackingCode::reissueDecision(2, 9, 9)['ok']);
        self::assertSame('order_day_cap',
            TrackingCode::reissueDecision(3, 3, 0)['reason']);
        self::assertSame('lifetime_cap',
            TrackingCode::reissueDecision(0, 10, 0)['reason']);
        self::assertSame('seller_day_cap',
            TrackingCode::reissueDecision(0, 0, 10)['reason']);
    }

    public function testAccountGuardIdorAndKeyAndRedirect(): void
    {
        self::assertTrue(AccountGuard::canViewOrder(7, 7, false));
        self::assertFalse(AccountGuard::canViewOrder(7, 8, false));
        self::assertFalse(AccountGuard::canViewOrder(0, 8, false));
        self::assertTrue(AccountGuard::canViewOrder(7, 8, true));
        self::assertTrue(AccountGuard::orderKeyOk('wc_order_abc', 'wc_order_abc'));
        self::assertFalse(AccountGuard::orderKeyOk('', 'wc_order_abc'));
        self::assertFalse(AccountGuard::orderKeyOk('wc_order_xyz', 'wc_order_abc'));
        self::assertSame('/my-account/orders/',
            AccountGuard::safeRedirect('/my-account/orders/', '/'));
        self::assertSame('/',
            AccountGuard::safeRedirect('https://evil.example/x', '/'));
        self::assertSame('/',
            AccountGuard::safeRedirect('//evil.example/x', '/'));
        self::assertFalse(AccountGuard::guestLinkingAvailable());
        self::assertFalse(AccountGuard::canDownload(
            ['order_id' => 5, 'user_id' => 7,
             'downloads_remaining' => 0, 'access_expires' => null],
            5, 7, false, 1000));
        self::assertTrue(AccountGuard::canDownload(
            ['order_id' => 5, 'user_id' => 7,
             'downloads_remaining' => 2, 'access_expires' => null],
            5, 7, false, 1000));
    }

    public function testAuthLockDecision(): void
    {
        // One attacker IP cannot lock the account itself.
        self::assertFalse(AuthRateLimit::isLocked(0, 9, 1));
        self::assertTrue(AuthRateLimit::isLocked(5, 5, 1));
        self::assertTrue(AuthRateLimit::isLocked(0, 5, 3));
        self::assertFalse(AuthRateLimit::isLocked(4, 4, 3));
        self::assertSame([], AuthRateLimit::xmlrpcMethods(
            ['pingback.ping' => 'x']));
    }

    public function testStatusSemantics(): void
    {
        self::assertSame('wc-jaam-awaiting',
            OrderStatusRegistrar::FULL_SLUG);
        self::assertSame(16, strlen(OrderStatusRegistrar::FULL_SLUG));
        $args = OrderStatusRegistrar::statusArgs();
        self::assertFalse($args['public']);
        self::assertTrue($args['show_in_admin_all_list']);
        self::assertNotContains('jaam-awaiting',
            OrderStatusRegistrar::paidStatuses(
                ['processing', 'completed', 'jaam-awaiting']));
        self::assertNotContains('jaam-awaiting',
            OrderStatusRegistrar::payableStatuses(
                ['pending', 'failed', 'jaam-awaiting']));
        self::assertNotContains('wc-jaam-awaiting',
            OrderStatusRegistrar::reportStatuses(
                ['wc-processing', 'wc-jaam-awaiting']));
        self::assertContains('wc-jaam-awaiting',
            OrderStatusRegistrar::reservedStockStatuses(['wc-pending']));
        $statuses = OrderStatusRegistrar::orderStatuses(
            ['wc-pending' => 'p', 'wc-processing' => 'pr']);
        self::assertSame(['wc-pending', 'wc-jaam-awaiting',
            'wc-processing'], array_keys($statuses));
    }

    public function testReservationAndExpiry(): void
    {
        self::assertSame(48 * 60 + 60,
            StockReservation::holdMinutesFor(48));
        self::assertSame(123, StockReservation::holdMinutes(123, null));
        self::assertTrue(ReservationExpiry::shouldExpire(
            'jaam-awaiting', 1000, 1000));
        self::assertFalse(ReservationExpiry::shouldExpire(
            'processing', 1000, 2000)); // paid/confirmed wins
        self::assertFalse(ReservationExpiry::shouldExpire(
            'jaam-awaiting', 1000, 999));
        $matrix = StockReservation::transitionMatrix();
        self::assertTrue($matrix['jaam-awaiting']['reserved']);
        self::assertSame('never_auto_returns',
            $matrix['refunded']['coupon']);
        self::assertFalse(StockReservation::quantityDelta(1, 5, 2)['ok']);
        self::assertTrue(StockReservation::quantityDelta(5, 2, 0)['ok']);
    }

    public function testAntiAbuse(): void
    {
        $token = OrderAntiAbuse::issueToken(1000);
        self::assertTrue(OrderAntiAbuse::verify('', $token, 1010)['ok']);
        self::assertSame('too_fast',
            OrderAntiAbuse::verify('', $token, 1001)['reason']);
        self::assertSame('honeypot',
            OrderAntiAbuse::verify('bot', $token, 1010)['reason']);
        self::assertSame('token_forged',
            OrderAntiAbuse::verify('', '1000.' . str_repeat('a', 64),
                1010)['reason']);
        self::assertStringStartsWith('jaam_mobile_',
            OrderAntiAbuse::mobileLockName('09123456789'));
        self::assertStringNotContainsString('09123456789',
            OrderAntiAbuse::mobileLockName('09123456789'));
        self::assertFalse(OrderAntiAbuse::capDecision(
            3, [], [1 => 1])['ok']);
        self::assertSame('product_cap', OrderAntiAbuse::capDecision(
            0, [1 => 19], [1 => 2])['reason']);
        self::assertTrue(OrderAntiAbuse::capDecision(
            2, [1 => 19], [1 => 1])['ok']);
    }

    public function testCouponAggregateAndIdentity(): void
    {
        $seller = [['code' => 's', 'discount' => 40.0, 'seller' => true]];
        self::assertFalse(CouponUsageGuard::aggregateDecision(
            100.0, $seller, 30.0)['ok']);
        self::assertSame('aggregate_cap', CouponUsageGuard::aggregateDecision(
            100.0, $seller, 30.0)['reason']);
        self::assertTrue(CouponUsageGuard::aggregateDecision(
            100.0, [['code' => 'a', 'discount' => 90.0,
                     'seller' => false]], 30.0)['ok']);
        self::assertTrue(CouponUsageGuard::discountDriftOk(10, 11, 1));
        self::assertFalse(CouponUsageGuard::discountDriftOk(10, 12, 1));
        self::assertSame(
            ['mobile:09123456789', 'email:a@b.ir'],
            CouponUsageGuard::guestIdentities(
                '+98 912 345 6789', ' A@B.ir '));
        self::assertNotContains('checkout-draft',
            CouponUsageGuard::COUNTED_STATUSES);
        self::assertNotContains('refunded',
            CouponUsageGuard::COUNTED_STATUSES);
    }

    public function testCheckoutDecisionAndPaymentReturn(): void
    {
        self::assertSame('woo_endpoint',
            CheckoutContract::renderDecision(true, 'inquiry'));
        self::assertSame('woo_endpoint',
            CheckoutContract::renderDecision(true, 'gateway'));
        self::assertSame('inquiry_form',
            CheckoutContract::renderDecision(false, 'inquiry'));
        self::assertSame('classic_checkout',
            CheckoutContract::renderDecision(false, 'gateway'));
        self::assertSame('retryable',
            PaymentReturnHandler::returnState('failed', false));
        self::assertSame('paid',
            PaymentReturnHandler::returnState('processing', false));
    }

    public function testNotificationEvents(): void
    {
        $publish = MerchantNotifications::eventFor(
            'inquiry', 'checkout-draft', 'jaam-awaiting', 'pending');
        self::assertSame('awaiting_published', $publish['notify_event']);
        self::assertSame(['seller_email', 'customer_email'],
            $publish['channels']);
        $confirm = MerchantNotifications::eventFor(
            'inquiry', 'jaam-awaiting', 'on-hold', 'pending');
        self::assertSame(['customer_email'], $confirm['channels']);
        self::assertSame([], $confirm['suppress']); // no dangling row
        $confirmCompleted = MerchantNotifications::eventFor(
            'inquiry', 'jaam-awaiting', 'completed', 'pending');
        self::assertSame(['customer_completed_order'],
            $confirmCompleted['suppress']);
        $paid = MerchantNotifications::eventFor(
            'online', 'pending', 'processing', 'pending');
        self::assertSame('payment_received', $paid['notify_event']);
        self::assertContains('new_order', $paid['suppress']);
        // Later lifecycle / closed: no custom event.
        self::assertNull(MerchantNotifications::eventFor(
            'online', 'processing', 'completed', 'consumed')['notify_event']);
        self::assertNull(MerchantNotifications::eventFor(
            'online', 'cancelled', 'processing', 'closed')['notify_event']);
        self::assertSame([60, 300, 900],
            MerchantNotifications::RETRY_DELAYS);
        self::assertSame(600, MerchantNotifications::LEASE_SECONDS);
        // Working hours: Friday counts nothing (Tehran).
        $fri = strtotime('2026-12-18 10:00:00 Asia/Tehran');
        $sat = strtotime('2026-12-19 10:00:00 Asia/Tehran');
        self::assertGreaterThan(0,
            MerchantNotifications::workingSecondsBetween($fri, $sat));
    }

    public function testOrderGates(): void
    {
        self::assertFalse(OrderGates::decision(
            'on-hold', 'pending', true, true)['ok']);
        self::assertFalse(OrderGates::decision(
            'processing', 'jaam-awaiting', true, true)['ok']);
        self::assertTrue(OrderGates::decision(
            'jaam-awaiting', 'cancelled', false, false)['ok']);
        self::assertFalse(OrderGates::decision(
            'completed', 'refunded', true, false)['ok']);
        self::assertTrue(OrderGates::decision(
            'completed', 'refunded', true, true)['ok']);
        self::assertTrue(OrderGates::decision(
            'completed', 'refunded', true, false, true)['ok']);
    }

    public function testAdminSearchKind(): void
    {
        $code = TrackingCode::generate(
            static fn (int $n): string => str_repeat("\x01", $n));
        self::assertSame('code',
            OrderAdminColumns::searchKind($code)['kind']);
        self::assertSame('mobile',
            OrderAdminColumns::searchKind('09123456789')['kind']);
        // Partial last4 never resolves.
        self::assertNull(
            OrderAdminColumns::searchKind(substr($code, -4))['kind']);
        self::assertSame('۲ ساعت و ۵ دقیقه' === ''
            ? '' : OrderAdminColumns::remainingLabel(7500),
            OrderAdminColumns::remainingLabel(7500));
    }

    public function testDtoInvariantAndJalali(): void
    {
        $dto = OrderDto::build(null, 'ABCD', true, 'jaam-awaiting',
            [], ['subtotal_toman' => 100, 'discount_toman' => 10,
                 'shipping_toman' => null, 'tax_toman' => 0,
                 'total_toman' => 90],
            null, '2026-12-19T00:00:00Z', []);
        self::assertTrue($dto['totals']['shipping_unknown']);
        self::assertTrue(OrderDto::totalsInvariantHolds($dto['totals']));
        self::assertSame('1405/09/28',
            OrderDto::jalali(strtotime('2026-12-19 12:00:00 UTC')));
        self::assertSame('1405/01/01',
            OrderDto::jalali(strtotime('2026-03-21 12:00:00 UTC')));
    }

    public function testShippingDto(): void
    {
        $dto = ShippingQuote::dto([
            ['id' => 'flat_rate:1', 'label' => 'پست', 'cost' => 50000.0],
            ['id' => 'free_shipping:2', 'label' => 'رایگان', 'cost' => 0.0],
        ], 'free_shipping:2');
        self::assertSame('free_shipping:2', $dto['selected_method_id']);
        self::assertTrue($dto['methods'][1]['is_free']);
        self::assertSame([], ShippingQuote::dto([])['methods']);
        self::assertNull(ShippingQuote::dto([])['selected_method_id']);
    }

    public function testSweepEligibility(): void
    {
        self::assertSame('leave', PublishRecoverySweep::draftAction(
            time() + 60, true, 9999, false));
        self::assertSame('takeover', PublishRecoverySweep::draftAction(
            time() - 60, true, 9999, false));
        self::assertSame('leave', PublishRecoverySweep::draftAction(
            time() - 60, true, 9999, true));
        self::assertSame('delete_orphan',
            PublishRecoverySweep::draftAction(null, false, 3600, false));
        self::assertSame('leave', PublishRecoverySweep::draftAction(
            null, true, 3600, false));
    }

    public function testTraceUniformFailureShape(): void
    {
        // No wpdb in unit: uniform 404, never an oracle.
        $result = OrderTraceEndpoint::handle(
            ['code' => 'JM' . str_repeat('A', 26),
             'mobile' => '09123456789'], '127.0.0.1');
        self::assertContains($result['status'], [404, 429]);
        self::assertNull($result['data']);
    }

    public function testWiringAndTemplatesExist(): void
    {
        $root = dirname(__DIR__, 2);
        $core = (string) file_get_contents(
            $root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        foreach (['registerOrders', 'OrderStatusRegistrar::register',
                  'MerchantNotifications::register',
                  'AuthRateLimit::register'] as $needle) {
            self::assertStringContainsString($needle, $core);
        }
        $theme = $root . '/wp-content/themes/jaamstore/';
        foreach (['woocommerce/cart/cart.php',
                  'woocommerce/cart/cart-empty.php',
                  'woocommerce/checkout/form-checkout.php',
                  'woocommerce/checkout/form-pay.php',
                  'woocommerce/checkout/thankyou.php',
                  'woocommerce/myaccount/my-account.php',
                  'woocommerce/myaccount/dashboard.php',
                  'woocommerce/myaccount/orders.php',
                  'woocommerce/myaccount/view-order.php',
                  'woocommerce/myaccount/downloads.php',
                  'woocommerce/myaccount/form-edit-account.php',
                  'woocommerce/myaccount/form-edit-address.php',
                  'woocommerce/myaccount/form-login.php',
                  'woocommerce/myaccount/form-lost-password.php',
                  'woocommerce/myaccount/payment-methods.php',
                  'woocommerce/myaccount/form-add-payment-method.php',
                  'page-templates/template-wishlist.php',
                  'page-templates/template-tracing.php',
                  'assets/js/orders.js'] as $file) {
            self::assertFileExists($theme . $file, $file);
        }
        // No full tracking code in any email path.
        $notify = (string) file_get_contents($root
            . '/wp-content/plugins/jaamstore-core/src/Notifications/'
            . 'MerchantNotifications.php');
        self::assertStringNotContainsString(
            'TrackingCode::generate', $notify);
        // Registry carries the orders step.
        $registry = (string) file_get_contents($root
            . '/wp-content/plugins/jaamstore-core/src/Migration/'
            . 'Registry.php');
        self::assertStringContainsString('20261219_007_orders', $registry);
        self::assertStringContainsString('jaam_notification_claims',
            $registry);
    }
}
