<?php
/**
 * تست یکپارچه فاز ۵ روی هارنس وردپرس جعلی:
 * متاهای ایندکس featured/on_sale، کوئری‌های source/include موتور، برندهای
 * خودکار صفحه اصلی و خانواده‌های دسته‌ها.
 *
 * @package JaamStore\Tests\Integration
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Integration;

use JaamStore\Catalog\CategoryTree;
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\ProductAdapter;
use JaamStore\Homepage\HomepageResolver;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/FakeWordPress.php';

final class Phase5CatalogTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		jaam_fake_reset_state();
		$this->reset_adapter_memo();
		$this->seed_terms();
		$this->seed_products();
	}

	private function reset_adapter_memo(): void {
		if ( class_exists( ProductAdapter::class ) ) {
			$prop = new \ReflectionProperty( ProductAdapter::class, 'indexed_in_request' );
			$prop->setAccessible( true );
			$prop->setValue( null, [] );
		}
	}

	private function seed_terms(): void {
		$GLOBALS['jaam_fake_terms'] = [
			1 => [ 'term_id' => 1, 'slug' => 'mobile-phone', 'name' => 'موبایل', 'parent' => 0, 'count' => 1 ],
			2 => [ 'term_id' => 2, 'slug' => 'apple-phone', 'name' => 'گوشی اپل', 'parent' => 1, 'count' => 2 ],
			3 => [ 'term_id' => 3, 'slug' => 'samsung-phone', 'name' => 'گوشی سامسونگ', 'parent' => 1, 'count' => 3 ],
			4 => [ 'term_id' => 4, 'slug' => 'watch', 'name' => 'ساعت هوشمند', 'parent' => 0, 'count' => 4 ],
		];
	}

	private function seed_products(): void {
		$products = [
			201 => new \JaamFakeWCProduct(
				[
					'id' => 201, 'name' => 'آیفون ۱۵', 'slug' => 'iphone-15',
					'price' => '50000000', 'regular_price' => '50000000',
					'category_ids' => [ 2 ], 'featured' => true,
					'attributes' => [ [ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'اپل' ] ] ],
				]
			),
			202 => new \JaamFakeWCProduct(
				[
					'id' => 202, 'name' => 'گلکسی A55', 'slug' => 'galaxy-a55',
					'price' => '18000000', 'regular_price' => '22000000', 'sale_price' => '18000000',
					'category_ids' => [ 3 ],
					'is_on_sale' => true,
					'attributes' => [ [ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'سامسونگ' ] ] ],
				]
			),
			203 => new \JaamFakeWCProduct(
				[
					'id' => 203, 'name' => 'ردمی نوت ۱۳', 'slug' => 'redmi-note-13',
					'price' => '9000000', 'regular_price' => '9000000',
					'category_ids' => [ 2 ],
					'attributes' => [ [ 'name' => 'برند', 'taxonomy' => 'pa_brand', 'terms' => [ 'شیائومی' ] ] ],
				]
			),
		];
		$base_ts = 1700000000;
		foreach ( $products as $id => $product ) {
			$GLOBALS['jaam_test_products'][ $id ] = $product;
			jaam_fake_add_post( $id, 'product', 'publish', (string) $product->get_slug(), $base_ts + $id * 100, (array) $product->get_category_ids() );
			ProductAdapter::index_product_by_id( $id );
		}
	}

	private function ids_of( array $result ): array {
		return array_map( static fn( $p ) => (int) $p['id'], (array) ( $result['products'] ?? [] ) );
	}

	public function test_index_writes_featured_and_sale_metas(): void {
		self::assertSame( '1', get_post_meta( 201, '_jaam_featured', true ) );
		self::assertSame( '0', get_post_meta( 201, '_jaam_on_sale', true ) );
		self::assertSame( '1', get_post_meta( 202, '_jaam_on_sale', true ) );
		self::assertSame( '0', get_post_meta( 203, '_jaam_featured', true ) );
	}

	public function test_source_featured_query(): void {
		$result = CollectionQuery::query( [ 'source' => 'featured' ] );
		self::assertSame( [ 201 ], $this->ids_of( $result ) );
		self::assertSame( 1, $result['total'] );
	}

	public function test_source_sale_query(): void {
		$result = CollectionQuery::query( [ 'source' => 'sale' ] );
		self::assertSame( [ 202 ], $this->ids_of( $result ) );
	}

	public function test_include_preserves_admin_order(): void {
		$result = CollectionQuery::query( [ 'include' => [ 203, 201 ] ] );
		self::assertSame( [ 203, 201 ], $this->ids_of( $result ) );
		self::assertSame( 2, $result['total'] );
	}

	public function test_auto_brands_use_mobile_children_with_short_labels(): void {
		$homepage = [
			'sections_order' => [],
			'slides' => [],
			'side_banners' => [],
			'category_row' => [ 'enabled' => 1, 'mode' => 'manual', 'items' => [] ],
			'rail1' => [ 'enabled' => 1, 'title' => '', 'icon' => '', 'url' => '', 'count' => 12, 'source' => 'featured', 'category_id' => 0, 'manual_ids' => [] ],
			'decision' => [ 'enabled' => 1, 'compare' => [], 'price' => [] ],
			'brands' => [ 'enabled' => 1, 'title' => 'برندها', 'url' => '/categories', 'mode' => 'auto', 'parent_category_id' => 0, 'items' => [] ],
			'rail2' => [ 'enabled' => 1, 'title' => '', 'icon' => '', 'url' => '', 'count' => 12, 'source' => 'featured', 'category_id' => 0, 'manual_ids' => [] ],
			'magazine' => [ 'enabled' => 1, 'title' => '', 'count' => 3, 'category_id' => 0, 'url' => '/blog' ],
			'benefits' => [],
		];
		$resolved = HomepageResolver::resolve( $homepage );
		$labels = array_column( $resolved['brands']['items'], 'label' );
		self::assertSame( [ 'اپل', 'سامسونگ' ], $labels );
	}

	public function test_category_families_aggregate_counts(): void {
		$families = CategoryTree::families();
		self::assertCount( 2, $families );
		// موبایل: ۱ + اپل ۲ + سامسونگ ۳ = ۶؛ ساعت: ۴.
		self::assertSame( 6, $families[0]['count'] );
		self::assertSame( 4, $families[1]['count'] );
		self::assertCount( 2, $families[0]['children'] );
	}
}
