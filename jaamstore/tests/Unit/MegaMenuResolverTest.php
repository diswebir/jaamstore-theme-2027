<?php
/**
 * تست واحد توابع خالص MegaMenuResolver (فاز ۴):
 * ستون‌سازی از لینک‌ها، پرچم داینامیک «بدون محصول»، ساخت نوار دسکتاپ و
 * قالب‌بندی شماره تماس. هیچ تابع وردپرسی در این مسیرها صدا زده نمی‌شود.
 *
 * @package JaamStore\Tests\Unit
 */

declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Navigation\MegaMenuResolver;
use PHPUnit\Framework\TestCase;

final class MegaMenuResolverTest extends TestCase {

	public function test_column_from_links_marks_empty_by_count(): void {
		$column = MegaMenuResolver::column_from_links(
			[
				[ 'label' => 'گوشی اپل', 'url' => 'https://example.test/product-category/apple/', 'count' => 4 ],
				[ 'label' => 'رم و حافظه', 'url' => 'https://example.test/product-category/ramm/', 'count' => 0 ],
			],
			'موبایل'
		);

		self::assertSame( 'موبایل', $column['title'] );
		self::assertFalse( $column['links'][0]['empty'] );
		self::assertTrue( $column['links'][1]['empty'] );
	}

	public function test_column_from_links_without_count_is_not_empty(): void {
		$column = MegaMenuResolver::column_from_links(
			[
				[ 'label' => 'بدون شمارنده', 'url' => '/shop' ],
			],
			'ستون'
		);

		self::assertFalse( $column['links'][0]['empty'] );
	}

	public function test_column_from_links_caps_at_twelve(): void {
		$links = [];
		for ( $i = 1; $i <= 20; $i++ ) {
			$links[] = [ 'label' => 'دسته ' . $i, 'url' => '/c' . $i, 'count' => 1 ];
		}
		$column = MegaMenuResolver::column_from_links( $links, 'همه' );

		self::assertCount( 12, $column['links'] );
	}

	public function test_mark_empty_links_uses_category_slug_from_url(): void {
		$columns = [
			[
				'title' => 'لوازم جانبی',
				'links' => [
					[ 'label' => 'رم و حافظه', 'url' => '/product-category/ramm/', 'empty' => false ],
					[ 'label' => 'گارد و قاب', 'url' => 'https://example.test/product-category/guard/', 'empty' => false ],
					[ 'label' => 'فروشگاه', 'url' => '/shop', 'empty' => false ],
					[ 'label' => 'دسته ناشناخته', 'url' => '/product-category/unknown/', 'empty' => false ],
				],
			],
		];

		$out = MegaMenuResolver::mark_empty_links( $columns, [ 'ramm' => 0, 'guard' => 3 ] );

		// داینامیک از روی شمارنده دسته واقعی، نه اسلاگ‌های هاردکد رفرنس.
		self::assertTrue( $out[0]['links'][0]['empty'] );
		self::assertFalse( $out[0]['links'][1]['empty'] );
		self::assertFalse( $out[0]['links'][2]['empty'] );
		self::assertFalse( $out[0]['links'][3]['empty'] );
	}

	public function test_desktop_bar_merges_items_and_groups_in_reference_order(): void {
		$items = [
			[ 'label' => 'فروشگاه', 'url' => '/shop', 'enabled' => 1 ],
			[ 'label' => 'لیست قیمت', 'url' => '/daily-price', 'enabled' => 1 ],
			[ 'label' => 'مقایسه محصولات', 'url' => '/compare', 'enabled' => 1 ],
			[ 'label' => 'مجله جم', 'url' => '/blog', 'enabled' => 1 ],
			[ 'label' => 'پنهان', 'url' => '/hidden', 'enabled' => 0 ],
		];
		$groups = [
			[ 'id' => 'group-1', 'title' => 'گوشی موبایل', 'href' => '' ],
			[ 'id' => 'group-5', 'title' => 'مجله جم', 'href' => '/blog' ],
		];

		$bar = MegaMenuResolver::desktop_bar( $items, $groups );

		// فروشگاه، گروه گوشی (بعد از اولین آیتم)، لیست قیمت، مقایسه، مجله (به‌صورت دکمه گروه).
		$labels = array_map( static fn( $row ) => $row['label'], $bar );
		self::assertSame(
			[ 'فروشگاه', 'گوشی موبایل', 'لیست قیمت', 'مقایسه محصولات', 'مجله جم' ],
			$labels
		);
		self::assertSame( 'link', $bar[0]['type'] );
		self::assertSame( 'store-nav', $bar[0]['class'] );
		self::assertSame( 'group', $bar[1]['type'] );
		self::assertSame( 'group-1', $bar[1]['group_id'] );
		self::assertSame( 'price-nav', $bar[2]['class'] );
		self::assertSame( 'compare-nav', $bar[3]['class'] );
		self::assertSame( 'group', $bar[4]['type'] );
		self::assertSame( 'group-5', $bar[4]['group_id'] );
		self::assertNotContains( 'پنهان', $labels );
	}

	public function test_desktop_bar_matches_group_href_with_full_url(): void {
		$items  = [
			[ 'label' => 'مجله جم', 'url' => 'https://example.test/blog', 'enabled' => 1 ],
		];
		$groups = [
			[ 'id' => 'group-2', 'title' => 'مجله جم', 'href' => '/blog' ],
		];

		$bar = MegaMenuResolver::desktop_bar( $items, $groups );

		self::assertSame( 'group', $bar[0]['type'] );
		self::assertSame( 'group-2', $bar[0]['group_id'] );
	}

	public function test_desktop_bar_without_items_returns_groups_only(): void {
		$groups = [
			[ 'id' => 'group-1', 'title' => 'گوشی موبایل', 'href' => '' ],
			[ 'id' => 'group-2', 'title' => 'لوازم جانبی', 'href' => '' ],
		];

		$bar = MegaMenuResolver::desktop_bar( [], $groups );

		self::assertCount( 2, $bar );
		self::assertSame( 'group', $bar[0]['type'] );
	}

	public function test_phone_label_formats_eleven_digits_with_persian_digits(): void {
		self::assertSame( '۰۹۱۳ ۸۰۰ ۸۷۶۳', MegaMenuResolver::phone_label( '09138008763' ) );
		self::assertSame( '۰۳۱ ۳۲۲۴ ۵۵۰۰', MegaMenuResolver::phone_label( '03132245500' ) );
		self::assertSame( '۰۹۱۳ ۸۰۰ ۸۷۶۳', MegaMenuResolver::phone_label( ' 0913 800 8763 ' ) );
	}

	public function test_phone_label_passes_through_non_standard_values(): void {
		self::assertSame( '123', MegaMenuResolver::phone_label( '123' ) );
		self::assertSame( '', MegaMenuResolver::phone_label( '' ) );
		self::assertSame( '+98 913 800', MegaMenuResolver::phone_label( '+98 913 800' ) );
	}

	public function test_tel_href_keeps_only_digits_and_plus(): void {
		self::assertSame( '09138008763', MegaMenuResolver::tel_href( '0913 800-8763' ) );
		self::assertSame( '+989138008763', MegaMenuResolver::tel_href( '+98 913 800 8763' ) );
		self::assertSame( '', MegaMenuResolver::tel_href( '  ' ) );
	}
}
