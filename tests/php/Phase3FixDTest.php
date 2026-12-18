<?php
declare(strict_types=1);

/**
 * Phase 3 fix round 1, builder D: T29 canonical URL + alias 301,
 * tools-tab catalog health, governing manual brand metabox, T16 CLI.
 */

use JaamStore\Admin\CatalogHealth;
use JaamStore\Admin\Metabox\Product;
use JaamStoreCore\Meta\MetaRegistry;
use JaamStoreCore\Migration\AliasRedirects;
use JaamStoreCore\Migration\CatalogCanonicalUrl;
use JaamStoreCore\Support\CatalogCliCommand;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
$core = __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/';
$theme = __DIR__ . '/../../wp-content/themes/jaamstore/inc/';
require_once $core . 'Migration/CatalogCanonicalUrl.php';
require_once $core . 'Migration/AliasRedirects.php';
require_once $core . 'Support/CatalogCliCommand.php';
require_once $core . 'Support/ErrorMessages.php';
require_once $core . 'Options/Grapheme.php';
require_once $core . 'Meta/MetaRegistry.php';
require_once $theme . 'Admin/CoreOptions.php';
require_once $theme . 'Admin/CatalogHealth.php';
require_once $theme . 'Admin/Metabox/Fields.php';
require_once $theme . 'Admin/Metabox/Product.php';

final class Phase3FixDTest extends TestCase
{
    // ---------------------------------------------------------------
    // Canonical URL builder (T29)
    // ---------------------------------------------------------------

    public function testCanonicalOrderAndDefaultsDropped(): void
    {
        $url = CatalogCanonicalUrl::build('https://www.jaamstore.ir/shop/', [
            'view' => 'list', 'per_page' => '60', 'orderby' => 'price',
            'in_stock' => '1', 'min_price' => '050000000',
            'attr_storage' => '524288,262144,262144', 'brand' => 'samsung,apple',
            's' => 'ایفون', 'utm_source' => 'x', 'q' => 'nope',
            'storage' => '256gb', 'page' => '3', 'paged' => '3',
        ]);
        self::assertSame(
            'https://www.jaamstore.ir/shop/?s=' . rawurlencode('ایفون')
            . '&brand=apple,samsung&attr_storage=262144,524288'
            . '&min_price=50000000&in_stock=1&orderby=price&per_page=60&view=list',
            $url);
    }

    public function testCanonicalDefaultsAndInvalidDropped(): void
    {
        self::assertSame('/shop/', CatalogCanonicalUrl::build('/shop', [
            'orderby' => 'popularity', 'per_page' => '24', 'view' => 'grid',
            'in_stock' => 'yes', 'inquiry' => '0', 'brand' => '!!',
            'attr_unknown' => 'x', 'min_price' => '-5',
        ]));
        self::assertSame('/shop/page/2/?brand=apple',
            CatalogCanonicalUrl::build('/shop/', ['brand' => 'apple'], 2));
        self::assertSame('/shop/', CatalogCanonicalUrl::build('/shop/page/2/', [], 1));
    }

    public function testCanonicalExtraAttrsSortedAfterColorBeforePrice(): void
    {
        $url = CatalogCanonicalUrl::build('/shop/', [
            'min_price' => '1000', 'attr_screen' => 'oled,amoled',
            'attr_color' => 'white,black', 'attr_chip' => 'a18',
            'attr_unregistered' => 'x',
        ], 1, ['screen', 'chip']);
        self::assertSame(
            '/shop/?attr_color=black,white&attr_chip=a18&attr_screen=amoled,oled&min_price=1000',
            $url);
    }

    public function testCanonicalInquiryDropsPriceAndMinMaxSwapDropsBoth(): void
    {
        self::assertSame('/shop/?inquiry=1', CatalogCanonicalUrl::build('/shop/', [
            'inquiry' => '1', 'min_price' => '100', 'max_price' => '200']));
        self::assertSame('/shop/', CatalogCanonicalUrl::build('/shop/', [
            'min_price' => '300', 'max_price' => '200']));
    }

