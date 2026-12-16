<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Homepage\HomepageResolver;
use PHPUnit\Framework\TestCase;

/**
 * رزولور صفحه اصلی (فاز ۵): ترتیب/فعال بودن بخش‌ها، نگاشت منبع ریل‌ها به
 * پارامترهای CollectionQuery، نرمال‌سازی اسلایدها و بنرهای کناری.
 */
final class HomepageResolverTest extends TestCase {

	private function homepage( array $overrides = [] ): array {
		$base = [
			'sections_order' => [
				[ 'key' => 'hero', 'label' => 'اسلایدر', 'enabled' => 1 ],
				[ 'key' => 'rail1', 'label' => 'ریل اول', 'enabled' => 1 ],
				[ 'key' => 'decision', 'label' => 'تصمیم', 'enabled' => 1 ],
				[ 'key' => 'rail2', 'label' => 'ریل دوم', 'enabled' => 1 ],
			],
			'slides' => [
				[ 'title' => 'آیفون', 'subtitle' => '', 'button_text' => 'مشاهده', 'url' => '/shop', 'icon' => 'smartphone', 'image' => 'store:studio', 'background' => '', 'alt' => '' ],
				[ 'title' => '', 'subtitle' => '', 'button_text' => '', 'url' => '', 'icon' => 'not-a-real-icon', 'image' => '', 'background' => '', 'alt' => '' ],
			],
			'side_banners' => [
				'top' => [ 'title' => 'هدفون', 'mobile_label' => 'ایرپاد', 'image' => 'store:max', 'url' => '/shop', 'background' => '' ],
				'bottom' => [ 'title' => 'ساعت', 'mobile_label' => '', 'image' => 'store:ultra', 'url' => '/shop', 'background' => '' ],
			],
			'category_row' => [
				'enabled' => 1,
				'mode' => 'manual',
				'items' => [
					[ 'label' => 'موبایل', 'url' => '/shop', 'image' => 'store:orange', 'style' => 'orange', 'cord' => 0 ],
				],
			],
			'rail1' => [
				'enabled' => 1, 'title' => 'ویژه', 'icon' => 'zap', 'url' => '/shop',
				'count' => 12, 'source' => 'featured', 'category_id' => 0, 'manual_ids' => [],
			],
			'decision' => [
				'enabled' => 1,
				'compare' => [ 'title' => 'مقایسه', 'text' => '', 'link_text' => 'شروع', 'image1' => 'store:lilac', 'image2' => 'store:sage', 'url' => '/compare' ],
				'price' => [ 'title' => 'قیمت', 'text' => '', 'link_text' => 'مشاهده', 'image' => 'store:galaxy', 'url' => '/daily-price' ],
			],
			'brands' => [ 'enabled' => 1, 'title' => 'برندها', 'url' => '/categories', 'mode' => 'manual', 'parent_category_id' => 0, 'items' => [ [ 'label' => 'اپل', 'url' => '/shop' ] ] ],
			'rail2' => [
				'enabled' => 1, 'title' => 'جانبی', 'icon' => 'sparkles', 'url' => '/shop',
				'count' => 6, 'source' => 'manual', 'category_id' => 0, 'manual_ids' => [ 5, 9 ],
			],
			'magazine' => [ 'enabled' => 1, 'title' => 'مجله', 'count' => 3, 'category_id' => 0, 'url' => '/blog' ],
			'benefits' => [
				[ 'icon' => 'truck', 'title' => 'ارسال', 'text' => '', 'url' => '/faq' ],
			],
		];
		return array_merge( $base, $overrides );
	}

	private function section( array $resolved, string $key ): array {
		foreach ( $resolved['sections'] as $row ) {
			if ( $key === $row['key'] ) {
				return $row;
			}
		}
		self::fail( 'بخش پیدا نشد: ' . $key );
	}

	public function test_section_order_and_own_enabled_flag_merge(): void {
		$resolved = HomepageResolver::resolve( $this->homepage() );
		self::assertSame( [ 'hero', 'rail1', 'decision', 'rail2' ], array_column( $resolved['sections'], 'key' ) );
		self::assertTrue( $this->section( $resolved, 'rail1' )['enabled'] );

		// فلگ enabled خود ریل خاموش است ← بخش در خروجی غیرفعال می‌شود.
		$hp = $this->homepage();
		$hp['rail1']['enabled'] = 0;
		$resolved_off = HomepageResolver::resolve( $hp );
		self::assertFalse( $this->section( $resolved_off, 'rail1' )['enabled'] );
		self::assertTrue( $this->section( $resolved_off, 'hero' )['enabled'] );
	}

	public function test_rail_query_mappings(): void {
		self::assertSame(
			[ 'source' => 'featured', 'limit' => 12 ],
			HomepageResolver::rail_query( [ 'source' => 'featured', 'count' => 12 ] )
		);
		self::assertSame(
			[ 'source' => 'sale', 'limit' => 8 ],
			HomepageResolver::rail_query( [ 'source' => 'sale', 'count' => 8 ] )
		);
		self::assertSame(
			[ 'include' => [ 5, 9 ], 'limit' => 6 ],
			HomepageResolver::rail_query( [ 'source' => 'manual', 'count' => 6, 'manual_ids' => [ 5, 9 ] ] )
		);
		self::assertSame(
			[ 'sort' => 'new', 'limit' => 10, 'category' => '7' ],
			HomepageResolver::rail_query( [ 'source' => 'latest_category', 'count' => 10, 'category_id' => 7 ] )
		);
		self::assertSame(
			[ 'sort' => 'new', 'limit' => 10 ],
			HomepageResolver::rail_query( [ 'source' => 'latest_category', 'count' => 10, 'category_id' => 0 ] )
		);
	}

	public function test_slides_normalized_and_empty_dropped(): void {
		$resolved = HomepageResolver::resolve( $this->homepage() );
		self::assertCount( 1, $resolved['slides'] );
		$slide = $resolved['slides'][0];
		self::assertSame( 'آیفون', $slide['title'] );
		self::assertSame( 'studio', $slide['art'] );
		self::assertStringEndsWith( 'studio.webp', $slide['image_url'] );
		self::assertSame( 'smartphone', $slide['icon'] );
	}

	public function test_side_banner_classes_follow_reference(): void {
		$resolved = HomepageResolver::resolve( $this->homepage() );
		self::assertSame( 'ad-audio', $resolved['side_banners']['top']['class'] );
		self::assertSame( 'ad-watch', $resolved['side_banners']['bottom']['class'] );
		self::assertStringEndsWith( 'max.webp', $resolved['side_banners']['top']['image_url'] );
	}

	public function test_manual_category_row_and_brands(): void {
		$resolved = HomepageResolver::resolve( $this->homepage() );
		self::assertCount( 1, $resolved['categories'] );
		self::assertSame( 'orange', $resolved['categories'][0]['art'] );
		self::assertFalse( $resolved['categories'][0]['cord'] );
		self::assertSame( 'اپل', $resolved['brands']['items'][0]['label'] );
	}

	public function test_decision_images_resolved(): void {
		$resolved = HomepageResolver::resolve( $this->homepage() );
		self::assertStringEndsWith( 'lilac.webp', $resolved['decision']['compare']['image1_url'] );
		self::assertStringEndsWith( 'galaxy.webp', $resolved['decision']['price']['image_url'] );
	}
}
