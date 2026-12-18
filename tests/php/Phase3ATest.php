<?php
declare(strict_types=1);

use JaamStoreCore\Catalog\AttributeCapacity;
use JaamStoreCore\Catalog\AttributeMapper;
use JaamStoreCore\Catalog\BackfillRunner;
use JaamStoreCore\Catalog\BackfillState;
use JaamStoreCore\Catalog\BrandResolver;
use JaamStoreCore\Catalog\DtoMetaDecoder;
use JaamStoreCore\Catalog\DtoPrice;
use JaamStoreCore\Catalog\DtoProductAdapter;
use JaamStoreCore\Catalog\IndexBuilder;
use JaamStoreCore\Catalog\IndexHooks;
use JaamStoreCore\Catalog\IndexInMemoryDb;
use JaamStoreCore\Catalog\IndexQueue;
use JaamStoreCore\Catalog\IndexSchema;
use JaamStoreCore\Catalog\IndexSource;
use JaamStoreCore\Catalog\IndexWriter;
use JaamStoreCore\Catalog\SelfHealReconciler;
use JaamStoreCore\Catalog\SelfHealService;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/wp-stubs.php';
// Explicit builder-A file list (parallel builders own other
// Catalog files; loading theirs here would couple the suites).
foreach (['DtoBrand', 'DtoPrice', 'DtoBadge', 'DtoImage', 'DtoProductCard',
    'DtoProductSummary', 'DtoProductDetail', 'DtoMetaDecoder',
    'AttributeCapacity', 'AttributeMapper', 'BrandAliases', 'BrandResolver',
    'DtoProductAdapter', 'DtoCatalogProvider', 'IndexSchema', 'IndexDb', 'IndexWpdb',
    'IndexInMemoryDb', 'IndexHash', 'IndexTokenizer', 'IndexBuilder',
    'IndexSource', 'IndexWriter', 'IndexQueue', 'IndexHooks',
    'IndexWooSource', 'IndexService', 'BackfillState', 'BackfillWpState',
    'BackfillScheduler', 'BackfillRunner', 'SelfHealService',
    'SelfHealReconciler'] as $class) {
    require_once __DIR__ . '/../../wp-content/plugins/jaamstore-core/src/Catalog/'
        . $class . '.php';
}

/** In-memory product source fake (no live WP). */
final class Phase3AFakeSource implements IndexSource
{
    /** @var array<int,array<string,mixed>> */
    public array $products = [];
    /** @var array<int,int> variation id => parent id */
    public array $parents = [];

    public function product(int $productId): ?array
    {
        return $this->products[$productId] ?? null;
    }

    public function publishedIdsAfter(int $cursor, int $limit): array
    {
        $ids = [];
        foreach ($this->products as $id => $p) {
            if ($id > $cursor && 'publish' === ($p['status'] ?? '')) {
                $ids[] = $id;
            }
        }
        sort($ids);
        return array_slice($ids, 0, $limit);
    }

    public function publishedCount(): int
    {
        return count(array_filter($this->products,
            static fn (array $p): bool => 'publish' === ($p['status'] ?? '')));
    }

    public function parentId(int $productId): int
    {
        return $this->parents[$productId] ?? $productId;
    }

    public function productIdsForTerm(string $taxonomy, int $termId, int $limit = 500): array
    {
        $ids = [];
        foreach ($this->products as $id => $p) {
            foreach ((array) ($p['categories'] ?? []) as $cat) {
                if ((int) ($cat['id'] ?? 0) === $termId) {
                    $ids[] = $id;
                }
            }
        }
        return array_slice($ids, 0, $limit);
    }
}

final class Phase3AFakeState implements BackfillState
{
    public array $state = [];

    public function read(): array
    {
        return $this->state;
    }

    public function write(array $state): void
    {
        $this->state = $state;
    }
}

/**
 * Phase 3 builder A: JS-P3-T01..T15 core (typed index, DTO,
 * brand, mapper, backfill, hooks, self-heal, meta decoder).
 */
