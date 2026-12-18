<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PanelOnboarding;
use JaamStore\Admin\PanelSearch;
use JaamStore\Admin\PriceEditor;
use JaamStoreCore\Roles\CapabilityMatrix;
use PHPUnit\Framework\TestCase;

/**
 * Phase-3 entry GW8 (ADR-027, ledger 1.10): Panel seam split into
 * PanelOnboarding + PanelSearch (mechanical, behaviour-preserving)
 * and the VIEW_CAPABILITIES mirror lock — the degraded-mode cap
 * list must equal the CapabilityMatrix rows it mirrors, so a
 * matrix change without a mirror update turns this suite red.
 * Plus GW11: a pending price result (lazy shop tab, invisible
 * without JS) surfaces as a persisted notice outside the lazy
 * tabs, peeking at the transient without consuming it.
 */

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    // Panel.php require_once's its GW8 siblings (PanelOnboarding,
    // PanelSearch) for direct-require consumers like this suite.
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
] as $file) {
    require_once $root . $file;
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        // Parity with the FixRound2B/FixRound1C stubs (load order).
        return (int) ($GLOBALS['jaam_b_user_id'] ?? 0);
    }
}

final class Phase3EntryGw8Test extends TestCase
{
    protected function tearDown(): void
    {
        unset(
            $GLOBALS['jaam_b_user_id'],
            $GLOBALS['jaam_test_transients']['jaam_price_result_7']
        );
    }

    /* --- GW8 mirror: VIEW_CAPABILITIES == matrix rows --------- */

    public function testViewCapabilitiesMirrorCapabilityMatrixRows(): void
    {
        $matrix = CapabilityMatrix::matrix();
        $expected = ['manage_options'];
        foreach (['view_dashboard', 'bulk_prices', 'view_order_settings'] as $action) {
            self::assertArrayHasKey($action, $matrix, "matrix row $action");
            $seller = $matrix[$action]['seller'] ?? null;
            self::assertIsString($seller, "matrix row $action grants the seller a cap");
            self::assertNotSame('', $seller);
            $expected[] = $seller;
        }
        $expected = array_values(array_unique($expected));
        // Exact list, exact order: the degraded mirror may not
        // drift from the rows (extra cap = fail-open without
        // core; missing cap = seller locked out without core).
        self::assertSame($expected, Panel::VIEW_CAPABILITIES);
        // With core present the derived list is the same list.
        self::assertSame($expected, Panel::viewCapabilities());
        foreach ($expected as $cap) {
            self::assertTrue(Panel::canView([$cap]), "canView $cap");
        }
        self::assertFalse(Panel::canView(['edit_posts']));
        self::assertFalse(Panel::canView([]));
    }

    /* --- GW8 seam: wrappers delegate, bodies moved ------------- */

    public function testPanelSeamsDelegateIdentically(): void
    {
        self::assertTrue(class_exists(PanelOnboarding::class));
        self::assertTrue(class_exists(PanelSearch::class));
        $ctx = ['core_active' => true, 'brand' => false];
        self::assertSame(
            PanelOnboarding::onboardingItems($ctx),
            Panel::onboardingItems($ctx)
        );
        self::assertSame(
            PanelOnboarding::onboardingContext([]),
            Panel::onboardingContext([])
        );
        self::assertSame(
            PanelSearch::normalizeFaQuery('مي‌شود ۱۷'),
            Panel::normalizeFaQuery('مي‌شود ۱۷')
        );
        self::assertSame([], Panel::searchItems('', 'product'));
        self::assertSame(
            PanelSearch::searchItems('', 'product'),
            Panel::searchItems('', 'product')
        );
        $html = PanelOnboarding::onboardingHtml(
            Panel::onboardingItems(['core_active' => false]), false);
        self::assertStringContainsString('چک‌لیست راه‌اندازی', $html);
        self::assertSame('', PanelOnboarding::onboardingHtml([], true));
    }

