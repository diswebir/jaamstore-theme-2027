<?php
/**
 * اسکیماهای JSON-LD (فاز ۸ گام ۱): Store، BreadcrumbList، Product، Article، FAQPage.
 *
 * خروجی فقط وقتی افزونه سئو (Yoast/RankMath) فعال نباشد تا با اسکیمای آن‌ها
 * تداخل نکند. بسازهای خالص قابل تست‌اند؛ رندر در `wp_head` انجام می‌شود.
 *
 * @package JaamStore
 * @subpackage Seo
 */

declare( strict_types=1 );

namespace JaamStore\Seo;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\UI\Crumbs;

/**
 * Schema builder.
 */
final class SchemaBuilder {

	/** ثبت هوک رندر. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_head', array( __CLASS__, 'render_all' ), 5 );
	}

	/** چاپ همه اسکیماهای مرتبط با بافت جاری. */
	/**
	 * Render all.
	 *
	 * @return void
	 */
	public static function render_all(): void {
		if ( MetaTags::seo_plugin_active() ) {
			return;
		}

		$schemas = array();
		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			$schemas[] = self::store();
		} else {
			$items = self::breadcrumb_items();
			if ( count( $items ) > 1 ) {
				$schemas[] = self::breadcrumb( $items );
			}
		}