final class Phase3ATest extends TestCase
{
    /** @param array<string,mixed> $overrides @return array<string,mixed> */
    private function product(array $overrides = []): array
    {
        return array_merge([
            'id' => 1, 'slug' => 'galaxy-a56', 'url' => 'https://example.test/p/1',
            'title' => 'گوشی سامسونگ گلکسی A56 ظرفیت 256 گیگ',
            'short_name' => '', 'type' => 'simple', 'status' => 'publish',
            'visibility' => 'visible', 'sku' => 'SM-A566',
            'price' => 20000000, 'regular_price' => 25000000,
            'stock_status' => 'instock', 'inquiry' => false,
            'image' => ['src' => 'https://example.test/a.jpg', 'srcset' => '', 'alt' => 'a'],
            'rating_avg' => 4.5, 'rating_count' => 12, 'total_sales' => 30,
            'date_created_gmt' => '2026-01-01 10:00:00',
            'date_modified_gmt' => '2026-01-02 10:00:00',
            'categories' => [['id' => 10, 'slug' => 'mobile', 'name' => 'موبایل',
                'ancestors' => [['id' => 5, 'slug' => 'digital', 'name' => 'کالای دیجیتال']]]],
            'attributes' => [
                ['slug' => 'pa_storage', 'name' => 'حافظه داخلی', 'taxonomy' => true,
                    'terms' => [['slug' => '256gb', 'name' => '256 گیگ', 'term_id' => 21, 'term_order' => 0]]],
                ['slug' => 'pa_ram', 'name' => 'حافظه رم', 'taxonomy' => true,
                    'terms' => [['slug' => '8gb', 'name' => '8 گیگ', 'term_id' => 22, 'term_order' => 0]]],
                ['slug' => 'pa_color', 'name' => 'رنگ', 'taxonomy' => true,
                    'terms' => [['slug' => 'black', 'name' => 'مشکی', 'term_id' => 23, 'term_order' => 0]]],
            ],
            'brand_terms' => [], 'manual_brand' => null,
            'colors_meta' => [['name' => 'مشکی', 'hex' => '#111111']],
            'specs_meta' => [], 'warranty' => '۱۸ ماه', 'included_items' => ['کابل'],
            'variations' => [],
        ], $overrides);
    }

    // ---- T04 capacity parser ----
    public function testCapacityParser(): void
    {
        self::assertSame(262144, AttributeCapacity::parse('256 گیگ'));
        self::assertSame(262144, AttributeCapacity::parse('۲۵۶ گیگابایت'));
        self::assertSame(1048576, AttributeCapacity::parse('1TB'));
        self::assertSame(1048576, AttributeCapacity::parse('۱ ترابایت'));
        self::assertSame(524288, AttributeCapacity::parse('512GB'));
        self::assertSame(8192, AttributeCapacity::parse('8'));
        self::assertSame(512, AttributeCapacity::parse('512 مگ'));
        self::assertNull(AttributeCapacity::parse('نامشخص'));
        self::assertNull(AttributeCapacity::parse('—'));
        self::assertNull(AttributeCapacity::parse('0 گیگ'));
        self::assertSame(['ram' => 8192, 'storage' => 262144],
            AttributeCapacity::parsePair('8/256'));
        self::assertSame(['ram' => 12288, 'storage' => 524288],
            AttributeCapacity::parsePair('۱۲/۵۱۲'));
        self::assertSame(['ram' => null, 'storage' => 262144],
            AttributeCapacity::parsePair('256/256'));
        self::assertSame('۲۵۶ گیگابایت', AttributeCapacity::label(262144));
        self::assertSame('۱ ترابایت', AttributeCapacity::label(1048576));
    }

