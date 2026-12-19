<?php
declare(strict_types=1);

// Phase-6 fix round 1, client items 1/6/7: Enqueue route
// gates (state/tray), robots for state pages, injected
// config shape, lazy/auto budget constants.

use JaamStore\Setup\ClientConfig;
use JaamStore\Setup\Enqueue;
use PHPUnit\Framework\TestCase;

require_once __DIR__
    . '/../../wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
require_once __DIR__
    . '/../../wp-content/themes/jaamstore/inc/Setup/ClientConfig.php';

final class Phase6Fix1ClientTest extends TestCase
{
    public function testStateRouteContexts(): void
    {
        foreach (['home', 'archive', 'single', 'daily',
            'categories', 'compare', 'orders'] as $context) {
            self::assertTrue(
                ClientConfig::isStateRoute('shop', $context), $context);
        }
        self::assertFalse(ClientConfig::isStateRoute('content', ''));
        self::assertFalse(ClientConfig::isStateRoute('base', ''));
    }

    public function testTrayRouteContextsExcludeCheckout(): void
    {
        foreach (['home', 'archive', 'categories', 'daily']
            as $context) {
            self::assertTrue(
                ClientConfig::isTrayRoute('shop', $context), $context);
        }
        // cart/checkout/account (orders), single, search,
        // content and compare never render the tray shell.
        foreach (['orders', 'single', 'compare', ''] as $context) {
            self::assertFalse(
                ClientConfig::isTrayRoute('orders', $context), $context);
        }
        // Production pair (fix round 3 item 4): search route
        // maps to archive context (Enqueue::detectContext)
        // yet must never render/charge the tray.
        self::assertFalse(
            ClientConfig::isTrayRoute('search', 'archive'));
        self::assertNotContains(Enqueue::TRAY_CHUNK,
            ClientConfig::autoChunks('search', 'archive'));
        self::assertContains(Enqueue::TRAY_CHUNK,
            ClientConfig::autoChunks('shop', 'archive'));
    }

    public function testBudgetConstantsHonestAndCapsUnchanged(): void
    {
        self::assertSame(
            ['assets/js/store.js'], Enqueue::AUTO_CHUNKS);
        self::assertSame(20480, Enqueue::ROUTE_JS_BUDGET['home']);
        self::assertSame(22528, Enqueue::ROUTE_JS_BUDGET['shop']);
        self::assertSame(20480, Enqueue::ROUTE_JS_BUDGET['compare']);
        self::assertSame(20480, Enqueue::ROUTE_JS_BUDGET['orders']);
        self::assertSame(17408, Enqueue::ROUTE_JS_BUDGET['content']);
        foreach (['header-search', 'megamenu', 'archive-render',
            'compare-tray', 'compare-picker'] as $chunk) {
            self::assertArrayHasKey(
                "assets/js/$chunk.js", Enqueue::LAZY_JS_BUDGETS);
        }
        // Picker left compare first load (lazy chunk).
        $scripts = Enqueue::routeScripts('compare', 'compare');
        self::assertContains('assets/js/compare.js', $scripts);
        self::assertNotContains(
            'assets/js/compare-picker.js', $scripts);
    }

    public function testRobotsShapeAndConfigKeys(): void
    {
        // No WP page functions in this harness: robots() must
        // be a no-op rather than fatal, and config carries
        // exactly the injected keys main.js reads.
        $robots = ClientConfig::robots(['index' => true]);
        self::assertIsArray($robots);
        // clientConfig() itself needs WP routing functions;
        // its injected keys are asserted on the source.
        $src = (string) file_get_contents(__DIR__
            . '/../../wp-content/themes/jaamstore/inc/Setup'
            . '/Enqueue.php')
            . (string) file_get_contents(__DIR__
            . '/../../wp-content/themes/jaamstore/inc/Setup'
            . '/ClientConfig.php');
        foreach (['restBase', 'loginUrl', 'stateRoute',
            'trayRoute', 'window.jaamConfig'] as $key) {
            self::assertStringContainsString($key, $src);
        }
    }
}
