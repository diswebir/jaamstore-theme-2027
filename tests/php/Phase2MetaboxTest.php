<?php
declare(strict_types=1);

use JaamStore\Admin\Metabox\Article;
use JaamStore\Admin\Metabox\Category;
use JaamStore\Admin\Metabox\Product;
use JaamStore\Admin\Metabox\Service;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Meta\MetaSaver;
use JaamStoreCore\Meta\TrustBadgeExtractor;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';

$root = dirname(__DIR__, 2);
require_once $root . '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Meta/AttachmentGate.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Roles/AuditLog.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Meta/TrustBadgeExtractor.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Meta/MetaRegistry.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Meta/MetaSaver.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Product.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Category.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Article.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php';

/** Phase 2 builder C: meta registry/decoder/saver + metabox rendering. */
final class Phase2MetaboxTest extends TestCase
{
    // ---------- registry ----------

    public function testRegistryCoversDocs02And03Keys(): void
    {
        foreach ([
            '_jaam_short_name', '_jaam_caption', '_jaam_price_mode', '_jaam_colors',
            '_jaam_warranty', '_jaam_in_box', '_jaam_custom_specs',
            '_jaam_cat_art', '_jaam_orb_style', '_jaam_fallback_img',
            '_jaam_short_label', '_jaam_is_featured_post', '_jaam_menu_short_title',
            '_jaam_reading_time', '_jaam_enable_toc', '_jaam_faq_sections',
            '_jaam_terms_items', '_jaam_trust_badges', '_jaam_trust_badge_raw',
            '_jaam_contact_map_iframe',
        ] as $key) {
            self::assertTrue(MetaRegistry::has($key), $key);
            self::assertStringStartsWith('_jaam_', $key);
        }
        self::assertFalse(MetaRegistry::has('_jaam_undefined'));
        self::assertFalse(MetaRegistry::validate('_jaam_undefined', 'x')['ok']);
        // Canon caps 01 §3.2 spot checks.
        self::assertSame(80, MetaRegistry::definition('_jaam_short_name')['max']);
        self::assertSame(12, MetaRegistry::definition('_jaam_colors')['max_items']);
        self::assertSame(60, MetaRegistry::definition('_jaam_custom_specs')['max_items']);
        self::assertSame('auto', MetaRegistry::definition('_jaam_price_mode')['default']);
        self::assertTrue(MetaRegistry::definition('_jaam_enable_toc')['default']);
    }

    public function testGraphemeCountingVectors(): void
    {
        // Mandatory vectors from 01 §3.2.
        self::assertSame(5, MetaRegistry::graphemeLength('می‌شود')); // ZWNJ joins, not its own grapheme
        self::assertSame(1, MetaRegistry::graphemeLength("e\u{0301}")); // combining
        self::assertSame(1, MetaRegistry::graphemeLength('👨‍👩‍👧‍👦')); // family emoji
        self::assertSame(4, MetaRegistry::graphemeLength('سلام'));
    }

    public function testOverflowRejectedNotTruncated(): void
    {
        $long = str_repeat('ا', 81);
        $r = MetaRegistry::validate('_jaam_short_name', $long);
        self::assertFalse($r['ok']);
        self::assertStringContainsString('80', $r['errors'][0]);
        self::assertTrue(MetaRegistry::validate('_jaam_short_name', str_repeat('ا', 80))['ok']);
        // Item overflow and incomplete rows reject too.
        $colors = array_fill(0, 13, ['name' => 'مشکی', 'hex' => '#111111']);
        self::assertFalse(MetaRegistry::validate('_jaam_colors', $colors)['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_colors', [['name' => '', 'hex' => '#111111']])['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_colors', [['name' => 'مشکی', 'hex' => 'red']])['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_custom_specs', [['group' => '', 'key' => 'رم', 'value' => '']])['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_warranty', '<b>گارانتی</b>')['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_reading_time', 0)['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_reading_time', -3)['ok']);
        self::assertSame(5, MetaRegistry::validate('_jaam_reading_time', '۵')['value']);
    }

    public function testEmptyMeansUnsetAndDefaults(): void
    {
        self::assertNull(MetaRegistry::validate('_jaam_short_name', '  ')['value']);
        self::assertNull(MetaRegistry::validate('_jaam_price_mode', 'auto')['value']);
        self::assertSame('inquiry', MetaRegistry::validate('_jaam_price_mode', 'inquiry')['value']);
        self::assertNull(MetaRegistry::validate('_jaam_is_featured_post', '0')['value']);
        // TOC default true: false must be stored explicitly.
        self::assertSame(0, MetaRegistry::validate('_jaam_enable_toc', '0')['value']);
        self::assertFalse(MetaRegistry::decode('_jaam_enable_toc', 0)['value']);
        self::assertTrue(MetaRegistry::decode('_jaam_enable_toc', '')['value']);
    }