    // ---- T02 meta decoder fuzz ----
    public function testMetaDecoderNeverThrows(): void
    {
        $logs = [];
        $decoder = new DtoMetaDecoder(static function (int $id, string $key) use (&$logs): void {
            $logs[] = [$id, $key];
        });
        self::assertSame([], $decoder->decodeArray('{"broken":', 7, '_jaam_colors'));
        self::assertSame([], $decoder->decodeArray(42, 7, '_jaam_colors'));
        self::assertSame([], $decoder->decodeArray(null, 7, '_jaam_colors'));
        self::assertSame([], $decoder->decodeArray("bad\x00byte", 7, '_jaam_colors'));
        self::assertSame([], $decoder->decodeArray("\xC3\x28", 7, '_jaam_colors')); // invalid UTF-8
        self::assertSame([], $decoder->decodeArray(str_repeat('x', 300000), 7, '_jaam_colors'));
        $deep = $v = [];
        for ($i = 0; $i < 15; $i++) {
            $v = [$v];
        }
        self::assertSame([], $decoder->decodeArray($v, 7, '_jaam_colors'));
        // Serialized object payload: never instantiated.
        $payload = 'O:8:"stdClass":1:{s:1:"x";i:1;}';
        self::assertSame([], $decoder->decodeArray($payload, 7, '_jaam_colors'));
        $nested = serialize([['name' => 'مشکی', 'hex' => '#000000'], new stdClass()]);
        $colors = $decoder->decodeColors($nested, 7);
        self::assertSame([['name' => 'مشکی', 'hex' => '#000000']], $colors);
        // Healthy sibling rows survive broken ones.
        $mixed = [['name' => 'سفید', 'hex' => '#ffffff'], 'junk',
            ['name' => '', 'hex' => 'red'], ['name' => 'آبی', 'hex' => '#0000ff']];
        self::assertCount(2, $decoder->decodeColors($mixed, 7));
        self::assertSame(
            [['group' => 'سایر مشخصات', 'key' => 'وزن', 'value' => '۲۰۰ گرم']],
            $decoder->decodeSpecs([['key' => 'وزن', 'value' => '۲۰۰ گرم'], ['key' => '']], 7));
        self::assertNotSame([], $logs); // corruption logged with id+key only
    }

    // ---- T06 brand priority + category regression ----
    public function testBrandPriorityMatrix(): void
    {
        $resolver = new BrandResolver();
        $term = static fn (string $slug, string $name, int $id = 1, int $order = 0): array =>
            ['term_id' => $id, 'slug' => $slug, 'name' => $name, 'term_order' => $order];

        // manual > taxonomy > attribute > title
        $r = $resolver->resolve($term('xiaomi', 'شیائومی') + ['valid' => true],
            [$term('samsung', 'سامسونگ')], [$term('apple', 'اپل')], 'آیفون ۱۷');
        self::assertSame(['xiaomi', 'manual'], [$r['key'], $r['source']]);
        self::assertContains('manual_brand_conflict', $r['warnings']);

        $r = $resolver->resolve(null, [$term('galaxy', 'گلکسی')],
            [$term('apple', 'اپل')], 'آیفون ۱۷');
        self::assertSame(['samsung', 'taxonomy'], [$r['key'], $r['source']]);

        $r = $resolver->resolve(null, [], [$term('اپل', 'اپل')], 'گوشی موبایل');
        self::assertSame(['apple', 'attribute'], [$r['key'], $r['source']]);

        // Invalid manual falls through with a warning.
        $r = $resolver->resolve(['term_id' => 99, 'slug' => '', 'name' => '', 'valid' => false],
            [$term('samsung', 'سامسونگ')], [], 'گوشی');
        self::assertSame('samsung', $r['key']);
        self::assertContains('manual_brand_invalid', $r['warnings']);

        // Title aliases: macbook->apple, galaxy->samsung, poco->xiaomi.
        self::assertSame('apple', $resolver->resolve(null, [], [], 'مک‌بوک ایر M4')['key']);
        self::assertSame('apple', $resolver->resolve(null, [], [], 'MacBook Air')['key']);
        self::assertSame('samsung', $resolver->resolve(null, [], [], 'Galaxy S26')['key']);
        self::assertSame('xiaomi', $resolver->resolve(null, [], [], 'پوکو X6')['key']);
        // Accessory guard + ambiguity + whole-token only.
        $r = $resolver->resolve(null, [], [], 'قاب آیفون ۱۷');
        self::assertNull($r['key']);
        $r = $resolver->resolve(null, [], [], 'قاب آیفون و سامسونگ');
        self::assertSame([null, 'ambiguous'], [$r['key'], $r['source']]);
        self::assertNull($resolver->resolve(null, [], [], 'pineapple juice')['key']);
        // Deterministic tie-break: term_order then term_id.
        $r = $resolver->resolve(null,
            [$term('xiaomi', 'شیائومی', 5, 0), $term('samsung', 'سامسونگ', 3, 0)], [], 'گوشی');
        self::assertSame('samsung', $r['key']);
    }