    public function testCanonicalTagSearchDropsSAndPresentation(): void
    {
        $params = ['s' => 'ایفون ۱۷', 'brand' => 'apple',
            'orderby' => 'price', 'view' => 'list', 'per_page' => '60'];
        self::assertSame('/shop/?brand=apple',
            CatalogCanonicalUrl::canonicalTag('/shop/', $params));
        self::assertSame(['index' => false, 'follow' => true],
            CatalogCanonicalUrl::robots($params));
        self::assertSame(['index' => true, 'follow' => true],
            CatalogCanonicalUrl::robots([]));
        self::assertSame('/product-category/mobile/page/3/?brand=apple',
            CatalogCanonicalUrl::canonicalTag(
                '/product-category/mobile/', ['brand' => 'apple'], 3));
    }

    // ---------------------------------------------------------------
    // Alias redirects (T29): every governing alias, one 301 hop.
    // ---------------------------------------------------------------

    /** @return array{0:AliasRedirects,1:object} */
    private function aliasHarness(array $owners = [], array $assigned = []): array
    {
        $state = new class {
            /** @var array<string,mixed> */
            public array $options = [];
            /** @var list<array{0:string,1:int}> */
            public array $redirects = [];
            /** @var list<string> */
            public array $logs = [];
        };
        $alias = new AliasRedirects([
            'slug_owners' => static fn (): array => $owners,
            'assigned_slug' => static fn (string $key): ?string => $assigned[$key] ?? null,
            'home_url' => static fn (string $path): string => 'https://www.jaamstore.ir' . $path,
            'get_option' => static fn (string $name, mixed $default = null): mixed =>
                $state->options[$name] ?? $default,
            'update_option' => static function (string $name, mixed $value) use ($state): void {
                $state->options[$name] = $value;
            },
            'redirect' => static function (string $url, int $status) use ($state): void {
                $state->redirects[] = [$url, $status];
            },
            'logger' => static function (string $message) use ($state): void {
                $state->logs[] = $message;
            },
        ]);
        return [$alias, $state];
    }

    public function testEveryAliasRedirects301ToCanonical(): void
    {
        foreach (AliasRedirects::PAIRS as $key => [$aliasSlug, $canonical]) {
            [$alias, $state] = $this->aliasHarness();
            $_SERVER['REQUEST_METHOD'] = 'GET';
            $_SERVER['REQUEST_URI'] = '/' . rawurlencode($aliasSlug) . '/';
            $_GET = [];
            $target = $alias->handle();
            self::assertSame('https://www.jaamstore.ir/' . $canonical . '/', $target, $key);
            self::assertSame([[$target, 301]], $state->redirects, $key);
        }
    }

    public function testAliasPreservesWhitelistedQueryOnlyAndSlashInOneHop(): void
    {
        [$alias, $state] = $this->aliasHarness();
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/my-account'; // no trailing slash
        $_GET = ['brand' => 'apple', 'utm_source' => 'x', 'q' => 'no'];
        self::assertSame('https://www.jaamstore.ir/my_account/?brand=apple',
            $alias->handle());
        self::assertCount(1, $state->redirects);
    }

    public function testAliasOnlyGetHeadAndCanonicalNeverRedirects(): void
    {
        [$alias, $state] = $this->aliasHarness();
        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/وبلاگ/';
        $_GET = [];
        self::assertNull($alias->handle());
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/blog/';
        self::assertNull($alias->handle());
        self::assertSame([], $state->redirects);
    }

