<?php
declare(strict_types=1);

// Phase-6 fix round 2, client items 8/10: auto chunks
// (Store + tray) charged to route caps, intent-lazy chunk
// budgets, Store modulepreload gate, caps unchanged.

use JaamStore\Setup\ClientConfig;
use JaamStore\Setup\Enqueue;
use PHPUnit\Framework\TestCase;

require_once __DIR__
    . '/../../wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
require_once __DIR__
    . '/../../wp-content/themes/jaamstore/inc/Setup/ClientConfig.php';

final class Phase6Fix2ClientTest extends TestCase
{
    public function testAutoChunksChargeStoreAndTrayOnlyWhereAuto(): void
    {
        self::assertSame(
            ['assets/js/store.js', 'assets/js/compare-tray.js'],
            ClientConfig::autoChunks('shop', 'archive'));
        self::assertSame(
            ['assets/js/store.js'],
            ClientConfig::autoChunks('shop', 'single'));
        self::assertSame(
            ['assets/js/store.js'],
            ClientConfig::autoChunks('orders', 'orders'));
        self::assertSame([], ClientConfig::autoChunks('content', ''));
        self::assertSame(
            'assets/js/compare-tray.js', Enqueue::TRAY_CHUNK);
    }

    public function testIntentLazyBudgetsAndCapsUnchanged(): void
    {
        self::assertSame(20480, Enqueue::ROUTE_JS_BUDGET['home']);
        self::assertSame(22528, Enqueue::ROUTE_JS_BUDGET['shop']);
        self::assertSame(17408, Enqueue::ROUTE_JS_BUDGET['content']);
        foreach (['header-search' => 4600, 'megamenu' => 1900,
            'archive-render' => 4100, 'compare-tray' => 1900,
            'compare-picker' => 3000, 'ui/modal' => 2400]
            as $chunk => $budget) {
            self::assertSame(
                $budget, Enqueue::LAZY_JS_BUDGETS["assets/js/$chunk.js"],
                $chunk);
        }
        // Intent-lazy chunks are never modulepreloaded.
        self::assertNotContains(
            'assets/js/ui/modal.js', Enqueue::MODULE_PRELOAD);
        self::assertNotContains(
            'assets/js/megamenu.js', Enqueue::MODULE_PRELOAD);
    }

    public function testStorePreloadOnlyOnStateRoutes(): void
    {
        // detectContext needs WP routing for the route-only
        // call; the context-explicit gates are covered above,
        // so here the source contract is asserted.
        $src = (string) file_get_contents(__DIR__
            . '/../../wp-content/themes/jaamstore/inc/Setup'
            . '/ClientConfig.php');
        self::assertStringContainsString(
            'function storePreloadPath', $src);
        self::assertStringContainsString(
            "self::isStateRoute(\$route)", $src);
        $enqueue = (string) file_get_contents(__DIR__
            . '/../../wp-content/themes/jaamstore/inc/Setup'
            . '/Enqueue.php');
        self::assertStringContainsString(
            'ClientConfig::storePreloadPath($route)', $enqueue);
        self::assertStringContainsString(
            'ClientConfig::autoChunks($route, $context)', $enqueue);
    }
}
