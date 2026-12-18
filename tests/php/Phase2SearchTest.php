<?php
declare(strict_types=1);

use JaamStore\Admin\Panel;
use JaamStoreCore\Support\ProductSearch;
use PHPUnit\Framework\TestCase;

/**
 * Phase-2 fix round 1 (SEO/perf audit §7): picker search must ask
 * WordPress for ids only (fields=ids / id=>name), fetch titles once
 * for the capped id list with cache priming off, and never query
 * for a sub-minimum-length type-ahead. The get_posts/get_terms
 * doubles below capture every args array Panel actually sends, so
 * reverting to full-object queries turns this suite red.
 */

require_once __DIR__ . '/wp-stubs.php';
require_once dirname(__DIR__, 2)
    . '/wp-content/plugins/jaamstore-core/src/Support/ProductSearch.php';
require_once dirname(__DIR__, 2)
    . '/wp-content/themes/jaamstore/inc/Admin/CoreOptions.php';
require_once dirname(__DIR__, 2)
    . '/wp-content/themes/jaamstore/inc/Admin/FieldRenderer.php';
require_once dirname(__DIR__, 2)
    . '/wp-content/themes/jaamstore/inc/Admin/Panel.php';

if (!function_exists('get_posts')) {
    /** @return mixed ids list, or post objects for the title fetch */
    function get_posts(array $args = []): mixed
    {
        $GLOBALS['jaam_search_test_calls'][] = $args;
        // Fix round 4 (C): per-test handler override (e.g. title
        // hits filling the cap) without redefining the stub.
        $handler = $GLOBALS['jaam_search_test_handler'] ?? null;
        if (is_callable($handler)) {
            return $handler($args);
        }
        if (isset($args['post__in'])) {
            return array_map(
                static fn (int $id): object => (object) [
                    'ID' => $id, 'post_title' => 'محصول ' . $id,
                ],
                $args['post__in'],
            );
        }
        if (array_key_exists('post_parent', $args)) {
            // post_parent-sensitive (r8 QA mutation lock):
            // a negative parent has no children in WP, so
            // absint->intval in VariationBulkGuard goes red.
            return (int) $args['post_parent'] > 0 ? [11] : [];
        }
        if ('product_variation' === ($args['post_type'] ?? '')) {
            // Variation SKU hits as id=>parent: 9 duplicates a
            // product-SKU hit, 11 is only reachable via variation.
            return [71 => 9, 72 => 11];
        }
        if (isset($args['meta_query'])) {
            return [7, 9]; // SKU hits, 7 duplicates a title hit
        }
        return [5, 7];
    }
}
if (!function_exists('get_terms')) {
    /** @return array<int,string> id=>name when fields asks for it */
    function get_terms(array $args = []): array
    {
        $GLOBALS['jaam_search_test_calls'][] = $args;
        return [3 => 'گوشی', 4 => 'ساعت'];
    }
}

