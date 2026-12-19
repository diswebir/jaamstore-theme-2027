<?php
declare(strict_types=1);

/**
 * Phase-2 partials closure, agent A (code): T56 coupon cap read
 * from admin percent coupons, T37 seller category-meta
 * capability per the §7.1 matrix, T15 tab-3 enum/icon seller
 * guide, T34 orb file name, T47 dead repeater error link,
 * T61 price-draft expiry boundary. (T12 lives in
 * Phase2SearchTest, T62 in FixRound1C/FixRound2C.)
 */

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metabox\Category;
use JaamStore\Admin\Metabox\Fields;
use JaamStore\Admin\Metabox\Service;
use JaamStoreCore\Meta\MetaSaver;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Pricing\CouponCapGuard;
use JaamStoreCore\Pricing\PriceDraft;
use JaamStoreCore\Roles\CapabilityMatrix;
use JaamStoreCore\Roles\MetaCapGuard;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/AttachmentGate.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/AuditLog.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/MetaCapGuard.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/WooRequestParse.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/TrustBadgeExtractor.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/MetaRegistry.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/MetaSaver.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceMath.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/CouponCapGuard.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceDraft.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Category.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2PartialsClosureATest extends TestCase
{
    /** @param array<string,mixed> $over @return array<string,mixed> */
    private function adminCoupon(array $over = []): array
    {
        return array_merge([
            'discount_type' => 'percent', 'amount' => 20,
            'author_is_admin' => true, 'seller_stamped' => false,
            'status' => 'publish', 'expired' => false,
        ], $over);
    }

    /** @param array<string,mixed> $over @return array<string,mixed> */
    private function sellerCoupon(array $over = []): array
    {
        return array_merge([
            'discount_type' => 'percent', 'amount' => 10.0,
            'minimum_amount' => 0.0, 'free_shipping' => false,
            'expiry_days_from_creation' => 10,
            'usage_limit' => 50, 'usage_limit_per_user' => 2,
        ], $over);
    }

    // ---------- T56: cap from admin percent coupons ----------

    public function testCapDerivedFromAdminPercentCouponsOnly(): void
    {
        // Smallest admin percent wins: a 50% admin campaign
        // coupon never raises the seller ceiling above 20%.
        self::assertSame(20.0, CouponCapGuard::deriveCapPercent([
            $this->adminCoupon(['amount' => 50]),
            $this->adminCoupon(['amount' => 20]),
            $this->adminCoupon(['amount' => 35]),
        ]));
        // Seller's own percent coupon never defines the cap
        // (circular), even when an admin somehow stamped it.
        self::assertNull(CouponCapGuard::deriveCapPercent([
            $this->adminCoupon(['author_is_admin' => false]),
            $this->adminCoupon(['seller_stamped' => true]),
        ]));
        // Fixed-amount admin coupons do not define a percent cap.
        self::assertNull(CouponCapGuard::deriveCapPercent([
            $this->adminCoupon(['discount_type' => 'fixed_cart', 'amount' => 500000]),
            $this->adminCoupon(['discount_type' => 'fixed_product', 'amount' => 500000]),
        ]));
        // Draft / expired / invalid admin coupons are ignored.
        self::assertNull(CouponCapGuard::deriveCapPercent([
            $this->adminCoupon(['status' => 'draft']),
            $this->adminCoupon(['expired' => true]),
            $this->adminCoupon(['amount' => 0]),
            $this->adminCoupon(['amount' => 101]),
            $this->adminCoupon(['amount' => 'abc']),
        ]));
        // No coupons at all: fail-closed null, never a constant.
        self::assertNull(CouponCapGuard::deriveCapPercent([]));
        self::assertFalse(defined(CouponCapGuard::class . '::MAX_PERCENT'));
        // Injectable resolver seam derives the same way.
        self::assertSame(15.0, CouponCapGuard::adminCouponCapPercent(
            fn (): array => [$this->adminCoupon(['amount' => 15])]));
        self::assertNull(CouponCapGuard::adminCouponCapPercent(
            fn (): array => []));
    }

    public function testSellerCouponJudgedByDerivedCapFailClosed(): void
    {
        $cap = CouponCapGuard::deriveCapPercent([$this->adminCoupon()]);
        self::assertSame(20.0, $cap);
        self::assertTrue(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 20.0]), $cap)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 20.01]), $cap)['ok']);
        // The old fixed 30% is gone: 25% now exceeds the cap.
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 25.0]), $cap)['ok']);
        // fixed_cart bounded by the same derived percent.
        self::assertTrue(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 200.0,
             'minimum_amount' => 1000.0]), $cap)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 201.0,
             'minimum_amount' => 1000.0]), $cap)['ok']);
        // No admin percent coupon: every seller coupon rejected.
        self::assertFalse(CouponCapGuard::validateSellerCoupon(
            $this->sellerCoupon(['amount' => 1.0]), null)['ok']);
        self::assertFalse(CouponCapGuard::validateSellerCoupon($this->sellerCoupon(
            ['discount_type' => 'fixed_cart', 'amount' => 1.0,
             'minimum_amount' => 1000.0]), null)['ok']);
    }

    public function testAggregateCapUsesDerivedPercentFailClosed(): void
    {
        self::assertTrue(CouponCapGuard::validateAggregate(
            1000.0, 200.0, true, 20.0)['ok']);
        self::assertFalse(CouponCapGuard::validateAggregate(
            1000.0, 201.0, true, 20.0)['ok']);
        // No derived cap: any seller-coupon discount rejected,
        // zero discount and admin-only carts untouched.
        self::assertFalse(CouponCapGuard::validateAggregate(
            1000.0, 1.0, true, null)['ok']);
        self::assertTrue(CouponCapGuard::validateAggregate(
            1000.0, 0.0, true, null)['ok']);
        self::assertTrue(CouponCapGuard::validateAggregate(
            1000.0, 900.0, false, null)['ok']);
        self::assertFalse(CouponCapGuard::validateAggregateProspective(
            1000.0, 0.0, 250.0, true, 20.0)['ok']);
    }

    // ---------- T37: seller category meta per §7.1 matrix ----------

    public function testSellerCategoryMetaCapabilityPerMatrix(): void
    {
        $caps = CapabilityMatrix::seller_caps();
        // Matrix truth: seller edits product terms, never
        // manages/deletes them (no loosening).
        self::assertContains('edit_product_terms', $caps);
        self::assertNotContains('manage_product_terms', $caps);
        self::assertNotContains('delete_product_terms', $caps);
        // Meta-cap mapping: edit_term on product_cat resolves to
        // the cap the seller holds; other taxonomies are left to
        // WP's native mapping, delete is denied outright.
        $roles = [CapabilityMatrix::ROLE];
        self::assertSame(['edit_product_terms'], MetaCapGuard::decide(
            $roles, $caps, 'edit_term', ['taxonomy' => 'product_cat']));
        self::assertNull(MetaCapGuard::decide(
            $roles, $caps, 'edit_term', ['taxonomy' => 'post_tag']));
        self::assertSame(['do_not_allow'], MetaCapGuard::decide(
            $roles, $caps, 'delete_term', ['taxonomy' => 'product_cat']));
        // Save path: a user whose edit_term check resolves
        // through that mapping saves category meta with no
        // capability error; a user without it still cannot.
        $written = [];
        $mk = function (bool $canEditTerm) use (&$written): MetaSaver {
            return new MetaSaver([
                'verify_nonce' => static fn (string $n): bool => 'good' === $n,
                'current_user_can' => static fn (string $cap, int $id = 0): bool =>
                    'edit_term' === $cap && $canEditTerm,
                'update_term_meta' => static function (int $id, string $k, mixed $v) use (&$written): bool {
                    $written[$k] = $v;
                    return true;
                },
                'delete_term_meta' => static fn (): bool => true,
            ]);
        };
        $r = $mk(true)->saveTerm(4, ['_jaam_short_label' => 'سامسونگ'],
            ['nonce' => 'good']);
        self::assertSame([], $r['errors']);
        self::assertSame('سامسونگ', $written['_jaam_short_label']);
        $written = [];
        $r2 = $mk(false)->saveTerm(4, ['_jaam_short_label' => 'اپل'],
            ['nonce' => 'good']);
        self::assertArrayHasKey('_capability', $r2['errors']);
        self::assertSame([], $written);
    }

    // ---------- T15: tab-3 enum/icon seller guide ----------

    public function testTab3EnumAndIconGuideRendered(): void
    {
        $fields = OptionsSchema::fields();
        $mega = $fields['megamenu_groups']['item'];
        self::assertStringContainsString('خودکار:', $mega['mode']['description']);
        self::assertStringContainsString('دستی:', $mega['mode']['description']);
        self::assertStringContainsString('کارت ویژه', $mega['promo_style']['description']);
        self::assertStringContainsString('مگامنو', $mega['icon']['description']);
        $shortcutIcon = $fields['mobile_shortcuts']['item']['icon'];
        self::assertStringContainsString('دراور موبایل', $shortcutIcon['description']); // phase-4 fix round 1: hint was lying (drawer, not bottom bar)
        // The guide reaches the rendered panel UI as field hints.
        $normalized = CoreOptions::normalizeField($fields['megamenu_groups']);
        self::assertNotNull($normalized);
        $html = FieldRenderer::render($normalized, [[
            'title' => 'گوشی', 'mode' => 'auto', 'promo_style' => 'promo-phones',
        ]]);
        self::assertStringContainsString('خودکار: ستون‌ها از زیردسته‌ها', $html);
        self::assertStringContainsString('ظاهر کارت ویژه کنار ستون‌ها', $html);
        self::assertStringContainsString('آیکون کنار عنوان این گروه در مگامنو', $html);
    }

    // ---------- T34: orb file name ----------

    public function testOrbShowsFileName(): void
    {
        $preset = Category::render([
            '_jaam_short_label' => 'گوشی',
            '_jaam_cat_art' => ['preset' => 'orange.webp', 'alt' => 'گوی'],
        ]);
        self::assertStringContainsString('data-jaam-orb-filename', $preset);
        self::assertStringContainsString('نام فایل گوی:', $preset);
        self::assertStringContainsString('>orange.webp</span>', $preset);
        $empty = Category::render([]);
        self::assertStringContainsString('>بدون تصویر</span>', $empty);
    }

    // ---------- T47: dead repeater error link ----------

    public function testErrorSummaryNeverLinksUnrenderedField(): void
    {
        // Licenses template for the seller: the admin-only raw
        // badge field is not rendered, so its error is plain
        // text; the rendered repeater error still links.
        $html = Service::render('template-licenses.php', [], false, [
            '_jaam_trust_badges' => ['خطای نماد'],
            '_jaam_trust_badge_raw' => ['خطای کد خام'],
            '_jaam_terms_items' => ['خطای قالب دیگر'],
        ]);
        self::assertStringContainsString(
            'href="#jaam-field-_jaam_trust_badges"', $html);
        self::assertStringContainsString(
            'id="jaam-field-_jaam_trust_badges"', $html);
        self::assertStringNotContainsString(
            'href="#jaam-field-_jaam_trust_badge_raw"', $html);
        self::assertStringNotContainsString(
            'href="#jaam-field-_jaam_terms_items"', $html);
        self::assertStringContainsString('خطای کد خام', $html);
        // Summary seam directly: linkable list gates anchors.
        $summary = Fields::summary(
            ['_jaam_faq_sections' => ['الف'], '_jaam_terms_items' => ['ب']],
            [], ['_jaam_faq_sections']);
        self::assertStringContainsString('href="#jaam-field-_jaam_faq_sections"', $summary);
        self::assertStringNotContainsString('href="#jaam-field-_jaam_terms_items"', $summary);
    }

    // ---------- T61: draft expiry boundary ----------

    public function testPriceDraftExpiryBoundaryAndEmptyAutosave(): void
    {
        $store = null;
        $now = 1_700_000_000;
        $draft = new PriceDraft(
            static function (int $uid) use (&$store): ?array { return $store; },
            static function (int $uid, ?array $v) use (&$store): bool {
                $store = $v;
                return true;
            },
            static function () use (&$now): int { return $now; },
        );
        self::assertFalse($draft->autosave(7, []));
        self::assertNull($store);
        self::assertTrue($draft->autosave(7, [1 => ['regular_price' => 5]]));
        $now += PriceDraft::TTL; // exactly 7 days: still offered
        self::assertNotNull($draft->recover(7));
        $now += 1; // past expiry: gone and cleared
        self::assertNull($draft->recover(7));
        self::assertNull($store);
    }
}
