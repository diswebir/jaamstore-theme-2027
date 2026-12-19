<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 2, integration E: coordination regressions —
 * trust-badge/map empty=no-change server-side with explicit clear,
 * tab-7 system-tool core handlers (canon names, honest failure),
 * onboarding stamp writers, package required module entries are
 * asserted on the JS side (fix-round4-b).
 * WP/Woo functions stubbed behind globals with inert defaults.
 */

use JaamStore\Admin\Metabox\Service;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Options\LogoUpload;
use JaamStoreCore\Meta\MetaSaver;
use JaamStoreCore\Roles\ShopManagerRole;
use JaamStoreCore\Support\SystemTools;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/AttachmentGate.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/AuditLog.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/TrustBadgeExtractor.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/MetaRegistry.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/MetaSaver.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/CapabilityMatrix.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/SkuGovernance.php',
    '/wp-content/plugins/jaamstore-core/src/Roles/ShopManagerRole.php',
    '/wp-content/plugins/jaamstore-core/src/Support/SystemTools.php',
    '/wp-content/plugins/jaamstore-core/src/Options/LogoUpload.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Service.php',
] as $file) {
    require_once $root . $file;
}

if (!function_exists('wc_get_page_id')) {
    function wc_get_page_id(string $page): int
    {
        return (int) ($GLOBALS['jaam_e_page_ids'][$page] ?? -1);
    }
}
if (!function_exists('wp_insert_post')) {
    function wp_insert_post(array $data, bool $wpError = false): int
    {
        if (!empty($GLOBALS['jaam_e_insert_fails'])) {
            return 0;
        }
        $id = 900 + count($GLOBALS['jaam_e_inserted'] ?? []);
        $GLOBALS['jaam_e_inserted'][] = [$id, $data];
        return $id;
    }
}
if (!function_exists('wp_count_posts')) {
    function wp_count_posts(string $type = 'post'): object
    {
        return (object) ['publish' => (int) ($GLOBALS['jaam_e_published_products'] ?? 0)];
    }
}
if (!function_exists('wp_count_terms')) {
    function wp_count_terms(array $args = []): int
    {
        return (int) ($GLOBALS['jaam_e_term_count'] ?? 0);
    }
}
if (!function_exists('wp_cache_flush')) {
    function wp_cache_flush(): bool
    {
        $GLOBALS['jaam_e_cache_flushed'] = true;
        return true;
    }
}

