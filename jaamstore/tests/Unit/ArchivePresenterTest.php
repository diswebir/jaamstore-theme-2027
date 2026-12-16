<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Catalog\ArchivePresenter;
use JaamStore\Catalog\CollectionQuery;
use PHPUnit\Framework\TestCase;

/**
 * ارائه‌دهنده آرشیو (فاز ۵): چیپ‌های فیلتر با URL حذف، صفحه‌بندی فارسی و
 * برچسب ظرفیت‌ها — روی خروجی normalize_params موتور.
 */
final class ArchivePresenterTest extends TestCase {

	public function test_storage_and_ram_labels(): void {
		self::assertSame( '۱ ترابایت', ArchivePresenter::storage_label( '1024' ) );
		self::assertSame( '۱ ترابایت', ArchivePresenter::storage_label( '1' ) );
		self::assertStringContainsString( 'گیگابایت', ArchivePresenter::storage_label( '256' ) );
		self::assertStringContainsString( 'گیگابایت', ArchivePresenter::ram_label( '8' ) );
	}

	public function test_pager_items_small_and_windowed(): void {
		self::assertSame( [ 1, 2, 3 ], ArchivePresenter::pager_items( 2, 3 ) );

		$items = ArchivePresenter::pager_items( 5, 20 );
		self::assertContains( '…', $items );
		self::assertContains( 1, $items );
		self::assertContains( 20, $items );
		self::assertContains( 4, $items );
		self::assertContains( 5, $items );
		self::assertContains( 6, $items );

		$last = ArchivePresenter::pager_items( 20, 20 );
		self::assertSame( 20, $last[ count( $last ) - 1 ] );
	}

	public function test_chips_labels_and_removal_urls(): void {
		$state = CollectionQuery::normalize_params(
			[
				'q' => 'آیفون',
				'brand' => 'اپل',
				'available' => '1',
				'ram' => '8',
				'storage' => '128',
				'min' => '1000000',
				'max' => '5000000',
			]
		);
		$chips = ArchivePresenter::chips( $state, 'https://example.test/shop' );
		$by_key = [];
		foreach ( $chips as $chip ) {
			$by_key[ $chip['key'] ] = $chip;
		}

		self::assertSame( [ 'q', 'brand', 'available', 'ram', 'storage', 'min', 'max' ], array_keys( $by_key ) );
		self::assertStringContainsString( 'آیفون', $by_key['q']['label'] );
		self::assertSame( 'اپل', $by_key['brand']['label'] );
		self::assertStringContainsString( 'رم', $by_key['ram']['label'] );
		self::assertStringContainsString( 'حافظه', $by_key['storage']['label'] );
		self::assertStringContainsString( 'از', $by_key['min']['label'] );
		self::assertStringContainsString( 'تا', $by_key['max']['label'] );

		// حذف برند: URL بدون brand ولی با بقیه فیلترها؛ صفحه همیشه حذف می‌شود.
		$brand_removed = $by_key['brand']['url'];
		self::assertStringNotContainsString( 'brand=', $brand_removed );
		self::assertStringContainsString( 'available=1', $brand_removed );
		self::assertStringNotContainsString( 'page=', $brand_removed );

		self::assertSame( 7, ArchivePresenter::active_filter_count( $state ) );
		self::assertTrue( ArchivePresenter::has_active_filters( $state ) );
	}

	public function test_no_chips_when_no_filters(): void {
		$state = CollectionQuery::normalize_params( [] );
		self::assertSame( [], ArchivePresenter::chips( $state, 'https://example.test/shop' ) );
		self::assertFalse( ArchivePresenter::has_active_filters( $state ) );
	}
}
