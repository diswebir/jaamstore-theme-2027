<?php
/**
 * توابع کمکی عمومی قالب (پیشوند jaam_).
 *
 * این فایل بدون namespace و به صورت require_once در Bootstrap بارگذاری می‌شود
 * تا در template-partها و قالب‌های برگه به سادگی قابل صدا زدن باشد.
 *
 * @package JaamStore
 */

declare( strict_types=1 );

if ( ! function_exists( 'jaam_options' ) ) {
	/** همه تنظیمات قالب (ادغام‌شده با پیش‌فرض‌های OptionsSchema).
	 *
	 * @return array<mixed>
	 */
	function jaam_options(): array {
		return \JaamStore\Admin\ThemeOptions\OptionsSchema::get_options();
	}
}

if ( ! function_exists( 'jaam_option' ) ) {
	/**
	 * خواندن یک کلید از تنظیمات.
	 * jaam_option('contact', 'mobile') یا jaam_option('general.logo_url')
	 *
	 * @param mixed $section Section.
	 * @param mixed $key Key.
	 * @param mixed $default_value Default value.
	 * @return mixed
	 */
	function jaam_option( $section, $key = null, $default_value = null ) {
		$options = jaam_options();

		if ( null === $key && false !== strpos( (string) $section, '.' ) ) {
			$parts   = explode( '.', (string) $section, 2 );
			$section = $parts[0];
			$key     = $parts[1];
		}

		if ( null === $key ) {
			return isset( $options[ $section ] ) ? $options[ $section ] : $default_value;
		}
		if ( isset( $options[ $section ] ) && is_array( $options[ $section ] ) && array_key_exists( $key, $options[ $section ] ) ) {
			return $options[ $section ][ $key ];
		}
		return $default_value;
	}
}

if ( ! function_exists( 'jaam_page_url' ) ) {
	/**
	 * آدرس صفحه سیستمی قالب (compare، daily-price، tracing و...) با احترام به
	 * نامک واقعی برگه‌ای که مدیر در پیشخوان ساخته است.
	 *
	 * @param string $key Key.
	 * @param string $fallback_path Fallback path.
	 * @return string
	 */
	function jaam_page_url( string $key, string $fallback_path = '' ): string {
		return \JaamStore\Setup\Permalinks::page_url( $key, $fallback_path );
	}
}

if ( ! function_exists( 'jaam_icon' ) ) {
	/** چاپ SVG آیکون Lucide.
	 *
	 * @param string       $name Name.
	 * @param int          $size Size.
	 * @param array<mixed> $attrs Attrs.
	 * @return void
	 */
	function jaam_icon( string $name, int $size = 20, array $attrs = array() ): void {
		echo \JaamStore\UI\Icons::get( $name, $size, $attrs ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب، بدون ورودی کاربر.
	}
}

if ( ! function_exists( 'jaam_icon_html' ) ) {
	/**
	 * Jaam icon html.
	 *
	 * @param string       $name Name.
	 * @param int          $size Size.
	 * @param array<mixed> $attrs Attrs.
	 * @return string
	 */
	function jaam_icon_html( string $name, int $size = 20, array $attrs = array() ): string {
		return \JaamStore\UI\Icons::get( $name, $size, $attrs );
	}
}

if ( ! function_exists( 'jaam_studio_url' ) ) {
	/** آدرس تصویر استودیویی از اسلاگ آن (مثلاً 'orange').
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	function jaam_studio_url( string $slug ): string {
		return \JaamStore\Admin\ThemeOptions\StudioPresets::store_url( $slug );
	}
}

if ( ! function_exists( 'jaam_fallback_url' ) ) {
	/** آدرس تصویر جایگزین از نام فایل آن (مثلاً 'product-iphone.png').
	 *
	 * @param string $file File.
	 * @return string
	 */
	function jaam_fallback_url( string $file ): string {
		return \JaamStore\Admin\ThemeOptions\StudioPresets::fallback_url( $file );
	}
}

if ( ! function_exists( 'jaam_resolve_image' ) ) {
	/** تبدیل مقدار ذخیره‌شده تصویر در پنل/متاباکس به URL نهایی.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	function jaam_resolve_image( $value ): string {
		return \JaamStore\Admin\ThemeOptions\StudioPresets::resolve_image_value( $value );
	}
}

if ( ! function_exists( 'jaam_money_html' ) ) {
	/** مارکاپ قیمت فارسی: <span class="money"><b>…</b> <small>تومان</small></span>
	 *
	 * @param mixed $amount Amount.
	 * @return string
	 */
	function jaam_money_html( $amount ): string {
		return \JaamStore\Catalog\Normalizer::money_html( $amount );
	}
}