final class FixRound2ETest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_e_page_ids'] = [];
        $GLOBALS['jaam_e_inserted'] = [];
        $GLOBALS['jaam_e_insert_fails'] = false;
        $GLOBALS['jaam_e_published_products'] = 0;
        $GLOBALS['jaam_e_term_count'] = 0;
        $GLOBALS['jaam_e_cache_flushed'] = false;
        $GLOBALS['jaam_test_options'] = [];
        $GLOBALS['jaam_test_posts'] = [];
        unset($GLOBALS['wpdb']);
        // Fix round 3 (agent A): system tools check the matrix
        // cap + audit themselves; run them as the admin the
        // panel gate already requires, with a working audit.
        $GLOBALS['jaam_a_caps'] = ['manage_options'];
        $GLOBALS['jaam_c_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_panel_test_caps'] = ['manage_options'];
        $GLOBALS['jaam_b_user_id'] = 7;
        \JaamStoreCore\Roles\AuditLog::setWriterForTests(
            static fn (): bool => true);
    }

    protected function tearDown(): void
    {
        \JaamStoreCore\Roles\AuditLog::setWriterForTests(null);
        $GLOBALS['jaam_a_caps'] = [];
        $GLOBALS['jaam_b_user_id'] = 0;
    }

    /** @return array{0:MetaSaver,1:object} */
    private function adminSaver(): array
    {
        $store = new class {
            public array $written = [];
            public array $deleted = [];
        };
        $saver = new MetaSaver([
            'verify_nonce' => static fn (string $n): bool => 'good' === $n,
            'current_user_can' => static fn (string $cap, int $id = 0): bool =>
                in_array($cap, ['edit_post', 'manage_options'], true),
            'update_post_meta' => static function (int $id, string $k, mixed $v) use ($store): void {
                $store->written[$k] = $v;
            },
            'delete_post_meta' => static function (int $id, string $k) use ($store): void {
                $store->deleted[] = $k;
            },
        ]);
        return [$saver, $store];
    }

    public function testEmptyBadgeAndMapAreNoChangeWithoutExplicitClear(): void
    {
        [$saver, $store] = $this->adminSaver();
        $r = $saver->savePost(9, 'page', [
            '_jaam_trust_badge_raw' => '',
            '_jaam_contact_map_iframe' => '  ',
            '_jaam_licenses_title' => 'مجوزها',
        ], ['nonce' => 'good']);
        self::assertSame([], $store->deleted, 'empty sensitive raw must not delete');
        self::assertArrayNotHasKey('_jaam_trust_badge_raw', $store->written);
        self::assertContains('_jaam_licenses_title', $r['saved']);
        self::assertSame([], $r['errors']);
        self::assertSame([], $r['warnings'], 'no-change is silent, not a warning per save');
    }

    public function testExplicitClearDeletesAndNewValueWinsOverClear(): void
    {
        [$saver, $store] = $this->adminSaver();
        $r = $saver->savePost(9, 'page', [
            '_jaam_trust_badge_raw' => '',
            '_jaam_trust_badge_raw_clear' => '1',
            '_jaam_contact_map_iframe' => '',
            '_jaam_contact_map_iframe_clear' => '1',
        ], ['nonce' => 'good']);
        self::assertSame(
            ['_jaam_trust_badge_raw', '_jaam_contact_map_iframe'],
            $store->deleted
        );
        self::assertSame([], $r['warnings'], 'clear flags are control keys, not unknown fields');

        [$saver2, $store2] = $this->adminSaver();
        $saver2->savePost(9, 'page', [
            '_jaam_trust_badge_raw' =>
                '<a href="https://trustseal.enamad.ir/"><img src="https://trustseal.enamad.ir/i.png"></a>',
            '_jaam_trust_badge_raw_clear' => '1',
        ], ['nonce' => 'good']);
        self::assertSame([], $store2->deleted, 'pasted new code wins over the clear tick');
        self::assertArrayHasKey('_jaam_trust_badge_raw', $store2->written);
    }

    public function testBadgeAndMapStructRoundTripThroughValidateAndDecode(): void
    {
        // Live-found (fix-round-2 integration): update_post_meta
        // stores the extracted struct and the register_post_meta
        // sanitize callback + decode() re-validate it; a struct
        // judged as raw code was silently nulled.
        $raw = MetaRegistry::validate('_jaam_trust_badge_raw',
            '<a href="https://trustseal.enamad.ir/?id=1"><img src="https://trustseal.enamad.ir/i.png" alt="اینماد"></a>');
        self::assertTrue($raw['ok']);
        $again = MetaRegistry::validate('_jaam_trust_badge_raw', $raw['value']);
        self::assertTrue($again['ok']);
        self::assertSame($raw['value'], $again['value']);
        $decoded = MetaRegistry::decode('_jaam_trust_badge_raw', $raw['value']);
        self::assertSame($raw['value'], $decoded['value']);
        self::assertSame([], $decoded['warnings']);
        // Forged struct on a foreign domain is rejected, not nulled silently.
        $forged = MetaRegistry::validate('_jaam_trust_badge_raw', [
            'href' => 'https://evil.example/', 'img_src' => 'https://evil.example/i.png',
        ]);
        self::assertFalse($forged['ok']);

        $map = MetaRegistry::validate('_jaam_contact_map_iframe',
            '<iframe src="https://www.google.com/maps/embed?x=1"></iframe>');
        self::assertTrue($map['ok']);
        self::assertSame($map['value'],
            MetaRegistry::validate('_jaam_contact_map_iframe', $map['value'])['value']);
        self::assertSame($map['value'],
            MetaRegistry::decode('_jaam_contact_map_iframe', $map['value'])['value']);
        self::assertFalse(MetaRegistry::validate('_jaam_contact_map_iframe',
            ['src' => 'https://evil.example/map'])['ok']);
    }

    public function testServiceRendersNamedClearCheckboxesOnlyWhenStored(): void
    {
        $with = Service::render('template-licenses.php', [
            '_jaam_trust_badge_raw' => ['href' => 'https://trustseal.enamad.ir/'],
        ], true);
        self::assertStringContainsString('name="jaam_meta[_jaam_trust_badge_raw_clear]"', $with);
        self::assertStringContainsString('خالی‌گذاشتن یعنی نماد فعلی می‌ماند', $with);
        $without = Service::render('template-licenses.php', [], true);
        self::assertStringNotContainsString('_jaam_trust_badge_raw_clear', $without);

        $contact = Service::render('template-contact.php', [
            '_jaam_contact_map_iframe' => ['src' => 'https://www.google.com/maps/embed?x=1'],
        ], true);
        self::assertStringContainsString('name="jaam_meta[_jaam_contact_map_iframe_clear]"', $contact);
    }

    public function testSystemPagesCreatesOnlyMissingAndNeverOverwrites(): void
    {
        $GLOBALS['jaam_e_page_ids'] = ['shop' => 11, 'cart' => -1, 'checkout' => 13, 'myaccount' => -1];
        $GLOBALS['jaam_test_posts'] = [
            11 => (object) ['post_status' => 'publish', 'post_content' => 'موجود'],
            13 => (object) ['post_status' => 'publish', 'post_content' => '<!-- wp:woocommerce/checkout -->'],
        ];
        $result = SystemTools::runSystemPages();
        self::assertIsString($result);
        self::assertStringContainsString('ساخته شد: سبد خرید، حساب کاربری، قیمت روز، مقایسه محصولات، علاقه‌مندی‌ها، پیگیری سفارش', $result); // +compare/wishlist/tracing (phase 6)
        self::assertStringContainsString('دست نخورد', $result);
        self::assertCount(6, $GLOBALS['jaam_e_inserted']);
        $contents = array_column(array_column($GLOBALS['jaam_e_inserted'], 1), 'post_content');
        self::assertContains('[woocommerce_cart]', $contents);
        self::assertContains('[woocommerce_my_account]', $contents);
        self::assertSame(900, get_option('woocommerce_cart_page_id'));
        self::assertSame(901, get_option('woocommerce_myaccount_page_id'));
        // Closure G probe T19 regression: public slug is my-account,
        // never the Woo key myaccount (that 404s the account route).
        $names = array_column(array_column($GLOBALS['jaam_e_inserted'], 1), 'post_name');
        self::assertContains('my-account', $names);
        self::assertContains('daily-price', $names);
        self::assertContains('compare', $names);
        self::assertNotContains('myaccount', $names);
    }

    public function testSystemPagesFailureIsHonestShapeNotSuccess(): void
    {
        $GLOBALS['jaam_e_insert_fails'] = true;
        $result = SystemTools::runSystemPages();
        self::assertIsArray($result);
        self::assertFalse($result['ok']);
        self::assertStringContainsString('انجام نشد', $result['message']);
    }

    public function testClearCacheAndRebuildIndexReportExactlyWhatRan(): void
    {
        $GLOBALS['jaam_e_published_products'] = 6;
        $GLOBALS['jaam_e_term_count'] = 4;
        $clear = SystemTools::runClearCache();
        self::assertIsString($clear);
        self::assertTrue($GLOBALS['jaam_e_cache_flushed']);
        self::assertStringContainsString('کش سلامت SKU', $clear);

        $rebuild = SystemTools::runRebuildIndex();
        self::assertIsString($rebuild);
        self::assertStringContainsString('۶ محصول منتشرشده و ۴ دسته', $rebuild);
        self::assertStringContainsString('شروع نشد', $rebuild,
            'no wired catalog service in this process: stated, never fake-rebuilt');
        self::assertGreaterThan(0, (int) get_option('jaam_search_index_rebuilt_at'));
    }

    public function testToolCanonNamesSingleSpelling(): void
    {
        self::assertSame(['system_pages', 'clear_cache', 'rebuild_index'], SystemTools::TOOLS);
        $panel = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        foreach (SystemTools::TOOLS as $tool) {
            self::assertStringContainsString("'" . $tool . "'", $panel);
        }
        self::assertStringNotContainsString('flush_cache', $panel);
        $core = (string) file_get_contents(
            dirname(__DIR__, 2) . '/wp-content/plugins/jaamstore-core/jaamstore-core.php');
        self::assertStringContainsString('SystemTools::register()', $core);
    }

    public function testLogoAltDefaultsSoFirstUploadCanSave(): void
    {
        self::assertSame('لوگوی جم استور',
            LogoUpload::logoAlt(['alt' => '', 'decorative' => false], 'جم استور'));
        self::assertSame('لوگوی فروشگاه',
            LogoUpload::logoAlt(['alt' => ''], ''));
        self::assertSame('متن خودم',
            LogoUpload::logoAlt(['alt' => 'متن خودم'], 'جم استور'));
        self::assertSame('',
            LogoUpload::logoAlt(['alt' => '', 'decorative' => true], 'جم استور'));
    }

    public function testTestOrderStampOnlyOnPaidStatuses(): void
    {
        ShopManagerRole::stampTestOrder(1, 'pending', 'pending');
        self::assertFalse(get_option('jaam_test_order_done', false));
        ShopManagerRole::stampTestOrder(1, 'pending', 'processing');
        self::assertSame(1, get_option('jaam_test_order_done'));
        self::assertGreaterThan(0, (int) get_option('jaam_test_order_at'));
    }
}