    /* --- GW11: pending price result notice --------------------- */

    private function renderWithPending(bool $pending): string
    {
        return Panel::renderHtml([
            'available' => false,
            'tabs' => CoreOptions::tabs(),
            'fields' => [],
            'values' => [],
            'corrupt' => [],
            'caps' => ['manage_options'],
            'onboarding' => [],
            'price_result_pending' => $pending,
        ]);
    }

    public function testPendingPriceResultNoticeIsVisibleOutsideLazyTabs(): void
    {
        $html = $this->renderWithPending(true);
        self::assertStringContainsString('data-jaam-price-result-pending', $html);
        self::assertStringContainsString('نتیجه آخرین کار قیمت آماده است', $html);
        self::assertStringContainsString('href="#jaam-tab-shop"', $html);
        // Outside (before) the tablist, so no lazy/hidden tab can
        // hide it — visible on a plain load, with or without JS.
        self::assertLessThan(
            strpos($html, 'role="tablist"'),
            strpos($html, 'data-jaam-price-result-pending')
        );
        $without = $this->renderWithPending(false);
        self::assertStringNotContainsString('data-jaam-price-result-pending', $without);
    }

    public function testHasPendingResultPeeksWithoutConsuming(): void
    {
        $GLOBALS['jaam_b_user_id'] = 7;
        unset($GLOBALS['jaam_test_transients']['jaam_price_result_7']);
        self::assertFalse(PriceEditor::hasPendingResult());
        set_transient('jaam_price_result_7', ['kind' => 'draft_saved'], 600);
        self::assertFalse(PriceEditor::hasPendingResult(), 'draft never counts');
        set_transient('jaam_price_result_7', ['kind' => 'apply', 'ok' => true], 600);
        self::assertTrue(PriceEditor::hasPendingResult());
        self::assertTrue(PriceEditor::shouldRenderEagerly());
        // Peek, not consume: the shop-tab render stays read-once.
        self::assertSame(
            ['kind' => 'apply', 'ok' => true],
            get_transient('jaam_price_result_7')
        );
    }

    /* --- GW11 wiring: panelContext computes the flag ---------- */

    public function testPanelContextWiresPendingFlag(): void
    {
        // QA entry audit: severing `&& PriceEditor::hasPendingResult()`
        // in panelContext left the whole suite green. Lock the wiring:
        // flag = fullPage && canViewTab('shop', caps) && peek.
        $m = new ReflectionMethod(Panel::class, 'panelContext');
        $m->setAccessible(true);
        $ctx = static fn (array $caps, bool $full): array =>
            $m->invoke(null, $caps, $full);
        $GLOBALS['jaam_b_user_id'] = 7;
        set_transient('jaam_price_result_7', ['kind' => 'apply', 'ok' => true], 600);
        self::assertTrue($ctx(['manage_options'], true)['price_result_pending'],
            'full page + shop-viewable + pending result');
        self::assertTrue($ctx(['jaam_edit_prices'], true)['price_result_pending'],
            'bulk-prices cap views the shop tab');
        self::assertFalse($ctx(['manage_options'], false)['price_result_pending'],
            'lazy-tab (partial) context never sets it');
        self::assertFalse($ctx(['jaam_manage_orders'], true)['price_result_pending'],
            'orders-only caps cannot view the shop tab');
        self::assertFalse($ctx([], true)['price_result_pending'], 'no caps');
        // Peek through panelContext must not consume the transient.
        self::assertSame(['kind' => 'apply', 'ok' => true],
            get_transient('jaam_price_result_7'));
        set_transient('jaam_price_result_7', ['kind' => 'draft_saved'], 600);
        self::assertFalse($ctx(['manage_options'], true)['price_result_pending'],
            'draft_saved never counts through the wiring either');
        unset($GLOBALS['jaam_test_transients']['jaam_price_result_7']);
        self::assertFalse($ctx(['manage_options'], true)['price_result_pending'],
            'no transient, no flag');
    }
}