final class Phase2SearchTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['jaam_search_test_calls'] = [];
        // Fix round 2: picker results are transient-cached; each
        // test starts cold so query-shape assertions stay honest.
        $GLOBALS['jaam_test_transients'] = [];
    }

    public function testMinLengthBlocksOneCharacterQueries(): void
    {
        self::assertSame([], ProductSearch::variants(''));
        self::assertSame([], ProductSearch::variants('  '));
        self::assertSame([], ProductSearch::variants('گ')); // 1 char, 2 bytes
        self::assertSame([], ProductSearch::variants('a'));
        self::assertSame(['گو'], ProductSearch::variants('گو'));
        self::assertSame(['ab'], ProductSearch::variants('ab'));
        // Panel short-circuits before any database call.
        self::assertSame([], Panel::searchItems('گ', 'product'));
        self::assertSame([], Panel::searchItems('a', 'category'));
        self::assertSame([], $GLOBALS['jaam_search_test_calls']);
    }

    public function testVariantsNormalisePersianAndDedupe(): void
    {
        self::assertSame(
            ['مي‌شود ۱۷', 'می شود 17'],
            ProductSearch::variants('مي‌شود ۱۷'),
        );
        self::assertSame(['گوشی'], ProductSearch::variants('گوشی'));
        self::assertSame('می شود 17', Panel::normalizeFaQuery('مي‌شود ۱۷'));
    }

    public function testQueryArgsAreIdsOnlyWithoutCachePriming(): void
    {
        foreach ([ProductSearch::titleQueryArgs('گوشی'),
                  ProductSearch::skuQueryArgs('SKU-1')] as $args) {
            self::assertSame('ids', $args['fields']);
            self::assertTrue($args['no_found_rows']);
            self::assertFalse($args['update_post_meta_cache']);
            self::assertFalse($args['update_post_term_cache']);
            self::assertSame(ProductSearch::LIMIT, $args['posts_per_page']);
        }
        self::assertSame(
            'id=>name',
            ProductSearch::categoryQueryArgs('گوشی')['fields'],
        );
        $fetch = ProductSearch::titleFetchArgs([5, 7]);
        self::assertSame([5, 7], $fetch['post__in']);
        self::assertFalse($fetch['update_post_meta_cache']);
        self::assertFalse($fetch['update_post_term_cache']);
        self::assertArrayNotHasKey('fields', $fetch);
    }

    public function testPanelProductSearchMergesIdsAndFetchesTitlesOnce(): void
    {
        $items = Panel::searchItems('گوشی', 'product');
        self::assertSame(
            [
                ['id' => 5, 'title' => 'محصول 5', 'type' => 'product'],
                ['id' => 7, 'title' => 'محصول 7', 'type' => 'product'],
                ['id' => 9, 'title' => 'محصول 9', 'type' => 'product'],
                ['id' => 11, 'title' => 'محصول 11', 'type' => 'product'],
            ],
            $items,
        );
        $calls = $GLOBALS['jaam_search_test_calls'];
        // Title ids + SKU ids + variation-SKU parents + one fetch.
        self::assertCount(4, $calls);
        self::assertSame('ids', $calls[0]['fields']);
        self::assertSame('ids', $calls[1]['fields']);
        self::assertSame('product_variation', $calls[2]['post_type']);
        self::assertSame('id=>parent', $calls[2]['fields']);
        self::assertSame([5, 7, 9, 11], $calls[3]['post__in']);
    }

    public function testVariationSkuOnlyFindsParentProduct(): void
    {
        // T12: title + product-SKU miss, variation SKU hits; the
        // parent product (not the variation) is the picker row.
        $GLOBALS['jaam_search_test_handler'] = static function (array $args): mixed {
            if (isset($args['post__in'])) {
                return array_map(
                    static fn (int $id): object => (object) [
                        'ID' => $id, 'post_title' => 'محصول ' . $id,
                    ],
                    $args['post__in'],
                );
            }
            if ('product_variation' === ($args['post_type'] ?? '')) {
                return [71 => 42, 72 => 42, 73 => 0];
            }
            return [];
        };
        try {
            $items = Panel::searchItems('VAR-SKU-1', 'product');
        } finally {
            $GLOBALS['jaam_search_test_handler'] = null;
        }
        self::assertSame(
            [['id' => 42, 'title' => 'محصول 42', 'type' => 'product']],
            $items,
        );
        $args = ProductSearch::variationSkuQueryArgs('VAR-SKU-1');
        self::assertSame('publish', $args['post_status']);
        self::assertFalse($args['update_post_meta_cache']);
        self::assertSame('_sku', $args['meta_query'][0]['key']);
        self::assertSame([42], ProductSearch::parentIds([71 => 42, 72 => '42', 73 => 0, 74 => -1]));
    }

    public function testPanelCategorySearchUsesIdNameMap(): void
    {
        $items = Panel::searchItems('گوشی', 'category');
        self::assertSame(
            [
                ['id' => 3, 'title' => 'گوشی', 'type' => 'category'],
                ['id' => 4, 'title' => 'ساعت', 'type' => 'category'],
            ],
            $items,
        );
        self::assertSame(
            'id=>name',
            $GLOBALS['jaam_search_test_calls'][0]['fields'],
        );
    }

    public function testMergeIdsCapsAndDedupes(): void
    {
        self::assertSame([1, 2, 3], ProductSearch::mergeIds([[1, 2], [2, 3, 0, -1]]));
        $many = ProductSearch::mergeIds([range(1, 50)]);
        self::assertCount(ProductSearch::LIMIT, $many);
        self::assertSame(range(1, ProductSearch::LIMIT), $many);
    }
}
