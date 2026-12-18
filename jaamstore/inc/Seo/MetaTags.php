<?php
/**
 * متاتگ‌های سئو (فاز ۸ گام ۱): description، canonical، OpenGraph و robots.
 *
 * اگر Yoast SEO یا Rank Math فعال باشد هیچ خروجی‌ای داده نمی‌شود تا تگ
 * تکراری در `<head>` ساخته نشود (الگوی تایتل «%s | جم استور» در ThemeSetup
 * از قبل برقرار است و مستقل از این کلاس است).
 *
 * @package JaamStore
 * @subpackage Seo
 */

declare( strict_types=1 );

namespace JaamStore\Seo;

use JaamStore\Catalog\ProductAdapter;
use JaamStore\Catalog\Normalizer;

/**
 * Meta tags.
 */
final class MetaTags {

	/** آیا افزونه سئوی شناخته‌شده‌ای فعال است؟ */
	/**
	 * Seo plugin active.
	 *
	 * @return bool
	 */
	public static function seo_plugin_active(): bool {
		return ( defined( 'WPSEO_VERSION' ) || class_exists( 'WPSEO_Frontend', false ) )
			|| ( defined( 'RANK_MATH_VERSION' ) || class_exists( 'RankMath', false ) );
	}

	/** ثبت هوک خروجی در هد. */
	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_head', array( __CLASS__, 'render' ), 2 );
	}

	/**
	 * ساخت فهرست متاتگ‌ها از بافت نرمال‌شده (خالص و قابل تست).
	 *
	 * @param array{title?:string,description?:string,canonical?:string,type?:string,image?:string,site_name?:string,noindex?:bool} $ctx
	 * @return array<int, array{attr:string,key:string,content:string}>
	 */
	/**
	 * Build for.
	 *
	 * @param array<mixed> $ctx Ctx.
	 * @return array<mixed>
	 */
	public static function build_for( array $ctx ): array {
		$title       = trim( (string) ( $ctx['title'] ?? '' ) );
		$description = self::clamp_description( (string) ( $ctx['description'] ?? '' ) );
		$canonical   = trim( (string) ( $ctx['canonical'] ?? '' ) );
		$type        = (string) ( $ctx['type'] ?? 'website' );
		$image       = trim( (string) ( $ctx['image'] ?? '' ) );
		$site_name   = trim( (string) ( $ctx['site_name'] ?? '' ) );
		$noindex     = ! empty( $ctx['noindex'] );

		$tags = array();
		if ( $noindex ) {
			$tags[] = array(
				'attr'    => 'name',
				'key'     => 'robots',
				'content' => 'noindex,follow',
			);
			return $tags;
		}

		if ( '' !== $description ) {
			$tags[] = array(
				'attr'    => 'name',
				'key'     => 'description',
				'content' => $description,
			);
		}
		if ( '' !== $canonical ) {
			$tags[] = array(
				'attr'    => 'rel-canonical',
				'key'     => 'canonical',
				'content' => $canonical,
			);
		}

		$tags[] = array(
			'attr'    => 'property',
			'key'     => 'og:locale',
			'content' => 'fa_IR',
		);
		$tags[] = array(
			'attr'    => 'property',
			'key'     => 'og:type',
			'content' => $type,
		);
		if ( '' !== $title ) {
			$tags[] = array(
				'attr'    => 'property',
				'key'     => 'og:title',
				'content' => $title,
			);
		}
		if ( '' !== $description ) {
			$tags[] = array(
				'attr'    => 'property',
				'key'     => 'og:description',
				'content' => $description,
			);
		}
		if ( '' !== $canonical ) {
			$tags[] = array(
				'attr'    => 'property',
				'key'     => 'og:url',
				'content' => $canonical,
			);
		}
		if ( '' !== $site_name ) {
			$tags[] = array(
				'attr'    => 'property',
				'key'     => 'og:site_name',
				'content' => $site_name,
			);
		}
		if ( '' !== $image ) {
			$tags[] = array(
				'attr'    => 'property',
				'key'     => 'og:image',
				'content' => $image,
			);
			$tags[] = array(
				'attr'    => 'name',
				'key'     => 'twitter:card',
				'content' => 'summary_large_image',
			);
			if ( '' !== $title ) {
				$tags[] = array(
					'attr'    => 'name',
					'key'     => 'twitter:title',
					'content' => $title,
				);
			}
			if ( '' !== $description ) {
				$tags[] = array(
					'attr'    => 'name',
					'key'     => 'twitter:description',
					'content' => $description,
				);
			}
		}

		return $tags;
	}

	/** برش و پاک‌سازی توضیح (حداکثر ۱۶۰ نویسه، بدون تگ و فاصله اضافه). */
	/**
	 * Clamp description.
	 *
	 * @param string $raw Raw.
	 * @return string
	 */
	public static function clamp_description( string $raw ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $raw ) ) );
		if ( '' === $text ) {
			return '';
		}
		if ( function_exists( 'mb_strlen' ) && mb_strlen( $text, 'UTF-8' ) > 160 ) {
			$text       = trim( mb_substr( $text, 0, 160, 'UTF-8' ) );
			$last_space = function_exists( 'mb_strrpos' ) ? mb_strrpos( $text, ' ', 0, 'UTF-8' ) : false;
			if ( false !== $last_space && $last_space > 100 ) {
				$text = trim( mb_substr( $text, 0, $last_space, 'UTF-8' ) );
			}
		}
		return $text;
	}

	/** بافت جاری وردپرس به ctx نرمال‌شده. */
	/**
	 * Current context.
	 *
	 * @return array<mixed>
	 */
	public static function current_context(): array {
		$site_name = function_exists( 'jaam_option' ) ? (string) jaam_option( 'general', 'brand_name', '' ) : '';
		if ( '' === trim( $site_name ) && function_exists( 'get_bloginfo' ) ) {
			$site_name = (string) get_bloginfo( 'name' );
		}
		$ctx = array(
			'title'       => '',
			'description' => '',
			'canonical'   => '',
			'type'        => 'website',
			'image'       => '',
			'site_name'   => $site_name,
			'noindex'     => false,
		);

		if ( function_exists( 'is_search' ) && is_search() ) {
			$ctx['title']   = function_exists( 'get_search_query' ) ? (string) get_search_query() : '';
			$ctx['noindex'] = true;
			return $ctx;
		}

		if ( function_exists( 'is_front_page' ) && is_front_page() ) {
			// عنوان پیش‌فرض رفرنس: «جم استور | فروشگاه موبایل و لوازم جانبی»
			// (شعار فارسی تنظیمات وردپرس اگر بود، وگرنه توصیف پیش‌فرض رفرنس).
			$tagline = function_exists( 'get_bloginfo' ) ? trim( (string) get_bloginfo( 'description' ) ) : '';
			if ( '' === $tagline || ! preg_match( '/[\x{0600}-\x{06FF}]/u', $tagline ) ) {
				$tagline = 'فروشگاه موبایل و لوازم جانبی';
			}
			$ctx['title'] = '' !== $site_name && $tagline !== $site_name
				? $site_name . ' | ' . $tagline
				: $site_name;
			$desc         = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'description' ) : '';
			if ( '' === trim( $desc ) && function_exists( 'jaam_option' ) ) {
				$desc = (string) jaam_option( 'general', 'footer_about', '' );
			}
			$ctx['description'] = $desc;
			$ctx['canonical']   = function_exists( 'home_url' ) ? home_url( '/' ) : '';
			$ctx['image']       = self::default_image();
			return $ctx;
		}

		if ( function_exists( 'is_product' ) && is_product() && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_the_ID() );
			$dto     = $product ? ProductAdapter::to_dto( $product ) : null;
			if ( is_array( $dto ) ) {
				// og:title محصول با نام کوتاه عین متادیتای رفرنس (BUG-6).
				$ctx['title']       = (string) ( $dto['short_name'] ?? $dto['name'] ?? '' );
				$excerpt            = function_exists( 'get_the_excerpt' ) ? (string) get_the_excerpt( get_the_ID() ) : '';
				// details در DTO آرایه ردیف‌های مشخصات است؛ توضیح متا از caption (رشته) می‌آید.
				$details_text       = $dto['details'] ?? '';
				$ctx['description'] = '' !== trim( $excerpt )
					? $excerpt
					: ( is_string( $details_text ) && '' !== trim( $details_text ) ? $details_text : (string) ( $dto['caption'] ?? '' ) );
				$ctx['canonical']   = (string) ( $dto['url'] ?? '' );
				$ctx['image']       = (string) ( $dto['image'] ?? '' );
				if ( '' === trim( $ctx['image'] ) ) {
					$ctx['image'] = self::default_image();
				}
				$ctx['type'] = 'product';
				return $ctx;
			}
		}

		if ( function_exists( 'is_single' ) && is_single() ) {
			$ctx['title']       = function_exists( 'get_the_title' ) ? (string) get_the_title() : '';
			$ctx['description'] = function_exists( 'get_the_excerpt' ) ? (string) get_the_excerpt() : '';
			$ctx['canonical']   = self::canonical_url();
			$ctx['type']        = 'article';
			$ctx['image']       = self::post_image( get_the_ID() );
			return $ctx;
		}

		if ( function_exists( 'is_page' ) && is_page() ) {
			$ctx['title'] = function_exists( 'get_the_title' ) ? (string) get_the_title() : '';
			$excerpt      = function_exists( 'get_the_excerpt' ) ? (string) get_the_excerpt() : '';
			if ( '' === trim( $excerpt ) && function_exists( 'get_the_content' ) ) {
				$excerpt = (string) get_the_content();
			}
			$ctx['description'] = $excerpt;
			$ctx['canonical']   = self::canonical_url();
			$ctx['image']       = self::post_image( get_the_ID() );
			return $ctx;
		}

		if ( function_exists( 'is_category' ) && ( is_category() || ( function_exists( 'is_tax' ) && is_tax() ) ) ) {
			$term = function_exists( 'get_queried_object' ) ? get_queried_object() : null;
			if ( is_object( $term ) ) {
				$ctx['title']       = (string) ( $term->name ?? '' );
				$ctx['description'] = (string) ( $term->description ?? '' );
				if ( function_exists( 'get_term_link' ) ) {
					$link             = get_term_link( $term );
					$ctx['canonical'] = is_string( $link ) ? $link : '';
				}
			}
			return $ctx;
		}

		// بقیه آرشیوها و صفحات.
		$ctx['title']       = function_exists( 'get_the_archive_title' ) ? trim( wp_strip_all_tags( (string) get_the_archive_title() ) ) : '';
		$ctx['description'] = function_exists( 'get_the_archive_description' ) ? (string) get_the_archive_description() : '';
		$ctx['canonical']   = self::canonical_url();
		$ctx['image']       = self::default_image();

		return $ctx;
	}

	/** URL متعارف جاری (هسته وردپرس اگر بود، وگرنه permalink). */
	/**
	 * Canonical url.
	 *
	 * @return string
	 */
	private static function canonical_url(): string {
		if ( function_exists( 'wp_get_canonical_url' ) ) {
			$url = wp_get_canonical_url();
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'get_permalink' ) && function_exists( 'get_the_ID' ) ) {
			return (string) get_permalink( get_the_ID() );
		}
		return '';
	}

	/** تصویر شاخص پست (سایز بزرگ) یا رشته خالی. */
	/**
	 * Post image.
	 *
	 * @param mixed $post_id Post id.
	 * @return string
	 */
	private static function post_image( $post_id ): string {
		if ( function_exists( 'get_the_post_thumbnail_url' ) ) {
			return (string) get_the_post_thumbnail_url( (int) $post_id, 'large' );
		}
		return '';
	}

	/** تصویر پیش‌فرض سایت از لوگوی تنظیمات (حل‌شده از استودیو) — برای OG خانه. */
	/**
	 * Default image.
	 *
	 * @return string
	 */
	private static function default_image(): string {
		if ( function_exists( 'jaam_option' ) ) {
			$logo    = (string) jaam_option( 'general', 'logo_url', '' );
			$logo_id = (int) jaam_option( 'general', 'logo_id', 0 );
			$value   = '' !== trim( $logo ) ? $logo : ( $logo_id > 0 ? (string) $logo_id : '' );
			if ( '' !== $value && class_exists( '\\JaamStore\\Admin\\ThemeOptions\\StudioPresets' ) ) {
				return \JaamStore\Admin\ThemeOptions\StudioPresets::resolve_image_value( $value );
			}
			if ( '' !== trim( $logo ) ) {
				return $logo;
			}
		}
		return '';
	}

	/** رندر در wp_head (خروجی فقط اگر افزونه سئو نباشد). */
	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( self::seo_plugin_active() ) {
			return;
		}
		foreach ( self::build_for( self::current_context() ) as $tag ) {
			if ( 'rel-canonical' === $tag['attr'] ) {
				echo '<link rel="canonical" href="' . esc_url( $tag['content'] ) . '">' . "\n";
				continue;
			}
			// ارقام فارسی فقط برای عنوان/توضیح؛ URLها (og:url/image) لاتین می‌مانند.
			$content = $tag['content'];
			if ( in_array( $tag['key'], array( 'description', 'og:title', 'og:description', 'twitter:title', 'twitter:description' ), true ) ) {
				$content = Normalizer::fa( $content );
			}
			echo '<meta ' . esc_attr( $tag['attr'] ) . '="' . esc_attr( $tag['key'] ) . '" content="' . esc_attr( $content ) . '">' . "\n";
		}
	}
}