    public function testPersianPageBecomesCanonicalDirectionFlips(): void
    {
        [$alias] = $this->aliasHarness(['وبلاگ' => ['page']]);
        $resolved = $alias->resolve('blog');
        self::assertTrue($resolved['active']);
        self::assertSame('blog', $resolved['alias']);
        self::assertSame('وبلاگ', $resolved['canonical']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/blog/';
        $_GET = [];
        self::assertSame('https://www.jaamstore.ir/وبلاگ/', $alias->handle());
    }

    public function testWooAssignedAccountSlugIsCanonical(): void
    {
        // Live reality: Woo account page slug is my-account.
        [$alias] = $this->aliasHarness(
            ['my-account' => ['page']], ['my_account' => 'my-account']);
        $resolved = $alias->resolve('my_account');
        self::assertTrue($resolved['active']);
        self::assertSame('my_account', $resolved['alias']);
        self::assertSame('my-account', $resolved['canonical']);
    }

    public function testCollisionNeverShadowsRealContent(): void
    {
        [$alias, $state] = $this->aliasHarness([
            'وبلاگ' => ['page'], 'blog' => ['page'],
            'مقایسه' => ['term'],
        ]);
        self::assertFalse($alias->resolve('blog')['active']);
        self::assertNotNull($alias->resolve('blog')['collision']);
        self::assertFalse($alias->resolve('compare')['active']);
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/وبلاگ/';
        $_GET = [];
        self::assertNull($alias->handle());
        self::assertSame([], $state->redirects);
        $reasons = array_column($alias->collisions(), 'key');
        self::assertContains('blog', $reasons);
        self::assertContains('compare', $reasons);
    }

    public function testSavePageWithAliasSlugDisablesAndReports(): void
    {
        [$alias, $state] = $this->aliasHarness(['وبلاگ' => ['page']]);
        $alias->onSavePage(7, (object) ['post_name' => 'وبلاگ']);
        self::assertContains('وبلاگ',
            $state->options[AliasRedirects::DISABLED_OPTION]);
        self::assertArrayHasKey(AliasRedirects::COLLISION_OPTION, $state->options);
    }

    public function testFlushOnlyOnMapVersionChange(): void
    {
        [$alias, $state] = $this->aliasHarness();
        self::assertTrue($alias->maybeFlush());
        self::assertSame(AliasRedirects::mapHash(),
            $state->options[AliasRedirects::HASH_OPTION]);
        self::assertFalse($alias->maybeFlush());
    }

    public function testRewritePatternCoversRawAndEncodedPersian(): void
    {
        $pattern = '#' . AliasRedirects::rulePattern('وبلاگ') . '#u';
        self::assertSame(1, preg_match($pattern, 'وبلاگ/'));
        self::assertSame(1, preg_match($pattern, rawurlencode('وبلاگ')));
        self::assertSame(0, preg_match($pattern, 'وبلاگ/extra'));
        self::assertSame(0, preg_match(
            '#' . AliasRedirects::rulePattern('product-category') . '#',
            'product-category/mobile'));
    }

    // ---------------------------------------------------------------
    // Catalog health display (tools tab + T16 display side)
    // ---------------------------------------------------------------

    public function testHealthSnapshotProgressPersianAndDrift(): void
    {
        $snapshot = CatalogHealth::snapshot(
            ['done' => 1240, 'total' => 3000, 'finished' => false,
                'started_at' => 1700000000, 'lock_token' => 'x'],
            ['missing' => 2, 'orphan' => 1, 'stale' => 3,
                'checked' => 752, 'started_at' => 1700000000, 'duration' => 4],
            [['product_id' => 11, 'code' => 'manual_brand_invalid']],
            [['product_id' => 12, 'title' => 'گوشی نمونه']],
            1,
            [['key' => 'blog', 'label' => 'مجله', 'alias' => 'وبلاگ',
                'canonical' => 'blog', 'reason' => 'برخورد آزمایشی']],
        );
        self::assertTrue($snapshot['backfill']['running']);
        self::assertSame(41, $snapshot['backfill']['percent']);
        $html = CatalogHealth::html($snapshot);
        self::assertStringContainsString('ایندکس کاتالوگ: ۱٬۲۴۰ از ۳٬۰۰۰ محصول', $html);
        self::assertStringContainsString('۴۱٪', $html);
        self::assertStringContainsString('data-jaam-health-running="1"', $html);
        self::assertStringContainsString('برند دستی نامعتبر', $html);
        self::assertStringContainsString('گوشی نمونه', $html);
        self::assertStringContainsString('post=12&amp;action=edit', $html);
        self::assertStringContainsString('برخورد آزمایشی', $html);
        self::assertStringNotContainsString('هنوز وجود ندارد', $html);
    }

    public function testHealthFinishedAndHealthyStates(): void
    {
        $snapshot = CatalogHealth::snapshot(
            ['done' => 6, 'total' => 6, 'finished' => true, 'started_at' => 1],
            ['missing' => 0, 'orphan' => 0, 'stale' => 0, 'checked' => 6,
                'started_at' => 1700000000, 'duration' => 1],
            [], [], 0, []);
        $html = CatalogHealth::html($snapshot);
        self::assertStringContainsString('بازسازی تمام شده است', $html);
        self::assertStringContainsString('همه‌چیز سالم بود', $html);
        self::assertStringContainsString('برند همه محصولات مشخص است', $html);
    }

    public function testBrandWarningsMapShapeAccepted(): void
    {
        $issues = CatalogHealth::brandIssues(
            [5 => ['manual_brand_conflict', 'ambiguous']], []);
        self::assertCount(1, $issues);
        self::assertCount(2, $issues[0]['labels']);
    }

    // ---------------------------------------------------------------
    // Governing manual brand metabox (T06 remaining)
    // ---------------------------------------------------------------

    public function testMetaboxWritesOnlyGoverningBrandTermId(): void
    {
        $html = Product::render([
            '_jaam_brand_term_id' => 42,
            '_brand_term_options' => [42 => 'اپل', 43 => 'سامسونگ'],
            '_jaam_brand_key' => 'apple',
        ]);
        self::assertStringContainsString('name="jaam_meta[_jaam_brand_term_id]"', $html);
        self::assertStringContainsString('value="42" selected', $html);
        self::assertStringContainsString('اپل', $html);
        // Legacy key is never an input again.
        self::assertStringNotContainsString('jaam_meta[_jaam_brand_key]', $html);
    }

    public function testMetaboxLegacyBrandWarnsReadOnly(): void
    {
        $html = Product::render([
            '_jaam_brand_term_id' => 0,
            '_brand_term_options' => [42 => 'اپل'],
            '_jaam_brand_key' => 'apple',
        ]);
        self::assertStringContainsString('برند قدیمی', $html);
        self::assertStringContainsString('فقط خوانده می‌شود', $html);
        self::assertStringNotContainsString('jaam_meta[_jaam_brand_key]', $html);
    }

    public function testBrandTermIdRegisteredAndValidated(): void
    {
        self::assertTrue(MetaRegistry::has('_jaam_brand_term_id'));
        self::assertContains('_jaam_brand_term_id',
            MetaRegistry::keysFor('product'));
        $ok = MetaRegistry::validate('_jaam_brand_term_id', '42');
        self::assertTrue($ok['ok']);
        self::assertSame(42, $ok['value']);
        self::assertNull(MetaRegistry::validate('_jaam_brand_term_id', '')['value']);
        self::assertFalse(MetaRegistry::validate('_jaam_brand_term_id', '-1')['ok']);
        self::assertFalse(MetaRegistry::validate('_jaam_brand_term_id', 'apple')['ok']);
    }

    // ---------------------------------------------------------------
    // WP-CLI (T16)
    // ---------------------------------------------------------------

    public function testCliStatusReindexReconcileCountedPersian(): void
    {
        $lines = [];
        $backfill = new class {
            public int $chunks = 0;
            /** @return array<string,mixed> */
            public function status(): array
            {
                return ['done' => 6, 'total' => 6, 'finished' => true,
                    'running' => false];
            }
            /** @return array<string,mixed> */
            public function start(): array
            {
                return ['started' => true, 'finished' => false];
            }
            /** @return array<string,mixed> */
            public function runChunk(array $config = []): array
            {
                $this->chunks++;
                return ['done' => 6, 'total' => 6,
                    'finished' => $this->chunks >= 2, 'locked' => false];
            }
        };
        $service = new class($backfill) {
            public function __construct(private object $backfill) {}
            public function backfill(): object { return $this->backfill; }
            public function reconciler(): object
            {
                return new class {
                    /** @return array<string,int> */
                    public function reconcile(array $config = []): array
                    {
                        return ['missing' => 1, 'orphan' => 0, 'stale' => 2,
                            'checked' => 6, 'started_at' => 1, 'duration' => 3];
                    }
                };
            }
            /** @return array<string,mixed> */
            public function config(): array { return []; }
        };
        $cli = new CatalogCliCommand(
            static fn (): object => $service,
            static function (string $line) use (&$lines): void { $lines[] = $line; });
        $cli->status();
        $cli->reindex([], ['batch' => '100']);
        $cli->reconcile();
        $joined = implode("\n", $lines);
        self::assertStringContainsString('۶ از ۶ محصول', $joined);
        self::assertStringContainsString('بازسازی ایندکس تمام شد', $joined);
        self::assertStringContainsString('گمشده ۱', $joined);
        self::assertStringContainsString('--batch', $joined);
    }
}