    public function testSpecsGroupDefaultAndDuplicateWarning(): void
    {
        $r = MetaRegistry::validate('_jaam_custom_specs', [
            ['group' => '', 'key' => 'رم', 'value' => '۸ گیگ'],
            ['group' => 'نمایشگر', 'key' => 'رم', 'value' => '۱۲ گیگ'],
        ]);
        self::assertTrue($r['ok']);
        self::assertSame('سایر مشخصات', $r['value'][0]['group']);
        self::assertNotEmpty($r['warnings']);
    }

    public function testImageAltAndFocalRules(): void
    {
        $GLOBALS['jaam_a_post_types'][3] = 'attachment';
        $GLOBALS['jaam_test_mimes'][3] = 'image/png';
        $GLOBALS['jaam_a_post_types'][7] = 'attachment';
        $GLOBALS['jaam_test_mimes'][7] = 'image/png';
        self::assertFalse(MetaRegistry::validate('_jaam_cat_art', ['id' => 7, 'alt' => ''])['ok']);
        self::assertTrue(MetaRegistry::validate('_jaam_cat_art',
            ['id' => 7, 'alt' => '', 'decorative' => '1'])['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_cat_art',
            ['id' => 7, 'alt' => 'گوی', 'focal_x' => 101])['ok']);
        self::assertTrue(MetaRegistry::validate('_jaam_cat_art',
            ['preset' => 'orange.webp', 'alt' => 'گوی نارنجی'])['ok']);
    }

    // ---------- decoder ----------

    public function testDecoderCorruptDataFallsBackWithWarning(): void
    {
        $enum = MetaRegistry::decode('_jaam_price_mode', 'bogus');
        self::assertSame('auto', $enum['value']);
        self::assertNotEmpty($enum['warnings']);

        $colors = MetaRegistry::decode('_jaam_colors', [
            ['name' => 'مشکی', 'hex' => '#111111'],
            ['name' => '', 'hex' => 'junk'],
            'garbage',
        ]);
        self::assertCount(1, $colors['value']); // healthy row survives
        self::assertNotEmpty($colors['warnings']);

        $long = MetaRegistry::decode('_jaam_short_name', str_repeat('ا', 100));
        self::assertSame(80, MetaRegistry::graphemeLength($long['value']));
        self::assertStringContainsString('100', $long['warnings'][0]);

        self::assertSame([], MetaRegistry::decode('_jaam_custom_specs', 'not-array')['value']);
        self::assertSame('default', MetaRegistry::decode('_jaam_orb_style', 'neon')['value']);
    }

    // ---------- FAQ / terms / badges / map ----------

    public function testFaqUnansweredSavedWithWarningAndCaps(): void
    {
        $r = MetaRegistry::validate('_jaam_faq_sections', [[
            'title' => 'خرید',
            'items' => [
                ['question' => 'چطور بخرم؟', 'answer' => '<p>آنلاین</p><script>alert(1)</script>'],
                ['question' => 'بدون پاسخ؟', 'answer' => ''],
            ],
        ]]);
        self::assertTrue($r['ok']);
        self::assertNotEmpty($r['warnings']);
        self::assertStringNotContainsString('script', $r['value'][0]['items'][0]['answer']);
        $many = [['title' => 'ب', 'items' => array_fill(0, 31, ['question' => 'پ', 'answer' => 'پ'])]];
        self::assertFalse(MetaRegistry::validate('_jaam_faq_sections', $many)['ok']);
    }

    public function testTrustBadgeExtractionWhitelist(): void
    {
        $good = '<a href="https://trustseal.enamad.ir/?id=1"><img src="https://trustseal.enamad.ir/logo.png" alt="اینماد"></a>';
        $out = TrustBadgeExtractor::extract($good);
        self::assertNotNull($out);
        self::assertSame('enamad', $out['provider']);
        self::assertNull(TrustBadgeExtractor::extract($good . '<script>alert(1)</script>'));
        self::assertNull(TrustBadgeExtractor::extract(
            '<a href="https://evil.example/x"><img src="https://evil.example/i.png"></a>'));
        self::assertNull(TrustBadgeExtractor::extract(
            '<a href="https://trustseal.enamad.ir/" onclick="x()"><img src="https://trustseal.enamad.ir/i.png"></a>'));
        self::assertNull(TrustBadgeExtractor::extract(
            '<a href="http://trustseal.enamad.ir/"><img src="https://trustseal.enamad.ir/i.png"></a>'));
        // Structured seller path: domain must match provider.
        $GLOBALS['jaam_a_post_types'][3] = 'attachment';
        $GLOBALS['jaam_test_mimes'][3] = 'image/png';
        $GLOBALS['jaam_a_post_types'][7] = 'attachment';
        $GLOBALS['jaam_test_mimes'][7] = 'image/png';
        self::assertTrue(MetaRegistry::validate('_jaam_trust_badges', [[
            'provider' => 'enamad', 'id' => 'abc-1',
            'url' => 'https://trustseal.enamad.ir/?id=1', 'image_id' => 3,
        ]])['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_trust_badges', [[
            'provider' => 'enamad', 'id' => 'abc',
            'url' => 'https://samandehi.ir/x', 'image_id' => 3,
        ]])['ok']);
    }

