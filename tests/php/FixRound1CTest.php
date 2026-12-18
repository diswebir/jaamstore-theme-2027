<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 1, agent C (metaboxes/enqueue/notifications UX):
 * conditional enqueue by post type/taxonomy, admin CSS on metabox
 * screens, media picker + studio gallery markup, FAQ add-question,
 * error-summary link targets, aria-hidden previews, T43 heading
 * accordion, notification confirm landing + onboarding flag +
 * wp_unslash. Seller term capability is covered in
 * Phase2MetaboxTest::testSaverTermCapability.
 */

use JaamStore\Admin\Metabox\Article;
use JaamStore\Admin\Metabox\Category;
use JaamStore\Admin\Metabox\Product;
use JaamStore\Admin\Metabox\Service;
use JaamStore\Admin\Metaboxes;
use JaamStore\Admin\NotificationsTab;
use JaamStore\Setup\Enqueue;
use JaamStoreCore\Notifications\NotificationHooks;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';

$root = dirname(__DIR__, 2);
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Product.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Category.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Article.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/Metaboxes.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Admin/NotificationsTab.php';
require_once $root . '/wp-content/themes/jaamstore/inc/Setup/Enqueue.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Notifications/OrderNotificationSettings.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Notifications/OrderNotificationMailer.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Notifications/TestEmailConfirmation.php';
require_once $root . '/wp-content/plugins/jaamstore-core/src/Notifications/NotificationHooks.php';

if (!function_exists('get_template_directory')) {
    function get_template_directory(): string
    {
        return dirname(__DIR__, 2) . '/wp-content/themes/jaamstore';
    }
}
if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri(): string
    {
        return 'https://example.test/wp-content/themes/jaamstore';
    }
}
if (!function_exists('admin_url')) {
    function admin_url(string $path = ''): string
    {
        return 'https://example.test/wp-admin/' . ltrim($path, '/');
    }
}
if (!function_exists('wp_enqueue_media')) {
    function wp_enqueue_media(): void
    {
        $GLOBALS['jaam_c_test_media'] = ($GLOBALS['jaam_c_test_media'] ?? 0) + 1;
        $GLOBALS['jaam_panel_test_media'] = true; // Phase2PanelTest stub parity
    }
}
if (!function_exists('wp_unslash')) {
    function wp_unslash($value)
    {
        return is_array($value) ? array_map('wp_unslash', $value) : stripslashes((string) $value);
    }
}
if (!function_exists('sanitize_key')) {
    function sanitize_key(string $key): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9_\-]/', '', $key) ?? '');
    }
}
if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce(string $nonce, string $action): bool
    {
        return 'nonce-' . $action === $nonce;
    }
}
if (!function_exists('current_user_can')) {
    function current_user_can(string $cap, ...$args): bool
    {
        return in_array($cap, $GLOBALS['jaam_c_test_caps'] ?? [], true);
    }
}
if (!function_exists('get_current_user_id')) {
    function get_current_user_id(): int
    {
        // Parity with FixRound2BTest's stub (load order: this file first).
        return (int) ($GLOBALS['jaam_b_user_id'] ?? $GLOBALS['jaam_c_test_user_id'] ?? 0);
    }
}
if (!function_exists('wp_get_referer')) {
    function wp_get_referer()
    {
        return $GLOBALS['jaam_c_test_referer'] ?? false;
    }
}
if (!function_exists('wp_safe_redirect')) {
    function wp_safe_redirect(string $url): bool
    {
        throw new RuntimeException('redirect:' . $url);
    }
}
if (!function_exists('wp_die')) {
    function wp_die(string $message = ''): void
    {
        throw new RuntimeException('die:' . $message);
    }
}