    public function testCategoryIsNeverBrand(): void
    {
        // Samsung product inside an "Apple" category (T06 regression).
        $product = $this->product([
            'categories' => [['id' => 9, 'slug' => 'apple', 'name' => 'اپل', 'ancestors' => []]],
        ]);
        $built = (new IndexBuilder())->build($product);
        self::assertSame('samsung', $built['row']['brand_key']);
        $card = (new DtoProductAdapter())->card($product);
        self::assertSame('samsung', $card->brand?->key);
        // Category token exists for search, as category type only.
        $categoryTokens = array_filter($built['tokens'],
            static fn (array $t): bool => 'category' === $t['token_type']);
        self::assertNotSame([], $categoryTokens);
    }

    // ---- T03 attribute mapper ----
    public function testAttributeMapperManualWinsAndUnknownKept(): void
    {
        $mapper = new AttributeMapper();
        $attrs = [
            ['slug' => 'pa_brand', 'name' => 'برند', 'taxonomy' => true,
                'terms' => [['slug' => 'samsung', 'name' => 'سامسونگ', 'term_id' => 1, 'term_order' => 0]]],
            ['slug' => 'pa_maker', 'name' => 'سازنده', 'taxonomy' => true,
                'terms' => [['slug' => 'xiaomi', 'name' => 'شیائومی', 'term_id' => 2, 'term_order' => 0]]],
            ['slug' => 'pa_power', 'name' => 'توان خروجی', 'taxonomy' => true,
                'terms' => [['slug' => '20w', 'name' => '۲۰ وات', 'term_id' => 3, 'term_order' => 0]]],
        ];
        $mapped = $mapper->map($attrs, ['attr_brand' => 'pa_maker',
            'spec_groups' => [['title' => 'باتری و شارژ', 'attributes' => [['slug' => 'pa_power']]]]]);
        self::assertSame('pa_maker', $mapped['roles']['brand']['slug']); // manual wins
        $titles = array_column($mapped['spec_groups'], 'title');
        self::assertContains('باتری و شارژ', $titles);
        self::assertContains('سایر مشخصات', $titles); // unknown kept, never dropped
        // Empty groups omitted.
        $mapped = $mapper->map([], ['spec_groups' => [['title' => 'دوربین', 'attributes' => []]]]);
        self::assertSame([], $mapped['spec_groups']);
    }

