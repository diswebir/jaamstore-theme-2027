<?php
declare(strict_types=1);

/**
 * Phase 2 fix round 2, agent C (metabox/perf): lazy tab 5,
 * get_terms cap, variation batch preload, baseline seed off the
 * read path, search cache/length cap, panel studio gallery
 * (T62), metabox aria wiring, preset-vs-attachment precedence,
 * and the T01 §3.2 cap-count gate.
 */

use JaamStore\Admin\FieldRenderer;
use JaamStore\Admin\Metabox\Fields;
use JaamStore\Admin\Panel;
use JaamStore\Admin\PriceEditor;
use JaamStore\Setup\Enqueue;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Options\OptionsSchema;
use JaamStoreCore\Options\OptionsValidator;
use JaamStoreCore\Pricing\WooPriceRepository;
use JaamStoreCore\Support\ProductSearch;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$root = dirname(__DIR__, 2);
foreach ([
    '/wp-content/plugins/jaamstore-core/src/Support/ProductSearch.php',
    '/wp-content/plugins/jaamstore-core/src/Options/Grapheme.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsSchema.php',
    '/wp-content/plugins/jaamstore-core/src/Options/OptionsValidator.php',
    '/wp-content/plugins/jaamstore-core/src/Support/ErrorMessages.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/AttachmentGate.php',
    '/wp-content/plugins/jaamstore-core/src/Meta/MetaRegistry.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceHistoryStore.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/InMemoryPriceHistoryStore.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/WpdbPriceHistoryStore.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/PriceHistory.php',
    '/wp-content/plugins/jaamstore-core/src/Pricing/WooPriceRepository.php',
    '/wp-content/themes/jaamstore/inc/Setup/Enqueue.php',
    '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php',
    '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php',
    '/wp-content/themes/jaamstore/inc/Admin/Panel.php',
    '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php',
    '/wp-content/themes/jaamstore/inc/Admin/Metabox/Fields.php',
] as $file) {
    require_once $root . $file;
}

/* Woo stubs: same global contract as FixRound2DTest (guarded, so
 * whichever file loads first defines them identically). */
