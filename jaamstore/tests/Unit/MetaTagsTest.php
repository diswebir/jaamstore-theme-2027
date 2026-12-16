<?php
declare( strict_types=1 );

namespace JaamStore\Tests\Unit;

use JaamStore\Seo\MetaTags;
use PHPUnit\Framework\TestCase;

/**
 * متاتگ‌های سئو (فاز ۸ گام ۱): بساز خالص build_for و برش توضیح.
 */
final class MetaTagsTest extends TestCase {

	private function keys_of( array $tags ): array {
		return array_map( static function ( array $t ): string {
			return $t['key'];
		}, $tags );
	}

	private function find( array $tags, string $key ): ?array {
		foreach ( $tags as $t ) {
			if ( $t['key'] === $key ) {
				return $t;
			}
		}
		return null;
	}

	public function test_product_context_builds_full_tags(): void {
		$tags = MetaTags::build_for( [
			'title'       => 'آیفون ۱۷',
			'description' => 'قوی‌ترین آیفون اپل با قیمت روز',
			'canonical'   => 'https://example.test/product/iphone17',
			'type'        => 'product',
			'image'       => 'https://example.test/img.jpg',
			'site_name'   => 'جم استور',
		] );

		self::assertSame( 'fa_IR', $this->find( $tags, 'og:locale' )['content'] );
		self::assertSame( 'product', $this->find( $tags, 'og:type' )['content'] );
		self::assertSame( 'آیفون ۱۷', $this->find( $tags, 'og:title' )['content'] );
		self::assertSame( 'https://example.test/product/iphone17', $this->find( $tags, 'og:url' )['content'] );
		self::assertSame( 'https://example.test/product/iphone17', $this->find( $tags, 'canonical' )['content'] );
		self::assertSame( 'summary_large_image', $this->find( $tags, 'twitter:card' )['content'] );
		self::assertNotNull( $this->find( $tags, 'description' ) );
		self::assertNotNull( $this->find( $tags, 'og:description' ) );
	}

	public function test_search_context_is_noindex_only(): void {
		$tags = MetaTags::build_for( [
			'title'     => 'جستجو',
			'noindex'   => true,
			'canonical' => 'https://example.test/?s=x',
		] );

		self::assertCount( 1, $tags );
		self::assertSame( 'robots', $tags[0]['key'] );
		self::assertSame( 'noindex,follow', $tags[0]['content'] );
	}

	public function test_empty_fields_are_omitted(): void {
		$tags = MetaTags::build_for( [] );

		$keys = $this->keys_of( $tags );
		self::assertContains( 'og:locale', $keys );
		self::assertContains( 'og:type', $keys );
		self::assertNotContains( 'description', $keys );
		self::assertNotContains( 'canonical', $keys );
		self::assertNotContains( 'og:image', $keys );
		self::assertNotContains( 'twitter:card', $keys );
	}

	public function test_description_clamped_to_160_chars(): void {
		$long = str_repeat( 'کلمه ', 60 );
		$clamped = MetaTags::clamp_description( $long );
		$len = function_exists( 'mb_strlen' ) ? mb_strlen( $clamped, 'UTF-8' ) : strlen( $clamped );
		self::assertLessThanOrEqual( 160, $len );
		self::assertStringNotContainsString( '  ', $clamped );
	}

	public function test_description_strips_tags_and_collapses_space(): void {
		self::assertSame( 'سلام دنیا', MetaTags::clamp_description( " <b>سلام</b>   دنیا\n" ) );
		self::assertSame( '', MetaTags::clamp_description( '   ' ) );
	}

	public function test_no_seo_plugin_in_test_env(): void {
		self::assertFalse( MetaTags::seo_plugin_active() );
	}
}