    // ---- T05 DTO + inquiry invariant ----
    public function testDtoShapesAndInquiryNeverLeaks(): void
    {
        $adapter = new DtoProductAdapter();
        $card = $adapter->card($this->product())->toArray();
        self::assertSame(['id', 'slug', 'url', 'title', 'short_name', 'type', 'brand',
            'price', 'in_stock', 'purchasable', 'image', 'colors', 'rating', 'badges'],
            array_keys($card));
        self::assertSame(['key' => 'samsung', 'label' => 'سامسونگ',
            'source' => 'title', 'count' => 0], $card['brand']);
        self::assertSame(['price_toman' => 20000000, 'regular_price_toman' => 25000000,
            'on_sale' => true, 'is_inquiry' => false], $card['price']);
        self::assertTrue($card['purchasable']);
        self::assertSame([['key' => 'black', 'label' => 'مشکی', 'hex' => '#111111']],
            $card['colors']);

        // Inquiry product WITH a stored Woo price: price nowhere.
        $inquiry = $this->product(['inquiry' => true, 'price' => 99999999,
            'regular_price' => 99999999]);
        $card = $adapter->card($inquiry)->toArray();
        self::assertSame(['price_toman' => null, 'regular_price_toman' => null,
            'on_sale' => false, 'is_inquiry' => true], $card['price']);
        self::assertFalse($card['purchasable']);
        self::assertStringNotContainsString('99999999', (string) json_encode($card));
        $detail = $adapter->detail($inquiry)->toArray();
        self::assertStringNotContainsString('99999999', (string) json_encode($detail));
        $built = (new IndexBuilder())->build($inquiry);
        self::assertNull($built['row']['price_min']);
        self::assertNull($built['row']['price_max']);
        self::assertSame(0, $built['row']['can_order']);
        $inquiryFacets = array_filter($built['facets'],
            static fn (array $f): bool => 'inquiry' === $f['facet_key']);
        self::assertCount(1, $inquiryFacets);

        // PriceDTO invariant by construction.
        self::assertTrue((new DtoPrice(null, 100))->isInquiry);
        self::assertFalse((new DtoPrice(100, 100))->onSale);
        self::assertTrue((new DtoPrice(100, 200))->onSale);
    }

    public function testVariableProductPriceFromAvailableVariations(): void
    {
        $adapter = new DtoProductAdapter();
        $product = $this->product(['type' => 'variable', 'price' => null,
            'regular_price' => null, 'variations' => [
                ['id' => 11, 'price' => 100, 'regular_price' => 100,
                    'stock_status' => 'outofstock', 'purchasable' => true,
                    'attributes' => [['key' => 'pa_storage', 'label' => 'حافظه', 'value' => '256 گیگ']]],
                ['id' => 12, 'price' => 200, 'regular_price' => 300,
                    'stock_status' => 'instock', 'purchasable' => true,
                    'attributes' => [['key' => 'pa_storage', 'label' => 'حافظه', 'value' => '512 گیگ']]],
            ]]);
        $analysis = $adapter->analyze($product);
        self::assertSame(200, $analysis['price_min']); // in-stock pool wins
        self::assertTrue($analysis['purchasable']);
        $built = (new IndexBuilder())->build($product);
        self::assertSame(262144, $built['row']['storage_mb_min']);
        self::assertSame(524288, $built['row']['storage_mb_max']);
        $detail = $adapter->detail($product)->toArray();
        self::assertCount(2, $detail['variations']);
        self::assertFalse($detail['variations'][0]['purchasable']);
    }

