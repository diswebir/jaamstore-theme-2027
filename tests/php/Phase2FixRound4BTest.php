<?php
declare(strict_types=1);

use JaamStore\Admin\CoreOptions;
use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metabox\Fields;
use JaamStore\Admin\Metabox\Product;
use JaamStore\Admin\Metabox\Service;
use JaamStore\Admin\NotificationsTab;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStore\Setup\PreviewDocument;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 fix round 4 (B): theme UX/merchant — group
 * aria-describedby, audible counter + maxlength, styled switch
 * markup, empty colour, Persian gallery/icon/attribute labels,
 * focal picker markup, preview identity/contact/banners,
 * seller-user guidance, notification recipient path, held
 * truncation + approve honesty, per-tab lazy view cap,
 * metabox aria de-duplication, badge preview/remove, slot
 * counter label, numbered Persian row labels.
 */

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/themes/jaamstore/inc/UI/Icons.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/NotificationsTab.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Product.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php',
    '/wp-content/themes/jaamstore/inc/Setup/PreviewDocument.php',
] as $file) {
    require_once $root . $file;
}

final class Phase2FixRound4BTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        CoreOptions::setDoubleForTests([
            'values' => static fn () => ['values' => [], 'corrupt' => []],
            'revisions' => static fn () => [],
        ]);
    }

    protected function tearDown(): void
    {
        CoreOptions::setDoubleForTests(null);
    }

    private function renderPanel(array $extra = []): string
    {
        return Panel::renderHtml(array_merge([
            'available' => true,
            'tabs' => CoreOptions::tabs(),
            'fields' => CoreOptions::fields(),
            'values' => [],
            'corrupt' => [],
            'revision_token' => 'token-1',
            'nonce' => 'nonce',
            'preview_nonce' => 'pnonce',
            'preview_url' => 'https://example.test/?jaam_preview=1',
            'site_url' => 'https://example.test/',
            'caps' => ['manage_options'],
            'revisions' => [],
            'onboarding' => Panel::onboardingItems([]),
        ], $extra));
    }

    public function testGroupFieldsCarryDescribedByOnce(): void
    {
        $image = FieldRenderer::render([
            'key' => 'hero_image', 'type' => 'image', 'label' => 'تصویر هیرو',
            'tab' => 'home', 'description' => 'از رسانه انتخاب کنید.',
        ], ['id' => 0, 'preset' => '', 'alt' => '', 'focal_x' => 25, 'focal_y' => 75]);
        // fieldset describedby (hint + error), alt described too,
        // focal inputs described by the focal hint.
        self::assertMatchesRegularExpression(
            '/<fieldset[^>]*aria-describedby="jaam-field-hero_image-hint jaam-field-hero_image-error"/',
            $image
        );
        self::assertStringContainsString('data-jaam-focal-marker', $image);
        self::assertStringContainsString('left:25%;top:75%', $image);
        self::assertStringContainsString('data-jaam-focal-axis="focal_x"', $image);
        self::assertStringContainsString('روی تصویر بزنید', $image);

        $repeater = FieldRenderer::render([
            'key' => 'links', 'type' => 'repeater', 'label' => 'لینک‌ها',
            'tab' => 'header', 'description' => 'هر ردیف یک لینک.',
            'max_items' => 5,
            'subfields' => [
                ['key' => 'label', 'type' => 'string', 'label' => 'برچسب'],
                ['key' => 'slug', 'type' => 'string', 'label' => 'نامک ویژگی',
                 'format' => 'filter_slug'],
            ],
        ], [['label' => 'الف', 'slug' => '']]);
        self::assertMatchesRegularExpression(
            '/<fieldset[^>]*aria-describedby="jaam-field-links-hint jaam-field-links-error"/',
            $repeater
        );
        // Unique subfield keys + plain label (no نامک leak).
        self::assertStringContainsString('data-jaam-field="links.label"', $repeater);
        self::assertStringContainsString('data-jaam-field="links.slug"', $repeater);
        self::assertStringNotContainsString('نامک', $repeater);
    }

    public function testCounterAudibleMaxlengthAndSwitch(): void
    {
        $text = FieldRenderer::render([
            'key' => 'brand_name', 'type' => 'string', 'label' => 'نام برند',
            'tab' => 'identity', 'max_length' => 40,
            'description' => 'کنار لوگو دیده می‌شود.',
        ], 'جم استور');
        self::assertStringContainsString('maxlength="40"', $text);
        self::assertStringContainsString('id="jaam-field-brand_name-counter"', $text);
        self::assertStringNotContainsString('aria-hidden="true"></span>', $text);
        self::assertMatchesRegularExpression(
            '/aria-describedby="[^"]*jaam-field-brand_name-counter/',
            $text
        );
        self::assertStringContainsString('۸ از ۴۰', $text);

        $bool = FieldRenderer::render([
            'key' => 'back_to_top_enabled', 'type' => 'bool',
            'label' => 'دکمه بازگشت به بالا', 'tab' => 'identity',
        ], true);
        self::assertStringContainsString(
            '<label class="jaam-switch" for="jaam-field-back_to_top_enabled">',
            $bool
        );
    }

    public function testEmptyColourAndPersianGalleryNames(): void
    {
        $color = FieldRenderer::render([
            'key' => 'background_color', 'type' => 'color',
            'label' => 'رنگ پس‌زمینه', 'tab' => 'home',
        ], '');
        self::assertStringContainsString('jaam-color-field is-empty', $color);
        self::assertStringContainsString('placeholder="پیش‌فرض (خالی)"', $color);
        self::assertStringNotContainsString('placeholder="#000000"', $color);

        $gallery = FieldRenderer::studioGalleryTemplate();
        self::assertStringContainsString('گوشی نارنجی', $gallery);
        self::assertStringNotContainsString('>orange<', $gallery);
        self::assertStringNotContainsString('>galaxy<', $gallery);
        self::assertSame('ایربادز', FieldRenderer::presetLabel('buds.webp'));
        self::assertSame('ویژگی', FieldRenderer::plainLabel('نامک ویژگی'));
    }

    public function testRadioGroupNotDuplicated(): void
    {
        $radio = FieldRenderer::render([
            'key' => 'order_mode', 'type' => 'radio', 'label' => 'حالت سفارش',
            'tab' => 'orders',
            'options' => ['inquiry' => 'استعلامی', 'online' => 'آنلاین'],
        ], 'inquiry');
        self::assertStringNotContainsString('role="radiogroup"', $radio);
        self::assertStringContainsString('<legend>حالت سفارش</legend>', $radio);
    }

    public function testPanelToastAnnouncerNoscriptAndPreviewTabs(): void
    {
        $html = $this->renderPanel();
        self::assertStringContainsString('data-jaam-toast-close', $html);
        self::assertStringContainsString('aria-label="بستن پیام"', $html);
        self::assertStringContainsString('data-jaam-announcer', $html);
        self::assertStringContainsString('<noscript>', $html);
        self::assertStringContainsString('جاوااسکریپت مرورگر باید روشن باشد', $html);
        // Preview on identity + contact too (merchant r4).
        self::assertGreaterThanOrEqual(4, substr_count($html, 'data-jaam-preview'));
        self::assertStringContainsString('لوگو، نام برند و متن‌های فوتر', $html);
        self::assertStringContainsString('موبایل مشاوره، تلفن، ایمیل', $html);
        // Seller-user guidance with steps + WP link.
        self::assertStringContainsString('کاربران ← افزودن کاربر تازه', $html);
        self::assertStringContainsString('user-new.php', $html);
        self::assertStringContainsString('ساخت کاربر تازه در وردپرس', $html);
    }

    public function testPerTabViewCap(): void
    {
        // Price-only user: shop yes, orders/identity/tools no.
        self::assertTrue(Panel::canViewTab('shop', ['jaam_edit_prices']));
        self::assertFalse(Panel::canViewTab('orders', ['jaam_edit_prices']));
        self::assertFalse(Panel::canViewTab('identity', ['jaam_edit_prices']));
        self::assertFalse(Panel::canViewTab('tools', ['jaam_edit_prices']));
        // Seller (storefront+orders): all but unknown.
        $seller = ['jaam_manage_storefront', 'jaam_edit_prices', 'jaam_manage_orders'];
        foreach (['identity', 'contact', 'header', 'home', 'shop', 'orders', 'tools'] as $tab) {
            self::assertTrue(Panel::canViewTab($tab, $seller), $tab);
        }
        self::assertFalse(Panel::canViewTab('nope', $seller));
        self::assertFalse(Panel::canViewTab('nope', ['manage_options']));
        self::assertTrue(Panel::canViewTab('orders', ['manage_options']));
    }

    public function testPreviewIdentityContactAndBanners(): void
    {
        $html = PreviewDocument::renderHtml([
            'brand_name' => 'جم استور',
            'about_text' => 'درباره ما',
            'consult_mobile' => '09120000000',
            'social_instagram' => 'https://instagram.com/jaam',
            'hero_side_banners' => [[
                'title' => 'بنر کناری', 'url' => 'https://example.test/side',
                'image' => ['id' => 0, 'preset' => 'store/orange.webp', 'alt' => ''],
            ]],
            'dual_banners' => [['title' => 'بنر دوگانه', 'url' => '', 'image' => []]],
            'brand_items' => [['name' => 'سامسونگ', 'url' => 'https://example.test/samsung', 'image' => []]],
        ], 'nonce', '');
        self::assertStringContainsString('data-preview-identity', $html);
        self::assertStringContainsString('لوگو انتخاب نشده است', $html);
        self::assertStringContainsString('درباره ما', $html);
        self::assertStringContainsString('data-preview-contact', $html);
        self::assertStringContainsString('09120000000', $html);
        self::assertStringContainsString('https://instagram.com/jaam', $html);
        // Empty contact field stated honestly.
        self::assertStringContainsString('تنظیم نشده (در سایت نشان داده نمی‌شود)', $html);
        // Banners/brands: image + destination, not name-only.
        self::assertStringContainsString('بنرهای کنار اسلایدر', $html);
        self::assertStringContainsString('store/orange.webp', $html);
        self::assertStringContainsString('https://example.test/side', $html);
        self::assertStringContainsString('تصویر این بنر انتخاب نشده است', $html);
        self::assertStringContainsString('سامسونگ', $html);
        self::assertStringContainsString('https://example.test/samsung', $html);
    }

    public function testNotificationRecipientPath(): void
    {
        $seller = NotificationsTab::html(false);
        self::assertStringContainsString('گیرنده‌های ایمیل سفارش را شما نمی‌توانید عوض کنید', $seller);
        self::assertStringContainsString('نشانی تازه را به مدیر کل بدهید', $seller);
        $admin = NotificationsTab::html(true, ['ok' => true, 'message' => 'ارسال شد.']);
        self::assertStringContainsString('برای عوض‌کردن گیرنده‌ها', $admin);
        self::assertStringContainsString('data-jaam-notifications-result', $admin);
    }

    public function testHeldTruncationAndApproveHonesty(): void
    {
        $rows = [[
            'id' => 7, 'batch_id' => 'b1', 'title' => 'گوشی تست',
            'expected_regular' => 1000, 'new_regular' => 2000,
            'percent_regular' => 100.0, 'age_seconds' => 86400, 'overdue' => true,
        ]];
        $html = PriceEditor::html(
            ['rows' => [], 'total' => 0, 'page' => 1, 'pages' => 1],
            [], null, [], true, $rows,
            ['total' => 501, 'shown' => 1, 'limit' => 500, 'truncated' => true]
        );
        self::assertStringContainsString('قیمت در انتظار تصمیم (۵۰۱ ردیف)', $html);
        self::assertStringContainsString('فقط ۱ ردیف اول از ۵۰۱ ردیف', $html);
        self::assertStringContainsString('۵۰۰ ردیف دیگر در صف هست', $html);
        // Fix round 4 E: single-row approve landed in core, so
        // the queue no longer claims batch-only approval.
        self::assertStringContainsString('قبول و رد هر ردیف جدا انجام می‌شود', $html);
        self::assertStringContainsString('value="jaam_price_held_approve"', $html);
    }

    public function testMetaboxAriaDedupBadgeAndSlotCounter(): void
    {
        $image = Fields::image('_jaam_contact_store_image', 'تصویر کارت فروشگاه', [
            'id' => 0, 'preset' => 'gear.webp', 'alt' => '', 'focal_x' => 10, 'focal_y' => 90,
        ], ['presets' => ['gear.webp'], 'errors' => ['تصویر لازم است']]);
        // describedby once on fieldset; radios/button carry none,
        // aria-invalid never on the button, gallery name Persian.
        // fieldset + alt(error) + focal x/y = 4 describedby total,
        // none repeated on button/radios/decorative.
        self::assertSame(4, substr_count($image, 'aria-describedby='));
        self::assertDoesNotMatchRegularExpression(
            '/data-jaam-media-pick[^>]*aria-(describedby|invalid)/',
            $image
        );
        self::assertDoesNotMatchRegularExpression(
            '/type="radio"[^>]*aria-(describedby|invalid)/',
            $image
        );
        self::assertStringContainsString('لوازم جانبی', $image);
        self::assertStringNotContainsString('>gear<', $image);
        self::assertStringContainsString('left:10%;top:90%', $image);
        self::assertStringContainsString('متن جایگزین تصویر', $image);

        $licenses = Service::render('template-licenses.php', [
            '_jaam_trust_badges' => [[
                'provider' => 'enamad', 'id' => '1', 'url' => '', 'image_id' => 0,
            ]],
        ], true);
        self::assertStringContainsString('data-jaam-badge-preview', $licenses);
        self::assertStringContainsString('data-jaam-badge-image-clear', $licenses);
        self::assertStringContainsString('برای نماد ۱ تصویری انتخاب نشده است', $licenses);
        self::assertStringContainsString('جای ردیف ۲ از ۶', $licenses);

        $product = Product::render(['_jaam_colors' => []]);
        self::assertStringContainsString('جای ردیف ۱ از ۱۲', $product);
        self::assertStringContainsString('هنوز رنگی ثبت نشده است', $product);
        self::assertStringContainsString('نام رنگ ۱', $product);
        self::assertStringContainsString('aria-label="انتقال رنگ ۱ به بالا"', $product);
    }

    public function testImportDiffPersianLabels(): void
    {
        CoreOptions::setDoubleForTests([
            'dry_run' => static fn () => [
                'ok' => true, 'apply_token' => 'tok',
                'diff' => [
                    'brand_name' => ['change' => 'changed', 'before' => 'الف', 'after' => 'ب'],
                    'unknown_key_xyz' => ['change' => 'added', 'before' => null, 'after' => 'ج'],
                ],
            ],
        ]);
        $result = CoreOptions::importDryRun('{}');
        self::assertTrue($result['ok']);
        $labels = array_column($result['diff'], 'label', 'field');
        self::assertArrayHasKey('brand_name', $labels);
        self::assertStringNotContainsString('brand_name', $labels['brand_name']);
        self::assertSame('تنظیم ناشناخته', $labels['unknown_key_xyz']);
    }
}