if (!function_exists('wc_get_product')) {
    function wc_get_product($id)
    {
        return $GLOBALS['jaam_d_products'][(int) $id] ?? false;
    }
    function wc_get_products($args = [])
    {
        $GLOBALS['jaam_d_product_queries'][] = $args;
        $handler = $GLOBALS['jaam_d_products_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        return (object) ['products' => [], 'total' => 0, 'max_num_pages' => 1];
    }
}
if (!function_exists('get_term')) {
    function get_term($id, $taxonomy = '')
    {
        return $GLOBALS['jaam_test_terms_tax'][$taxonomy . ':' . (int) $id]
            ?? $GLOBALS['jaam_d_terms'][(int) $id] ?? null;
    }
}
if (!function_exists('get_template_directory_uri')) {
    function get_template_directory_uri(): string
    {
        return 'https://example.test/wp-content/themes/jaamstore';
    }
}

final class FixRound2CFakeProduct
{
    /** @param int[] $children */
    public function __construct(
        private int $id,
        private string $type = 'simple',
        private array $children = [],
        private string $regular = '1000000',
    ) {
    }
    public function get_id(): int { return $this->id; }
    public function get_type(): string { return $this->type; }
    public function is_type(string $type): bool { return $type === $this->type; }
    /** @return int[] */
    public function get_children(): array { return $this->children; }
    public function get_meta(string $key): string { return ''; }
    /** @return int[] */
    public function get_category_ids(): array { return [10]; }
    public function get_name(): string { return 'محصول ' . $this->id; }
    public function get_sku(): string { return 'SKU-' . $this->id; }
    public function get_regular_price(): string { return $this->regular; }
    public function get_sale_price(): string { return ''; }
    public function get_stock_status(): string { return 'instock'; }
    public function get_status(): string { return 'publish'; }
}

final class FixRound2CFakeWpdb
{
    public string $prefix = 'wp_';
    public int $inserts = 0;
    public function prepare(string $query, ...$args): string { return $query; }
    /** @return array<int,array<string,mixed>> */
    public function get_results(string $query, $format = null): array { return []; }
    public function insert(string $table, array $data): int
    {
        $this->inserts++;
        return 1;
    }
}

final class FixRound2CTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_d_products'] = [];
        $GLOBALS['jaam_d_product_queries'] = [];
        $GLOBALS['jaam_d_terms'] = [];
        unset($GLOBALS['jaam_d_products_handler'], $GLOBALS['wpdb']);
        $GLOBALS['jaam_test_transients'] = [];
        // QA lock (r8): result-transient key is per-user
        // (jaam_price_result_0); a leaked current user from
        // an earlier suite breaks it under random order.
        $GLOBALS['jaam_b_user_id'] = 0;
        $GLOBALS['jaam_c_test_user_id'] = 0;
        // AttachmentGate fixtures (stub globals from round-1/2 suites).
        $GLOBALS['jaam_a_post_types'] = [5 => 'attachment', 9 => 'attachment'];
        $GLOBALS['jaam_test_mimes'] = [5 => 'image/png', 9 => 'image/png'];
        $_GET = [];
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['wpdb'], $GLOBALS['jaam_d_products_handler']);
        $GLOBALS['jaam_a_post_types'] = [];
        $GLOBALS['jaam_test_mimes'] = [];
        $GLOBALS['jaam_test_transients'] = [];
        $_GET = [];
    }

    /* --- Pricing read path (seo-perf §1) ------------------------- */

    public function testVariationPreloadIsOneBatchQueryForWholePage(): void
    {
        $parents = [
            new FixRound2CFakeProduct(1, 'variable', [11, 12]),
            new FixRound2CFakeProduct(2, 'variable', [21]),
            new FixRound2CFakeProduct(3, 'simple'),
        ];
        $children = [
            11 => new FixRound2CFakeProduct(11, 'variation'),
            12 => new FixRound2CFakeProduct(12, 'variation'),
            21 => new FixRound2CFakeProduct(21, 'variation'),
        ];
        $GLOBALS['jaam_d_products_handler'] = static function (array $args) use ($parents, $children) {
            if (($args['type'] ?? null) === 'variation') {
                return array_values(array_intersect_key(
                    $children, array_flip($args['include'] ?? [])));
            }
            return (object) ['products' => $parents, 'total' => 3, 'max_num_pages' => 1];
        };
        $page = WooPriceRepository::rowsPage(1, 50);
        self::assertSame([11, 12, 21, 3], array_column($page['rows'], 'id'));
        $queries = $GLOBALS['jaam_d_product_queries'];
        self::assertCount(2, $queries, 'page query + ONE variation batch');
        self::assertSame([11, 12, 21], $queries[1]['include']);
        self::assertSame(3, $queries[1]['limit']);
    }

    public function testUnknownCategoryIsEmptyPageNotWholeCatalog(): void
    {
        $GLOBALS['jaam_d_products_handler'] = static fn (array $args) =>
            self::fail('catalog query must not run for unknown category');
        $page = WooPriceRepository::rowsPage(1, 50, ['category_id' => 999]);
        self::assertSame([], $page['rows']);
        self::assertSame(0, $page['total']);
    }

    public function testBaselineReadPathNeverWritesSeed(): void
    {
        $wpdb = new FixRound2CFakeWpdb();
        $GLOBALS['wpdb'] = $wpdb;
        $GLOBALS['jaam_d_products_handler'] = static fn (array $args) => (object) [
            'products' => [new FixRound2CFakeProduct(7)],
            'total' => 1, 'max_num_pages' => 1,
        ];
        $page = WooPriceRepository::rowsPage(1, 50);
        self::assertSame(1000000, $page['rows'][0]['baseline_regular']);
        self::assertSame(0, $wpdb->inserts, 'GET panel load must not INSERT history');
    }

    public function testPriceSearchLengthCap(): void
    {
        self::assertSame(64, mb_strlen(WooPriceRepository::capSearch(str_repeat('گ', 200))));
        self::assertSame('گوشی', WooPriceRepository::capSearch('  گوشی  '));
    }

    /* --- Picker search cache + cap (seo-perf §7) ------------------ */

    public function testProductSearchCapAndCacheKey(): void
    {
        $long = str_repeat('گ', 200);
        self::assertSame(64, mb_strlen(ProductSearch::capLength($long)));
        foreach (ProductSearch::variants($long) as $variant) {
            self::assertLessThanOrEqual(64, mb_strlen($variant));
        }
        self::assertSame(
            ProductSearch::cacheKey('product', '  گوشی ۱۷ '),
            ProductSearch::cacheKey('product', 'گوشي 17'),
            'normalised variants share one cache entry');
        self::assertNotSame(
            ProductSearch::cacheKey('product', 'گوشی'),
            ProductSearch::cacheKey('category', 'گوشی'));
    }

    public function testPanelSearchItemsServedFromTransientCache(): void
    {
        // Seed the cache the way a first request would; a hit must
        // not touch get_posts/get_terms at all.
        $key = ProductSearch::cacheKey('product', 'کش‌تست');
        set_transient($key, [['id' => 42, 'title' => 'از کش']], ProductSearch::CACHE_TTL);
        self::assertSame(
            [['id' => 42, 'title' => 'از کش']],
            Panel::searchItems('کش‌تست', 'product'));
    }

    /* --- Lazy tab 5 + get_terms cap (seo-perf §3) ----------------- */

    public function testPriceEditorEagerOnlyWithFilterOrResult(): void
    {
        self::assertFalse(PriceEditor::shouldRenderEagerly());
        $_GET = ['jaam_page' => '2'];
        self::assertTrue(PriceEditor::shouldRenderEagerly());
        $_GET = ['jaam_q' => 'گوشی'];
        self::assertTrue(PriceEditor::shouldRenderEagerly());
        $_GET = [];
        set_transient('jaam_price_result_0', ['counts' => []], 60);
        self::assertTrue(PriceEditor::shouldRenderEagerly());
    }

    public function testCategoryFilterQueryIsCapped(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/PriceEditor.php');
        self::assertStringContainsString("'number' => self::CATEGORY_CAP", $src);
        self::assertStringContainsString("'fields' => 'id=>name'", $src);
        self::assertSame(500, PriceEditor::CATEGORY_CAP);
    }

    public function testLazyTab5PlaceholderSkipsSlotAndPreviewDefersSrc(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Admin/Panel.php');
        self::assertStringContainsString('data-jaam-lazy-tab5', $src);
        self::assertStringContainsString("wp_ajax_jaam_panel_tab5_extra", $src);
        self::assertStringContainsString('data-jaam-preview-src=', $src);
        self::assertStringNotContainsString('src="\' . esc_url($previewUrl)', $src);
    }

    /* --- Package/preview bundle contract (seo-perf §9) ------------ */

    public function testSearchRouteDeliversShopBundle(): void
    {
        self::assertSame(Enqueue::bundlePath('shop'), Enqueue::bundlePath('search'));
        self::assertStringContainsString('bundle-shop', Enqueue::bundlePath('search'));
    }

    public function testPreviewBundleIsFontAwareAndVersioned(): void
    {
        $src = (string) file_get_contents(dirname(__DIR__, 2)
            . '/wp-content/themes/jaamstore/inc/Setup/PreviewDocument.php');
        self::assertStringContainsString("Enqueue::bundlePath('home')", $src);
        self::assertStringContainsString("'?ver='", $src);
        self::assertStringNotContainsString('bundle-home.css', $src,
            'no hard-coded font bundle while font may be absent');
    }

    /* --- Metabox aria + precedence (ux §2) ------------------------ */

    public function testMetaboxControlsCarryDescribedbyAndAriaInvalid(): void
    {
        $opts = ['hint' => 'راهنما', 'errors' => ['خطا']];
        $select = Fields::select('_jaam_orb_style', 'سبک', 'a', ['a' => 'الف'], $opts);
        self::assertStringContainsString('aria-invalid="true"', $select);
        self::assertStringContainsString(
            'aria-describedby="jaam-field-_jaam_orb_style-hint jaam-field-_jaam_orb_style-error"',
            $select);
        $check = Fields::checkbox('_jaam_orb_cord', 'سیم', true, $opts);
        self::assertStringContainsString('aria-invalid="true"', $check);
        self::assertStringContainsString('aria-describedby=', $check);
        $image = Fields::image('_jaam_cat_art', 'تصویر', [
            'id' => 0, 'preset' => '', 'alt' => '', 'decorative' => false,
            'focal_x' => 50, 'focal_y' => 50,
        ], ['presets' => ['orange.webp']] + $opts);
        self::assertStringContainsString('tabindex="-1"', $image);
        self::assertStringContainsString('aria-invalid="true"', $image);
        // Fix round 4 (B group-field contract, intentional):
        // describedby + aria-invalid live once on the fieldset;
        // the media-pick button and gallery radios must not
        // repeat them (aria-invalid is invalid on a button).
        self::assertMatchesRegularExpression(
            '/<fieldset[^>]*aria-invalid="true"[^>]*aria-describedby="[^"]*-error/', $image);
        self::assertDoesNotMatchRegularExpression(
            '/data-jaam-media-pick[^>]*aria-(describedby|invalid)/', $image);
        self::assertDoesNotMatchRegularExpression(
            '/type="radio"[^>]*aria-(describedby|invalid)/', $image);
    }

    public function testMetaboxImageAttachmentBeatsPresetInRender(): void
    {
        $html = Fields::image('_jaam_cat_art', 'تصویر', [
            'id' => 9, 'preset' => 'orange.webp', 'alt' => 'الف',
            'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
        ], ['presets' => ['orange.webp']]);
        self::assertDoesNotMatchRegularExpression(
            '/value="orange\.webp"[^>]*checked/', $html);
        self::assertMatchesRegularExpression('/value=""[^>]*checked/', $html);
    }

    public function testMetaImagePairStoresAttachmentOnly(): void
    {
        $r = MetaRegistry::validate('_jaam_cat_art', [
            'id' => 9, 'preset' => 'orange.webp', 'alt' => 'الف',
        ]);
        self::assertTrue($r['ok']);
        self::assertSame('', $r['value']['preset']);
        self::assertSame(9, $r['value']['id']);
    }

    /* --- Panel gallery T62 + options preset ----------------------- */

    public function testStudioPresetsAreShippedFilesOnly(): void
    {
        $root = dirname(__DIR__, 2);
        $store = array_filter(FieldRenderer::STUDIO_PRESETS,
            static fn (string $p): bool => str_starts_with($p, 'store/'));
        $fallbacks = array_filter(FieldRenderer::STUDIO_PRESETS,
            static fn (string $p): bool => str_starts_with($p, 'fallbacks/'));
        // T62 closure: 23 store presets (22 shipped originals +
        // the studio derivative; refrence/public/store holds 23
        // originals incl. studio.webp, whose original never
        // ships) and 10 fallback derivatives.
        self::assertCount(23, $store);
        self::assertCount(10, $fallbacks);
        self::assertContains('store/studio-640.webp', $store);
        self::assertFileExists($root . '/refrence/public/store/studio.webp');
        self::assertSame(23, count(glob($root . '/refrence/public/store/*.webp') ?: []));
        foreach ($store as $preset) {
            if ('store/studio-640.webp' === $preset) {
                // Derivative: source original is the shipped truth.
                self::assertFileExists($root . '/assets-src/store/studio.webp');
                continue;
            }
            self::assertFileExists(
                $root . '/wp-content/themes/jaamstore/assets/images/' . $preset, $preset);
        }
        foreach ($fallbacks as $preset) {
            // Derivative source originals live in assets-src; the
            // built 640px files are packager/dev-setup output and
            // must not be required by a fresh-clone unit run.
            $subject = preg_replace('/-640\.webp$/', '', basename($preset));
            $sources = glob($root . '/assets-src/fallbacks/' . $subject . '.*') ?: [];
            self::assertNotSame([], $sources, $preset);
        }
        // Dev honesty: a derivative absent from the theme tree
        // renders a placeholder + note, never a broken thumbnail.
        $template = FieldRenderer::studioGalleryTemplate();
        $themeDir = $root . '/wp-content/themes/jaamstore';
        if (!is_file($themeDir . '/assets/images/fallbacks/category-tech-640.webp')) {
            self::assertStringContainsString('jaam-studio-missing', $template);
            self::assertStringContainsString('npm run setup:dev', $template);
            self::assertStringNotContainsString(
                'assets/images/fallbacks/category-tech-640.webp"', $template);
        }
        self::assertStringContainsString('استودیو جم استور', $template);
    }

    public function testPanelImageFieldRendersGalleryExceptLogoFavicon(): void
    {
        $field = ['key' => 'image', 'type' => 'image', 'label' => 'تصویر'];
        $html = FieldRenderer::render($field, [
            'id' => 0, 'preset' => 'store/orange.webp', 'alt' => 'گوی',
            'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
        ]);
        // Fix round 3 (panel weight): gallery DOM is lazy — the
        // field ships a hidden current preset + open button; the
        // 34 radios live once in the shared template.
        self::assertStringContainsString('data-jaam-studio-open', $html);
        self::assertStringContainsString(
            'value="store/orange.webp" data-jaam-preset-current', $html);
        self::assertStringNotContainsString('jaam-studio-item', $html);
        $template = FieldRenderer::studioGalleryTemplate();
        self::assertSame(34, substr_count($template, 'data-jaam-preset'),
            'empty choice + 23 store + 10 fallbacks');
        self::assertStringContainsString('/assets/images/store/orange.webp', $template);
        foreach (['logo_image', 'favicon_image'] as $key) {
            $brand = FieldRenderer::render(
                ['key' => $key, 'type' => 'image', 'label' => 'برند'],
                ['id' => 0, 'alt' => '']);
            self::assertStringNotContainsString('jaam-studio-gallery', $brand, $key);
        }
    }

    public function testOptionsImagePresetValidationAndPrecedence(): void
    {
        $def = OptionsSchema::fields()['hero_slides']['item']['image'];
        $ok = OptionsValidator::validate_value($def, [
            'id' => 0, 'preset' => 'fallbacks/product-iphone-640.webp',
            'alt' => 'آیفون', 'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
        ]);
        self::assertTrue($ok[0], $ok[2]);
        self::assertSame('fallbacks/product-iphone-640.webp', $ok[1]['preset']);

        $pair = OptionsValidator::validate_value($def, [
            'id' => 5, 'preset' => 'store/orange.webp',
            'alt' => 'گوی', 'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
        ]);
        self::assertTrue($pair[0], $pair[2]);
        self::assertSame('', $pair[1]['preset'], 'attachment wins');

        foreach (['../secret.webp', 'store/orange.png', 'fallbacks/x-123.webp'] as $bad) {
            $r = OptionsValidator::validate_value($def, [
                'id' => 0, 'preset' => $bad, 'alt' => 'الف',
                'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
            ]);
            self::assertFalse($r[0], $bad);
        }
        $noAlt = OptionsValidator::validate_value($def, [
            'id' => 0, 'preset' => 'store/orange.webp', 'alt' => '',
            'decorative' => false, 'focal_x' => 50, 'focal_y' => 50,
        ]);
        self::assertFalse($noAlt[0], 'preset needs alt like attachment');
    }

    /* --- T01: §3.2 cap-count gate --------------------------------- */

    public function testEverySchemaAndMetaKeyClassifiedAgainstPlan32(): void
    {
        $defs = [];
        $walk = static function (array $fields, string $prefix = '') use (&$walk, &$defs): void {
            foreach ($fields as $key => $def) {
                $path = '' === $prefix ? (string) $key : $prefix . '.' . $key;
                $defs[$path] = is_array($def) ? $def : [];
                if (!empty($def['item']) && is_array($def['item'])) {
                    $walk($def['item'], $path);
                }
            }
        };
        $walk(OptionsSchema::fields());
        foreach (MetaRegistry::definitions() as $key => $def) {
            $defs[$key] = $def;
        }

        // [§3.2 row label, cap numbers that row must state, paths]
        $url = 2048;
        $plan = [
            ['نام برند کنار لوگو', [40], ['brand_name']],
            ['درباره فروشگاه', [320], ['about_text']],
            ['کپی‌رایت فوتر', [120], ['footer_copyright']],
            ['یادداشت زیر کاتالوگ', [160], ['catalog_note_text']],
            ['نشانی فروشگاه', [200], ['store_address']],
            ['موبایل مشاوره خرید', [11], ['consult_mobile']],
            ['تلفن ثابت', [11], ['landline_phone']],
            ['ایمیل تماس', [254], ['contact_email']],
            ['کد پستی', [10], ['postal_code']],
            ['لینک مسیریابی نقشه', [$url], ['map_url']],
            ['هر لینک شبکه اجتماعی', [$url], [
                'social_instagram', 'social_telegram', 'social_whatsapp',
                'social_eitaa', 'social_rubika']],
            ['هر لینک پنل', [$url], [
                'desktop_nav.url', 'mobile_shortcuts.url',
                'megamenu_groups.view_all_url',
                'megamenu_groups.columns.links.url', 'megamenu_groups.promo_url',
                'hero_slides.url', 'hero_side_banners.url', 'category_orbs.url',
                'dual_banners.url', 'brand_items.url']],
            ['Placeholder جستجو', [48], ['search_placeholder']],
            ['هر کپسول جستجوی پیشنهادی', [32, 8],
                ['search_capsules', 'search_capsules.label']],
            ['عنوان گروه مگامنو', [28, 8], ['megamenu_groups', 'megamenu_groups.title']],
            ['عنوان ستون مگامنو', [32, 6],
                ['megamenu_groups.columns', 'megamenu_groups.columns.title']],
            ['عنوان لینک مگامنو', [48, 12], [
                'megamenu_groups.columns.links', 'megamenu_groups.columns.links.label']],
            ['برچسب پروموی مگامنو', [24, 64, 96], [
                'megamenu_groups.promo_label', 'megamenu_groups.promo_title',
                'megamenu_groups.promo_subtitle']],
            ['عنوان اسلاید هیرو', [64, 120, 24], [
                'hero_slides.title', 'hero_slides.subtitle', 'hero_slides.button_text']],
            ['تعداد اسلاید هیرو', [6, 2, 12, 4],
                ['hero_slides', 'hero_side_banners', 'category_orbs', 'benefits']],
            ['عنوان بنر و گوی و مزیت', [48, 96], [
                'hero_side_banners.title', 'hero_side_banners.subtitle',
                'category_orbs.label', 'benefits.title', 'benefits.subtitle']],
            ['نام کوتاه محصول', [80], ['_jaam_short_name']],
            ['زیرعنوان کارت', [80], ['_jaam_caption']],
            ['گارانتی / اقلام همراه', [160, 240], ['_jaam_warranty', '_jaam_in_box']],
            ['نام هر رنگ', [32, 12], ['_jaam_colors']],
            ['کلید مشخصه', [64, 240, 60], ['_jaam_custom_specs']],
            ['عنوان کوتاه دسته', [32], ['_jaam_short_label']],
            ['عنوان کوتاه مگامنوی مقاله', [64], ['_jaam_menu_short_title']],
            ['پرسش FAQ', [160, 2000, 30], ['_jaam_faq_sections']],
            ['عنوان بند قوانین', [120, 4000], ['_jaam_terms_items']],
            ['عنوان کارت مجوزها', [80, 400],
                ['_jaam_licenses_title', '_jaam_licenses_desc']],
            ['متن موضوع/قالب ایمیل اعلان', [120, 2000],
                ['notification_subject', 'notification_template']],
            ['متن جایگزین تصویر', [160], [
                'logo_image', 'megamenu_groups.promo_image', 'hero_slides.image',
                'hero_side_banners.image', 'category_orbs.image',
                'dual_banners.image', 'brand_items.image', '_jaam_cat_art',
                '_jaam_fallback_img', '_jaam_contact_store_image']],
            ['راهنمای باکس خرید', [240], ['buy_box_guide', 'shipping_cost_text']],
            ['پیام موفقیت سفارش', [320], ['order_success_message']],
            ['متن بنر بالای لیست قیمت روز', [160, 10, 200, 720],
                ['daily_price_banner', 'daily_price_per_page',
                 'daily_price_stale_hours']], // +stale hours (phase 5 D)
            ['عنوان ریل صفحه اصلی', [48, 12], ['home_rails', 'home_rails.title']],
            ['تعداد برند', [8, 40, 64], ['brand_items', 'brand_items.name', 'brand_items.brand_key']], // +brand_key (phase 5 E, 05/01)
            ['بنرهای دوگانه تصمیم', [48, 96, 24, 2], [
                'dual_banners', 'dual_banners.title', 'dual_banners.subtitle',
                'dual_banners.button_text']],
            ['برچسب آیتم نوار دسکتاپ', [32, 8], ['desktop_nav', 'desktop_nav.label']],
            ['برچسب میانبر موبایل', [24, 4],
                ['mobile_shortcuts', 'mobile_shortcuts.label']],
            ['عنوان گروه مشخصات فنی', [48, 12], ['spec_groups', 'spec_groups.title']],
            ['ویژگی فیلترپذیر افزوده', [8, 31],
                ['filter_attributes', 'filter_attributes.slug']],
            ['ساعت کاری فروشگاه', [120], ['working_hours', '_jaam_contact_hours']],
            // Fix round 3 (T01): the 49 formerly schema-only
            // paths now have grouped §3.2 rows naming each key.
            ['فاوآیکون', [160], ['favicon_image']],
            ['کلیدهای بولی پنل', [], [
                'back_to_top_enabled', 'catalog_note_enabled',
                'show_inquiry_filter', 'megamenu_empty_badge_enabled',
                'order_note_enabled']],
            ['آیکون زیرفیلدها', [64], [
                'mobile_shortcuts.icon', 'megamenu_groups.icon',
                'hero_slides.icon', 'benefits.icon']],
            ['حالت تولید و شناسه دسته', [0], [
                'megamenu_groups.mode', 'megamenu_groups.category_id',
                'megamenu_groups.magazine_category_id',
                'megamenu_groups.promo_style', 'category_orbs.category_id',
                'category_orbs.cable_complement', 'home_rails.mode',
                'home_rails.category_id']],
            ['بخش‌های صفحه اصلی', [8], [
                'home_sections', 'home_sections.key', 'home_sections.enabled']],
            ['رنگ پس‌زمینه اسلاید هیرو', [], ['hero_slides.background_color']],
            ['محصول دستی ریل', [48], [
                'home_rails.product_ids', 'home_rails.product_ids.product_id']],
            ['عنوان تازه‌های مجله', [48],
                ['magazine_title', 'filter_attributes.label']],
            ['نامک ویژگی ثابت', [64], [
                'attr_brand', 'attr_storage', 'attr_ram', 'attr_color',
                'spec_groups.attributes', 'spec_groups.attributes.slug',
                // Phase 3 fix D: governing manual-brand term id
                // (00/04 §7) rides the brand-mapping row.
                '_jaam_brand_term_id']],
            ['هم‌معناهای مشخصات مقایسه', [64, 48, 16], [
                'spec_aliases', 'spec_aliases.spec_key',
                'spec_aliases.label', 'spec_aliases.group',
                'spec_aliases.slugs', 'spec_aliases.slugs.slug',
                'spec_aliases.labels', 'spec_aliases.labels.label']],
            ['اولویت منبع مشخصات مقایسه', [128, 64, 16], [
                'spec_priority', 'spec_priority.spec_key',
                'spec_priority.source']],
            ['سقف‌های سفارش', [720, 50, 100], [
                'order_expiry_hours', 'order_max_active_per_mobile',
                'order_max_qty_per_product']],
            ['دسته لیست قیمت و حالت سفارش', [],
                ['daily_price_category_id', 'order_mode']],
            ['گیرنده‌های اعلان سفارش', [10, 254], [
                'notification_recipients', 'notification_recipients.email',
                'notify_admin_enabled', 'notify_customer_enabled']],
            ['حالت قیمت و گوی دسته', [999], [
                '_jaam_price_mode', '_jaam_orb_style', '_jaam_orb_cord',
                '_jaam_show_in_orbs', '_jaam_orb_order']],
            ['متای مقاله ویژه', [600], [
                '_jaam_is_featured_post', '_jaam_reading_time',
                '_jaam_enable_toc']],
            ['متای خدماتی حساس', [400, 6, 12], [
                '_jaam_terms_notice', '_jaam_trust_badges',
                '_jaam_trust_badge_raw', '_jaam_license_images',
                '_jaam_contact_map_iframe', '_jaam_contact_channels']],
        ];

        // Fix round 3 (T01 closed): no schema-only paths remain.
        // Every schema/meta path is classified by a §3.2 row
        // above; a new key without a row fails this gate.
        $schemaOnly = [];

        $planText = (string) file_get_contents(dirname(__DIR__, 2)
            . '/plan/02-phase-2-classic-admin-dashboard-and-metaboxes'
            . '/01-classic-theme-options-panel.md');
        $start = strpos($planText, '### ۳.۲');
        $end = strpos($planText, '## ۴.', (int) $start);
        self::assertNotFalse($start);
        $section = substr($planText, (int) $start, (int) $end - (int) $start);
        $rows = array_values(array_filter(
            explode("\n", $section),
            static fn (string $line): bool => str_starts_with(trim($line), '|')));

        $classified = [];
        foreach ($plan as [$label, $numbers, $paths]) {
            $row = null;
            foreach ($rows as $candidate) {
                if (str_contains($candidate, $label)) {
                    $row = $candidate;
                    break;
                }
            }
            self::assertNotNull($row, '§3.2 row missing: ' . $label);
            preg_match_all('/\d+/', (string) $row, $m);
            $rowNumbers = array_map('intval', $m[0]);
            foreach ($numbers as $number) {
                self::assertContains($number, $rowNumbers,
                    "§3.2 row {$label} must state cap {$number}");
            }
            foreach ($paths as $path) {
                self::assertArrayHasKey($path, $defs, $path);
                $cap = $defs[$path]['max'] ?? $defs[$path]['max_items']
                    ?? $defs[$path]['max_int'] ?? null;
                if (null !== $cap && !in_array($path, ['filter_attributes.slug', '_jaam_faq_sections', '_jaam_terms_items'], true)) {
                    self::assertContains((int) $cap, $numbers,
                        "{$path} schema cap {$cap} not in its §3.2 row");
                }
                $classified[] = $path;
            }
        }
        $all = array_merge($classified, $schemaOnly);
        sort($all);
        $expected = array_keys($defs);
        sort($expected);
        self::assertSame($expected, $all,
            'every schema/meta key classified exactly once (plan row or schema-only)');
        self::assertSame(count($all), count(array_unique($all)), 'no double classification');
        self::assertSame([], $schemaOnly, 'T01: zero schema-only paths');
    }
}