    // ---- T01 schema / T07 builder ----
    public function testSchemaShapeAndBuilderRows(): void
    {
        self::assertSame(['jaam_catalog_index', 'jaam_catalog_tokens', 'jaam_catalog_facets'],
            IndexSchema::suffixes());
        $tables = IndexSchema::tables();
        foreach (['brand_order', 'price_order', 'price_desc_order', 'default_order',
            'created_order', 'visibility_order'] as $key) {
            self::assertStringContainsString($key, $tables['jaam_catalog_index']);
        }
        self::assertStringContainsString('KEY lookup', $tables['jaam_catalog_tokens']);
        self::assertStringContainsString('KEY facet_lookup', $tables['jaam_catalog_facets']);
        self::assertSame('shop_jaam_catalog_index',
            IndexSchema::tableNames('shop_')['jaam_catalog_index']);

        $built = (new IndexBuilder())->build($this->product());
        self::assertSame(262144, $built['row']['storage_mb_min']);
        self::assertSame(8192, $built['row']['ram_mb_min']);
        self::assertSame('sma566', $built['row']['sku_norm']);
        $facetKeys = array_column($built['facets'], 'facet_key');
        foreach (['brand', 'storage', 'ram', 'color', 'category'] as $key) {
            self::assertContains($key, $facetKeys);
        }
        // Category ancestors are facet rows too.
        $categoryValues = array_column(array_filter($built['facets'],
            static fn (array $f): bool => 'category' === $f['facet_key']), 'facet_value');
        self::assertContains('5', $categoryValues);
        self::assertContains('10', $categoryValues);
        self::assertLessThanOrEqual(IndexBuilder::MAX_TOKENS, count($built['tokens']));

        // Hidden/draft/private/trash: no row at all.
        foreach ([['visibility' => 'hidden'], ['status' => 'draft'],
            ['status' => 'private'], ['status' => 'trash'], ['status' => 'pending']] as $over) {
            self::assertNull((new IndexBuilder())->build($this->product($over)));
        }
        // Registered extra attribute -> attr:{slug} facet; unregistered -> none.
        $product = $this->product();
        $product['attributes'][] = ['slug' => 'pa_screen', 'name' => 'نمایشگر', 'taxonomy' => true,
            'terms' => [['slug' => 'amoled', 'name' => 'AMOLED', 'term_id' => 31, 'term_order' => 0]]];
        $built = (new IndexBuilder())->build($product,
            ['filter_attributes' => [['slug' => 'screen', 'label' => 'نمایشگر']]]);
        self::assertContains('attr:screen', array_column($built['facets'], 'facet_key'));
        $built = (new IndexBuilder())->build($product);
        self::assertNotContains('attr:screen', array_column($built['facets'], 'facet_key'));
    }

    // ---- T08 writer dedupe/rollback/queue ----
    public function testWriterDedupeAndRollbackAndQueueCoalesce(): void
    {
        $source = new Phase3AFakeSource();
        $source->products[1] = $this->product();
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source);
        self::assertSame('written', $writer->indexProduct(1));
        self::assertSame('skipped', $writer->indexProduct(1)); // dedupe: zero writes
        self::assertSame(1, $db->writes);
        $source->products[1]['title'] = 'عنوان تازه سامسونگ';
        self::assertSame('written', $writer->indexProduct(1));
        self::assertSame(2, $db->writes);
        // Hidden transition deletes the row.
        $source->products[1]['visibility'] = 'hidden';
        self::assertSame('deleted', $writer->indexProduct(1));
        self::assertSame(0, $db->countRows());

        // Injected mid-write failure: previous row survives, error reported.
        $source->products[1] = $this->product();
        self::assertSame('written', $writer->indexProduct(1));
        $hashBefore = $db->rows[1]['source_hash'];
        $db->failOnWrite = $db->writes + 1;
        $source->products[1]['price'] = 123;
        self::assertSame('error', $writer->indexProduct(1));
        self::assertSame($hashBefore, $db->rows[1]['source_hash']);