    public function testMapIframeWhitelist(): void
    {
        self::assertNotNull(TrustBadgeExtractor::mapIframeSrc(
            '<iframe src="https://www.google.com/maps/embed?pb=x" loading="lazy"></iframe>'));
        self::assertNotNull(TrustBadgeExtractor::mapIframeSrc('https://neshan.org/maps/x'));
        self::assertNotNull(TrustBadgeExtractor::mapIframeSrc('https://balad.ir/p/x'));
        self::assertNull(TrustBadgeExtractor::mapIframeSrc(
            '<iframe src="https://evil.example/map"></iframe>'));
        self::assertNull(TrustBadgeExtractor::mapIframeSrc('http://www.google.com/maps'));
    }

    // ---------- saver ----------

    /** @return array{0:MetaSaver,1:object} saver + store recorder */
    private function saver(array $caps): array
    {
        $store = new class {
            public array $written = [];
            public array $deleted = [];
        };
        $saver = new MetaSaver([
            'verify_nonce' => static fn (string $n): bool => 'good' === $n,
            'current_user_can' => static fn (string $cap, int $id = 0): bool => in_array($cap, $caps, true),
            'update_post_meta' => static function (int $id, string $k, mixed $v) use ($store): void {
                $store->written[$k] = $v;
            },
            'delete_post_meta' => static function (int $id, string $k) use ($store): void {
                $store->deleted[] = $k;
            },
            'update_term_meta' => static function (int $id, string $k, mixed $v) use ($store): void {
                $store->written[$k] = $v;
            },
            'delete_term_meta' => static function (int $id, string $k) use ($store): void {
                $store->deleted[] = $k;
            },
        ]);
        return [$saver, $store];
    }

    public function testSaverGuardsNonceCapabilityAutosaveRevision(): void
    {
        [$saver, $store] = $this->saver(['edit_post']);
        $input = ['_jaam_short_name' => 'آیفون'];
        self::assertTrue($saver->savePost(1, 'product', $input,
            ['nonce' => 'good', 'autosave' => true])['skipped']);
        self::assertTrue($saver->savePost(1, 'revision', $input,
            ['nonce' => 'good'])['skipped']);
        $badNonce = $saver->savePost(1, 'product', $input, ['nonce' => 'bad']);
        self::assertArrayHasKey('_nonce', $badNonce['errors']);
        self::assertSame([], $store->written);

        [$noCap, $store2] = $this->saver([]);
        $denied = $noCap->savePost(1, 'product', $input, ['nonce' => 'good']);
        self::assertArrayHasKey('_capability', $denied['errors']);
        self::assertSame([], $store2->written);
    }

    public function testSaverWritesValidKeepsInvalidAndIgnoresSensitive(): void
    {
        // Seller: can edit page, not manage_options.
        [$saver, $store] = $this->saver(['edit_post']);
        $result = $saver->savePost(9, 'page', [
            '_jaam_faq_sections' => [['title' => 'ب', 'items' => [
                ['question' => 'پ؟', 'answer' => 'پاسخ'],
            ]]],
            '_jaam_trust_badge_raw' => '<a href="https://trustseal.enamad.ir/"><img src="https://trustseal.enamad.ir/i.png"></a>',
            '_jaam_terms_items' => [['title' => 'بند', 'body' => 'متن']],
            '_jaam_unknown_key' => 'x',
            '_jaam_licenses_title' => str_repeat('ا', 81), // overflow: rejected, kept previous
        ], ['nonce' => 'good']);
        self::assertContains('_jaam_faq_sections', $result['saved']);
        self::assertArrayNotHasKey('_jaam_trust_badge_raw', $store->written);
        self::assertArrayNotHasKey('_jaam_terms_items', $store->written);
        self::assertArrayHasKey('_jaam_licenses_title', $result['errors']);
        self::assertGreaterThanOrEqual(3, count($result['warnings'])); // sensitive+guarded+unknown

        // Admin can save the sensitive field; empty deletes.
        [$admin, $adminStore] = $this->saver(['edit_post', 'manage_options']);
        $r = $admin->savePost(9, 'page', [
            '_jaam_contact_map_iframe' => '<iframe src="https://www.google.com/maps/embed?x=1"></iframe>',
            '_jaam_contact_hours' => '',
        ], ['nonce' => 'good']);
        self::assertSame(['src' => 'https://www.google.com/maps/embed?x=1'],
            $adminStore->written['_jaam_contact_map_iframe']);
        self::assertContains('_jaam_contact_hours', $adminStore->deleted);
        self::assertSame([], $r['errors']);
    }