final class FixRound1CTest extends TestCase
{
    protected function setUp(): void
    {
        $_GET = [];
        $_POST = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $GLOBALS['jaam_test_enqueued_scripts'] = [];
        $GLOBALS['jaam_test_enqueued_styles'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        // Whichever test file's current_user_can stub loaded first.
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_media'] = 0;
        $GLOBALS['jaam_c_test_referer'] = false;
        $GLOBALS['jaam_c_test_user_id'] = 7;
        // Lock BOTH user-id globals (r8 QA order-dependence):
        // whichever get_current_user_id stub loaded first
        // prefers jaam_b_user_id, and a leaked value from
        // another suite made the result transient key miss
        // under --order-by=random seeds 42/7.
        $GLOBALS['jaam_b_user_id'] = 7;
    }

    protected function tearDown(): void
    {
        // Do not leak capability globals into other suites.
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_panel_test_caps'] = [];
        $GLOBALS['jaam_c_test_caps'] = [];
        unset($GLOBALS['jaam_c_test_user_id']);
        $GLOBALS['jaam_b_user_id'] = 0;
        $_GET = [];
        $_POST = [];
    }

    public function testConditionalEnqueueByPostTypeAndTaxonomy(): void
    {
        $_GET = ['post_type' => 'product'];
        self::assertTrue(Metaboxes::isOwnScreen('post-new.php'));
        $_GET = ['post_type' => 'shop_order'];
        self::assertFalse(Metaboxes::isOwnScreen('post.php'));
        $_GET = [];
        self::assertTrue(Metaboxes::isOwnScreen('post-new.php')); // plain post
        self::assertFalse(Metaboxes::isOwnScreen('post.php')); // unknown post
        $_GET = ['taxonomy' => 'product_cat'];
        self::assertTrue(Metaboxes::isOwnScreen('term.php'));
        self::assertTrue(Metaboxes::isOwnScreen('edit-tags.php'));
        $_GET = ['taxonomy' => 'post_tag'];
        self::assertFalse(Metaboxes::isOwnScreen('edit-tags.php'));
        self::assertFalse(Metaboxes::isOwnScreen('index.php'));

        // Script + media only on own screens.
        $_GET = ['post_type' => 'shop_order'];
        Metaboxes::enqueue('post.php');
        self::assertSame([], $GLOBALS['jaam_test_enqueued_scripts']);
        self::assertSame(0, $GLOBALS['jaam_c_test_media']);
        $_GET = ['taxonomy' => 'product_cat'];
        Metaboxes::enqueue('term.php');
        self::assertArrayHasKey('jaamstore-admin-metabox', $GLOBALS['jaam_test_enqueued_scripts']); // fix round 2 split entry
        self::assertSame(1, $GLOBALS['jaam_c_test_media']);
    }

    public function testAdminCssBundleOnMetaboxScreensOnly(): void
    {
        $_GET = ['post_type' => 'product'];
        Enqueue::admin('post.php');
        self::assertArrayHasKey('jaamstore-admin-bundle', $GLOBALS['jaam_test_enqueued_styles']);

        $GLOBALS['jaam_test_enqueued_styles'] = [];
        $_GET = ['post_type' => 'shop_order'];
        Enqueue::admin('post.php');
        self::assertSame([], $GLOBALS['jaam_test_enqueued_styles']);

        $GLOBALS['jaam_test_enqueued_styles'] = [];
        $_GET = ['taxonomy' => 'product_cat'];
        Enqueue::admin('edit-tags.php');
        self::assertArrayHasKey('jaamstore-admin-bundle', $GLOBALS['jaam_test_enqueued_styles']);

        $GLOBALS['jaam_test_enqueued_styles'] = [];
        $_GET = [];
        Enqueue::admin('toplevel_page_jaamstore-panel');
        self::assertArrayHasKey('jaamstore-admin-bundle', $GLOBALS['jaam_test_enqueued_styles']);
    }

    public function testMetaboxCssScopedWith44pxFocusMotionFont(): void
    {
        $css = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/assets/css/admin-panel.css');
        foreach (['.jaam-metabox {', 'font-family: var(--font-stack)',
            '.jaam-metabox :focus-visible', 'min-height: 44px',
            '@media (prefers-reduced-motion: reduce)',
            '.jaam-metabox .jaam-card-preview', '.jaam-metabox .jaam-orb--orange',
            '.jaam-metabox .jaam-studio-item', '.jaam-metabox .jaam-row-controls'] as $needle) {
            self::assertStringContainsString($needle, $css, $needle);
        }
        $bundle = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/assets/css/bundles/bundle-admin.css');
        self::assertStringContainsString('.jaam-metabox', $bundle);
    }

    public function testImageFieldMediaPickerAndStudioGallery(): void
    {
        $cat = Category::render(['_jaam_cat_art' => ['preset' => 'orange.webp', 'alt' => 'گوی']]);
        self::assertStringContainsString('data-jaam-media-pick', $cat);
        self::assertStringContainsString('data-jaam-media-clear', $cat);
        self::assertStringContainsString('data-jaam-image-id', $cat);
        self::assertStringContainsString('type="hidden" id="jaam-field-_jaam_cat_art-id"', $cat);
        self::assertStringNotContainsString('شناسه تصویر در رسانه', $cat);
        // Studio gallery: radio thumbnails of shipped files only.
        self::assertStringContainsString('jaam-studio-gallery', $cat);
        self::assertStringContainsString('assets/images/store/orange.webp', $cat);
        self::assertStringNotContainsString('red.webp', $cat); // no such file ships
        self::assertSame(23, count(Category::ART_PRESETS));
        foreach (Category::ART_PRESETS as $file) {
            if ('studio-640.webp' === $file) {
                // 23rd refrence image ships as derivative only.
                self::assertFileExists(dirname(__DIR__, 2)
                    . '/assets-src/store/studio.webp');
                continue;
            }
            self::assertFileExists(dirname(__DIR__, 2)
                . '/wp-content/themes/jaamstore/assets/images/store/' . $file, $file);
        }
        // Empty state explicit.
        $empty = Category::render([]);
        self::assertStringContainsString('تصویری انتخاب نشده است', $empty);
    }

    public function testFaqAddQuestionAndErrorSummaryTargetsExist(): void
    {
        $faq = Service::render('template-faq.php', ['_jaam_faq_sections' => [[
            'title' => 'خرید', 'items' => [['question' => 'پ؟', 'answer' => 'پاسخ']],
        ]]], false, ['_jaam_faq_sections' => ['خطا']]);
        self::assertStringContainsString('افزودن پرسش', $faq);
        self::assertStringContainsString('افزودن بخش', $faq);
        self::assertStringContainsString('href="#jaam-field-_jaam_faq_sections"', $faq);
        self::assertStringContainsString('id="jaam-field-_jaam_faq_sections"', $faq);

        $product = Product::render([], [
            '_jaam_colors' => ['رنگ نامعتبر'],
            '_jaam_custom_specs' => ['مشخصه نامعتبر'],
            '_nonce' => ['نشست منقضی'],
        ]);
        self::assertStringContainsString('id="jaam-field-_jaam_colors"', $product);
        self::assertStringContainsString('id="jaam-field-_jaam_custom_specs"', $product);
        self::assertStringNotContainsString('href="#jaam-field-_nonce"', $product);
        // Single alert: summary only, field errors are plain text.
        self::assertSame(1, substr_count($product, 'role="alert"'));
    }

    public function testPreviewsAreAriaHiddenNotLive(): void
    {
        foreach ([
            Product::render([]),
            Category::render([]),
            Article::render([], ['title' => 'مقاله']),
        ] as $html) {
            self::assertStringNotContainsString('aria-live', $html);
            self::assertStringContainsString('aria-hidden="true"', $html);
            self::assertStringContainsString('class="jaam-metabox"', $html);
        }
    }

    public function testTermsHeadingAccordionT43(): void
    {
        $content = '<p>مقدمه</p><h2>شرایط ارسال</h2><p>متن ارسال</p>'
            . '<h3 class="x">گارانتی</h3><p>متن گارانتی</p>';
        $items = Service::termsAccordion($content);
        self::assertSame(['شرایط ارسال', 'گارانتی'], array_column($items, 'title'));
        self::assertSame('متن ارسال', $items[0]['body']);
        self::assertSame([], Service::termsAccordion('<p>بدون تیتر</p>'));

        $html = Service::render('template-terms.php', [], true, [], [], $content);
        self::assertStringContainsString('jaam-terms-accordion-preview', $html);
        self::assertStringContainsString('<summary>شرایط ارسال</summary>', $html);
        // Repeater filled: repeater wins, no accordion preview.
        $filled = Service::render('template-terms.php',
            ['_jaam_terms_items' => [['title' => 'بند', 'body' => 'متن']]],
            true, [], [], $content);
        self::assertStringNotContainsString('jaam-terms-accordion-preview', $filled);
    }

    public function testConfirmLandingTokenInputAndOnboardingWrite(): void
    {
        // GET landing: visible editable token input, prefilled.
        $_GET = ['token' => 'abc123'];
        ob_start();
        NotificationHooks::handleConfirm();
        $landing = (string) ob_get_clean();
        self::assertStringContainsString('id="jaam-confirm-token"', $landing);
        self::assertStringContainsString('type="text" name="token"', $landing);
        self::assertStringContainsString('value="abc123"', $landing);
        self::assertStringNotContainsString('type="hidden" name="token"', $landing);

        // POST confirm: one-time + onboarding option written.
        $token = str_repeat('a', 64);
        update_option('jaam_test_email_confirmation', [
            'hash' => hash('sha256', $token),
            'recipient' => 'a@example.test',
            'issued_at' => time(),
            'confirmed_at' => null,
        ], false);
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_POST = ['token' => $token];
        // Fix round 2: confirmation audit is fail-closed, so the
        // test provides the audit writer seam.
        \JaamStoreCore\Roles\AuditLog::setWriterForTests(
            static fn (): bool => true);
        try {
            NotificationHooks::handleConfirm();
            self::fail('wp_die expected');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('تأیید شد', $e->getMessage());
        }
        self::assertNotFalse(get_option('jaam_test_email_confirmed_at', false));
        \JaamStoreCore\Roles\AuditLog::setWriterForTests(null);
    }

    public function testNotificationSaveEndpointRemoved(): void
    {
        // Fix round 2 (architect B3): the duplicate notification
        // save endpoint is removed; the panel tab save is the
        // only writer. No handler, no registration.
        self::assertFalse(method_exists(NotificationHooks::class, 'handleSave'));
        $src = (string) file_get_contents(__DIR__
            . '/../../wp-content/plugins/jaamstore-core/src/Notifications/NotificationHooks.php');
        self::assertStringNotContainsString("add_action('admin_post_jaam_notifications_save'", $src);
    }

    public function testNotificationsTabLabelsAndResultNotice(): void
    {
        // Integration merge (B+C): B removed the second editing form;
        // the schema tab-6 form is the single source (its labels come
        // from FieldRenderer). This slot must NOT reintroduce
        // recipient/subject/body fields or a save action, and the
        // test-email form carries the confirm dialog contract.
        $html = NotificationsTab::html(true);
        self::assertStringNotContainsString('jaam_notifications_save', $html);
        self::assertStringNotContainsString('name="jaam_recipients"', $html);
        self::assertStringNotContainsString('name="jaam_subject"', $html);
        self::assertStringNotContainsString('name="jaam_body"', $html);
        self::assertSame(1, substr_count($html, '<form'));
        self::assertStringContainsString('value="jaam_notifications_test"', $html);
        self::assertStringContainsString('data-jaam-confirm-submit', $html);
        self::assertStringContainsString('{tracking_last4}', $html);
        // Non-admin: test button disabled, read-only explanation shown.
        $readonly = NotificationsTab::html(false);
        self::assertStringContainsString('disabled', $readonly);

        set_transient('jaam_notifications_result_7', ['ok' => true, 'warnings' => []], 600);
        ob_start();
        NotificationsTab::render();
        $rendered = (string) ob_get_clean();
        self::assertStringContainsString('انجام شد', $rendered);
        self::assertFalse(get_transient('jaam_notifications_result_7')); // consumed
    }
}