        // Queue coalesces many hooks into one index run.
        $runs = 0;
        $queue = new IndexQueue(static function () use (&$runs): void {
            $runs++;
        }, static function (): void {
        });
        $queue->enqueue(1);
        $queue->enqueue(1);
        $queue->enqueue(1);
        $queue->flush();
        self::assertSame(1, $runs);
    }

    // ---- T09 backfill resume + lock ----
    public function testBackfillChunkResumeAndLock(): void
    {
        $source = new Phase3AFakeSource();
        for ($i = 1; $i <= 60; $i++) {
            $source->products[$i] = $this->product(['id' => $i]);
        }
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source);
        $state = new Phase3AFakeState();
        $now = 1000000;
        $runner = new BackfillRunner($source, $writer, $state,
            static function () use (&$now): int {
                return $now;
            }, null, 25);
        $runner->start();
        $first = $runner->runChunk();
        self::assertSame(25, $first['ran']);
        self::assertSame(25, $first['cursor_id']);
        // Simulated crash: a fresh runner resumes from the cursor.
        $runner2 = new BackfillRunner($source, $writer, $state,
            static function () use (&$now): int {
                return $now;
            }, null, 25);
        $second = $runner2->runChunk();
        self::assertSame(50, $second['cursor_id']);
        $third = $runner2->runChunk();
        self::assertTrue($third['finished']);
        self::assertSame(60, $db->countRows());
        // Lock: a live lock blocks a concurrent chunk.
        $state->state = ['cursor_id' => 0, 'total' => 60, 'done' => 0,
            'index_version' => 1, 'started_at' => $now,
            'lock_token' => 'other', 'lock_expires' => $now + 60, 'finished' => false];
        $locked = $runner2->runChunk();
        self::assertTrue($locked['locked']);
        self::assertSame(0, $locked['ran']);
        // Expired lock frees itself.
        $state->state['lock_expires'] = $now - 1;
        self::assertGreaterThan(0, $runner2->runChunk()['ran']);
    }

    // ---- T10..T13 hooks ----
    public function testHooksEnqueueParentAndBackfill(): void
    {
        $source = new Phase3AFakeSource();
        $source->products[1] = $this->product();
        $source->parents[11] = 1;
        $indexed = [];
        $removed = [];
        $backfills = 0;
        $queue = new IndexQueue(
            static function (int $id) use (&$indexed): void {
                $indexed[] = $id;
            },
            static function (int $id) use (&$removed): void {
                $removed[] = $id;
            },
            static function () use (&$backfills): void {
                $backfills++;
            });
        $hooks = new IndexHooks($queue, $source);
        $hooks->onVariation(11);            // variation -> parent
        $hooks->onMeta(11, '_price');       // price meta -> parent
        $hooks->onMeta(1, '_unrelated');    // ignored
        $hooks->onObjectTerms(1, 'product_cat');
        $hooks->onObjectTerms(1, 'post_tag'); // ignored taxonomy
        $hooks->onTermChanged('product_cat', 10);
        $hooks->onTermChanged('product_brand', 77); // unknown set -> backfill
        $hooks->onOption('jaamstore_options');      // mapping change -> backfill
        $hooks->onOption('blogname');
        $queue->flush();
        self::assertSame([1], $indexed);   // coalesced to one parent run
        self::assertSame(1, $backfills);   // coalesced too
        $hooks->onTrash(1);
        $queue->flush();
        self::assertSame([1], $removed);
    }

    // ---- T14 self-heal / T15 reconcile ----
    public function testSelfHealAndReconcile(): void
    {
        $source = new Phase3AFakeSource();
        $source->products[1] = $this->product();
        $source->products[2] = $this->product(['id' => 2, 'title' => 'آیفون ۱۷']);
        $db = new IndexInMemoryDb();
        $writer = new IndexWriter($db, $source);
        $scheduled = [];
        $heal = new SelfHealService($db, $source, new DtoProductAdapter(),
            static function (int $id) use (&$scheduled): void {
                $scheduled[] = $id;
            });
        // Missing row: live DTO served now + single index scheduled.
        $card = $heal->liveCard(1);
        self::assertNotNull($card);
        self::assertSame([1], $scheduled);
        self::assertTrue($heal->tablesEmptyWithProducts());
        // Hidden product never served.
        $source->products[3] = $this->product(['id' => 3, 'visibility' => 'hidden']);
        self::assertNull($heal->liveCard(3));

        // Drift: 1 missing (never indexed), 2 stale, 99 orphan.
        $writer->indexProduct(2);
        $db->rows[2]['index_version'] = 0;
        $db->rows[99] = ['product_id' => 99, 'source_hash' => 'x', 'index_version' => 1];
        $reconciler = new SelfHealReconciler($db, $source, $writer);
        $report = $reconciler->reconcile();
        self::assertSame(1, $report['missing']);
        self::assertSame(1, $report['stale']);
        self::assertSame(1, $report['orphan']);
        $second = $reconciler->reconcile();
        self::assertSame([0, 0, 0],
            [$second['missing'], $second['stale'], $second['orphan']]);
    }
}