    public function testSaverTermCapability(): void
    {
        [$saver, $store] = $this->saver(['edit_term']);
        $r = $saver->saveTerm(4, ['_jaam_short_label' => 'سامسونگ'], ['nonce' => 'good']);
        self::assertSame('سامسونگ', $store->written['_jaam_short_label']);
        self::assertSame([], $r['errors']);
        // Without the edit cap nothing is written (fix round 1 C).
        [$denied, $deniedStore] = $this->saver(['manage_product_terms']);
        $r2 = $denied->saveTerm(4, ['_jaam_short_label' => 'اپل'], ['nonce' => 'good']);
        self::assertArrayHasKey('_capability', $r2['errors']);
        self::assertSame([], $deniedStore->written);
    }

    // ---------- rendering / escaping ----------

    public function testProductRenderEscapesAndLabels(): void
    {
        $html = Product::render([
            '_jaam_short_name' => '"><script>alert(1)</script>',
            '_jaam_caption' => '۲۵۶ گیگ',
            '_jaam_price_mode' => 'inquiry',
            '_jaam_colors' => [['name' => 'مشکی', 'hex' => '#111111']],
            '_jaam_custom_specs' => [['group' => 'نمایشگر', 'key' => 'سایز', 'value' => '۶ اینچ']],
        ], ['_jaam_caption' => ['خطای نمونه']], ['هشدار نمونه']);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('for="jaam-field-_jaam_short_name"', $html);
        self::assertStringContainsString('aria-describedby="jaam-field-_jaam_caption-hint jaam-field-_jaam_caption-error"', $html);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('href="#jaam-field-_jaam_caption"', $html);
        self::assertStringContainsString('data-jaam-move="up"', $html);
        self::assertStringContainsString('data-jaam-move="down"', $html);
        self::assertStringContainsString('استعلام از فروشگاه', $html);
        self::assertStringContainsString('name="jaam_meta_nonce"', $html);
    }

    public function testCategoryArticleServiceRender(): void
    {
        $cat = Category::render(['_jaam_orb_style' => 'orange', '_jaam_short_label' => 'سامسونگ']);
        self::assertStringContainsString('jaam-orb--orange', $cat);
        self::assertStringContainsString('به ارث می‌رسد', $cat);

        $article = Article::render(
            ['_jaam_is_featured_post' => true, '_jaam_enable_toc' => true],
            ['title' => 'مقاله', 'other_featured_title' => 'مقاله دیگر', 'heading_count' => 1]
        );
        self::assertStringContainsString('مقاله ویژه دیگری هم هست', $article);
        self::assertStringContainsString('دست‌کم دو تیتر', $article);

        $faq = Service::render('template-faq.php', ['_jaam_faq_sections' => [[
            'title' => 'خرید', 'items' => [['question' => 'پ؟', 'answer' => 'پاسخ']],
        ]]], false);
        self::assertStringContainsString('jaam_meta[_jaam_faq_sections][0][items][0][question]', $faq);
        self::assertStringContainsString('پاک نمی‌کند', $faq);

        // Sensitive raw fields hidden from non-admin, shown to admin.
        $licensesSeller = Service::render('template-licenses.php', [], false);
        self::assertStringNotContainsString('_jaam_trust_badge_raw', $licensesSeller);
        self::assertStringContainsString('_jaam_trust_badges', $licensesSeller);
        $licensesAdmin = Service::render('template-licenses.php', [], true);
        self::assertStringContainsString('_jaam_trust_badge_raw', $licensesAdmin);

        $contact = Service::render('template-contact.php', [], true);
        self::assertStringContainsString('_jaam_contact_map_iframe', $contact);
        self::assertStringContainsString('تب ۲', $contact);

        $none = Service::render('', [], true);
        self::assertStringContainsString('قالب خدماتی انتخاب نشده', $none);
    }

    public function testWiringThroughCoreGate(): void
    {
        $root = dirname(__DIR__, 2);
        $bootstrap = (string) file_get_contents($root . '/wp-content/themes/jaamstore/inc/Bootstrap.php');
        self::assertStringContainsString(
            "register_core_dependent_service('metaboxes'", $bootstrap);
        $core = (string) file_get_contents(
            $root . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        self::assertStringContainsString('Meta\\MetaService::register()', $core);
        $metaboxes = (string) file_get_contents(
            $root . '/wp-content/themes/jaamstore/inc/Admin/Metaboxes.php');
        self::assertStringContainsString('add_meta_box', $metaboxes);
        self::assertStringNotContainsString('register_block_type', $metaboxes);
    }
}