		if ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_the_ID() );
			$dto     = $product ? ProductAdapter::to_dto( $product ) : null;
			if ( is_array( $dto ) ) {
				$schemas[] = self::product( $dto, (string) ( $dto['url'] ?? '' ) );
			}
		}

		if ( function_exists( 'is_single' ) && is_single() ) {
			$schemas[] = self::article();
		}

		if ( function_exists( 'is_page' ) && is_page() ) {
			$sections = function_exists( 'get_post_meta' )
				? get_post_meta( get_the_ID(), '_jaam_faq_sections', true )
				: null;
			$faq      = self::faq( is_array( $sections ) ? $sections : array() );
			if ( null !== $faq ) {
				$schemas[] = $faq;
			}
		}

		foreach ( $schemas as $schema ) {
			echo '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . '</script>' . "\n";
		}
	}

	/** اسکیمای فروشگاه از تنظیمات تماس/هویت. */
	/**
	 * Store.
	 *
	 * @return array<mixed>
	 */
	public static function store(): array {
		$brand = function_exists( 'jaam_option' ) ? trim( (string) jaam_option( 'general', 'brand_name', '' ) ) : '';
		if ( '' === $brand && function_exists( 'get_bloginfo' ) ) {
			$brand = (string) get_bloginfo( 'name' );
		}
		$phone = function_exists( 'jaam_option' ) ? trim( (string) jaam_option( 'contact', 'mobile', '' ) ) : '';
		if ( '' === $phone && function_exists( 'jaam_option' ) ) {
			$phone = trim( (string) jaam_option( 'contact', 'phone', '' ) );
		}
		$email   = function_exists( 'jaam_option' ) ? trim( (string) jaam_option( 'contact', 'email', '' ) ) : '';
		$address = function_exists( 'jaam_option' ) ? trim( (string) jaam_option( 'contact', 'address', '' ) ) : '';
		$postal  = function_exists( 'jaam_option' ) ? trim( (string) jaam_option( 'contact', 'postal_code', '' ) ) : '';

		$same_as = array();
		if ( function_exists( 'jaam_option' ) ) {
			foreach ( array( 'social_instagram', 'social_telegram', 'social_whatsapp', 'social_eita', 'social_rubika' ) as $key ) {
				$url = trim( (string) jaam_option( 'contact', $key, '' ) );
				if ( '' !== $url ) {
					$same_as[] = $url;
				}
			}
		}

		$schema = array(
			'@context' => 'https://schema.org',
			'@type'    => 'Store',
			'name'     => $brand,
			'url'      => function_exists( 'home_url' ) ? home_url( '/' ) : '',
		);
		if ( '' !== $phone ) {
			$schema['telephone'] = $phone;
		}
		if ( '' !== $email ) {
			$schema['email'] = $email;
		}
		if ( '' !== $address || '' !== $postal ) {
			$schema['address'] = array_filter(
				array(
					'@type'          => 'PostalAddress',
					'streetAddress'  => $address,
					'postalCode'     => $postal,
					'addressCountry' => 'IR',
				)
			);
		}
		if ( $same_as ) {
			$schema['sameAs'] = $same_as;
		}
		$logo = MetaTags::current_context()['image'] ?? '';
		if ( '' !== $logo ) {
			$schema['logo'] = $logo;
		}

		return $schema;
	}

	/**
	 * بردکرامب از فهرست آیتم‌ها ([{name,url}]).
	 *
	 * @param array<int, array{name:string,url:string}> $items
	 */
	/**
	 * Breadcrumb.
	 *
	 * @param array<mixed> $items Items.
	 * @return array<mixed>
	 */
	public static function breadcrumb( array $items ): array {
		$elements = array();
		$pos      = 1;
		foreach ( $items as $item ) {
			$el   = array(
				'@type'    => 'ListItem',
				'position' => $pos++,
			);
			$name = trim( (string) ( $item['name'] ?? '' ) );
			$url  = trim( (string) ( $item['url'] ?? '' ) );
			if ( '' !== $name ) {
				$el['name'] = $name;
			}
			if ( '' !== $url ) {
				$el['item'] = $url;
			}
			$elements[] = $el;
		}

		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'BreadcrumbList',
			'itemListElement' => $elements,
		);
	}

	/** آیتم‌های بردکرامب بافت جاری، هم‌خوان با خروجی بصری `Crumbs::render()`. */
	/**
	 * Breadcrumb items.
	 *
	 * @return array<mixed>
	 */
	public static function breadcrumb_items(): array {
		$home  = array(
			'name' => 'خانه',
			'url'  => function_exists( 'home_url' ) ? home_url( '/' ) : '/',
		);
		$items = array( $home );

		if ( function_exists( 'is_product' ) && is_product() ) {
			$trail = function_exists( 'wc_get_product' ) ? wc_get_product( get_the_ID() ) : null;
			$dto   = $trail ? ProductAdapter::to_dto( $trail ) : null;
			if ( is_array( $dto ) ) {
				foreach ( (array) ( $dto['category_names'] ?? array() ) as $i => $cat_name ) {
					$slug    = (string) ( $dto['category_slugs'][ $i ] ?? '' );
					$items[] = array(
						'name' => (string) $cat_name,
						'url'  => '' !== $slug && function_exists( 'get_term_link' ) ? (string) get_term_link( $slug, 'product_cat' ) : '',
					);
				}
				// آیتم جاری اسکیما با بردکرامب بصری یکی باشد (نام کوتاه محصول).
				$items[] = array(
					'name' => (string) ( $dto['short_name'] ?? $dto['name'] ?? '' ),
					'url'  => (string) ( $dto['url'] ?? '' ),
				);
			}
			return $items;
		}

		if ( ( function_exists( 'is_single' ) && is_single() ) || ( function_exists( 'is_page' ) && is_page() ) ) {
			$items[] = array(
				'name' => function_exists( 'get_the_title' ) ? (string) get_the_title() : '',
				'url'  => function_exists( 'get_permalink' ) ? (string) get_permalink() : '',
			);
			return $items;
		}

		if ( function_exists( 'is_category' ) && ( is_category() || ( function_exists( 'is_tax' ) && is_tax() ) ) ) {
			$term = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
			if ( is_object( $term ) ) {
				$link    = function_exists( 'get_term_link' ) ? get_term_link( $term ) : '';
				$items[] = array(
					'name' => (string) ( $term->name ?? '' ),
					'url'  => is_string( $link ) ? $link : '',
				);
			}
			return $items;
		}

		if ( function_exists( 'is_search' ) && is_search() ) {
			$items[] = array(
				'name' => 'نتایج جستجو',
				'url'  => '',
			);
			return $items;
		}

		// آرشیوها و بقیه: عنوان آرشیو.
		$title = function_exists( 'get_the_archive_title' ) ? trim( wp_strip_all_tags( (string) get_the_archive_title() ) ) : '';
		if ( '' !== $title ) {
			$items[] = array(
				'name' => $title,
				'url'  => '',
			);
		}

		return $items;
	}

	/**
	 * اسکیمای محصول از DTO ووکامرس. قیمت تومان ×۱۰ = ریال (IRR).
	 *
	 * @param array<string,mixed> $dto
	 */
	/**
	 * Product.
	 *
	 * @param array<mixed> $dto Dto.
	 * @param string       $url Url.
	 * @return array<mixed>
	 */
	public static function product( array $dto, string $url ): array {
		$price_toman = (int) ( $dto['price_toman'] ?? $dto['price'] ?? 0 );
		$in_stock    = ! empty( $dto['in_stock'] );
		$brand       = trim( (string) ( $dto['brand'] ?? '' ) );

		// details در DTO آرایه ردیف‌های مشخصات است؛ description اسکیما از caption (رشته) می‌آید.
		$details_text = $dto['details'] ?? '';
		$schema       = array(
			'@context'    => 'https://schema.org',
			'@type'       => 'Product',
			'name'        => (string) ( $dto['name'] ?? '' ),
			'description' => is_string( $details_text ) ? $details_text : (string) ( $dto['caption'] ?? '' ),
			'url'         => $url,
		);
		$image        = trim( (string) ( $dto['image'] ?? '' ) );
		if ( '' !== $image ) {
			$schema['image'] = array( $image );
		}
		if ( '' !== $brand ) {
			$schema['brand'] = array(
				'@type' => 'Brand',
				'name'  => $brand,
			);
		}
		$sku = trim( (string) ( $dto['sku'] ?? '' ) );
		if ( '' !== $sku ) {
			$schema['sku'] = $sku;
		}
		$schema['offers'] = array(
			'@type'         => 'Offer',
			'url'           => $url,
			'priceCurrency' => 'IRR',
			'price'         => (string) ( $price_toman * 10 ),
			'availability'  => $in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
			'itemCondition' => 'https://schema.org/NewCondition',
		);

		return $schema;
	}

	/** اسکیمای مقاله جاری (نوشته) از داده وردپرس. */
	/**
	 * Article.
	 *
	 * @return array<mixed>
	 */
	public static function article(): array {
		$post_id     = function_exists( 'get_the_ID' ) ? (int) get_the_ID() : 0;
		$post        = $post_id > 0 && function_exists( 'get_post' ) ? get_post( $post_id ) : null;
		$title       = function_exists( 'get_the_title' ) ? (string) get_the_title( $post_id ) : '';
		$published   = self::iso_date( $post->post_date_gmt ?? '' );
		$modified    = self::iso_date( $post->post_modified_gmt ?? $post->post_date_gmt ?? '' );
		$author_name = '';
		if ( $post && function_exists( 'get_the_author_meta' ) ) {
			$author_name = trim( (string) get_the_author_meta( 'display_name', (int) $post->post_author ) );
		}
		$image = '';
		if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
			$image = (string) get_the_post_thumbnail_url( $post_id, 'large' );
		}

		$schema = array(
			'@context'         => 'https://schema.org',
			'@type'            => 'Article',
			'headline'         => $title,
			'mainEntityOfPage' => array(
				'@type' => 'WebPage',
				'@id'   => function_exists( 'get_permalink' ) ? (string) get_permalink( $post_id ) : '',
			),
		);
		if ( '' !== $image ) {
			$schema['image'] = array( $image );
		}
		if ( '' !== $published ) {
			$schema['datePublished'] = $published;
		}
		if ( '' !== $modified ) {
			$schema['dateModified'] = $modified;
		}
		if ( '' !== $author_name ) {
			$schema['author'] = array(
				'@type' => 'Person',
				'name'  => $author_name,
			);
		}

		return $schema;
	}

	/**
	 * اسکیمای FAQ از بخش‌های متاباکس `_jaam_faq_sections`.
	 * اگر هیچ پرسشی نباشد null برمی‌گردد تا خروجی خالی تولید نشود.
	 *
	 * @param array<int, array<string,mixed>> $sections
	 */
	/**
	 * Faq.
	 *
	 * @param array<mixed> $sections Sections.
	 * @return array<mixed>|null
	 */
	public static function faq( array $sections ): ?array {
		$entities = array();
		foreach ( $sections as $section ) {
			foreach ( (array) ( $section['questions'] ?? array() ) as $q ) {
				$question = trim( wp_strip_all_tags( (string) ( $q['q'] ?? '' ) ) );
				$answer   = trim( wp_strip_all_tags( (string) ( $q['a'] ?? '' ) ) );
				if ( '' === $question || '' === $answer ) {
					continue;
				}
				$entities[] = array(
					'@type'          => 'Question',
					'name'           => $question,
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => $answer,
					),
				);
			}
		}
		if ( ! $entities ) {
			return null;
		}

		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $entities,
		);
	}

	/** تبدیل تاریخ MySQL (GMT) به ISO8601؛ خالی در صورت نامعتبر بودن. */
	/**
	 * Iso date.
	 *
	 * @param string $mysql_gmt Mysql gmt.
	 * @return string
	 */
	private static function iso_date( string $mysql_gmt ): string {
		$ts = '' !== trim( $mysql_gmt ) ? strtotime( $mysql_gmt . ' UTC' ) : false;
		if ( false === $ts ) {
			return '';
		}
		return gmdate( 'Y-m-d\TH:i:s+00:00', $ts );
	}
}
