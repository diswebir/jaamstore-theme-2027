<?php
/**
 * اسکیمای تنظیمات قالب — پیش‌فرض‌ها، Sanitization و ذخیره‌سازی jaamstore_options.
 *
 * پلن فاز ۲ گام ۱: هفت تب «داشبورد جم استور». هر تب یک فرم مجزا است که با AJAX
 * ذخیره می‌شود؛ sanitize_section برای هر تب فیلدهای همان تب را می‌سازد و
 * چک‌باکس غایب در فرم ارسالی یعنی ۰. درون‌ریزی JSON از همین مسیر whole-schema
 * می‌گذرد تا هیچ مقدار نامعتبر وارد دیتابیس نشود.
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

/**
 * Options schema.
 */
class OptionsSchema {

	const OPTION_KEY = 'jaamstore_options';

	/** ترتیب تب‌ها: کلید => عنوان فارسی. */
	/**
	 * Sections.
	 *
	 * @return array<mixed>
	 */
	public static function sections(): array {
		return array(
			'general'  => 'هویت برند و عمومی',
			'contact'  => 'تماس و شبکه‌های اجتماعی',
			'header'   => 'هدر، جستجو و مگامنو ساز',
			'homepage' => 'صفحه اصلی ساز',
			'shop'     => 'فروشگاه و نگاشت ویژگی‌ها',
			'orders'   => 'سبد خرید و سفارش‌ها',
			'tools'    => 'ابزارها و پشتیبان‌گیری',
		);
	}

	/** پیش‌فرض‌های همه تب‌ها (OptionsDefaults). */
	/**
	 * Defaults.
	 *
	 * @return array<mixed>
	 */
	public static function defaults(): array {
		return OptionsDefaults::defaults();
	}

	/** خواندن تنظیمات ادغام‌شده با پیش‌فرض‌ها (OptionsStorage). */
	/**
	 * Get options.
	 *
	 * @return array<mixed>
	 */
	public static function get_options(): array {
		return OptionsStorage::get_options();
	}

	/**
	 * Get section.
	 *
	 * @param string $section Section.
	 * @return array<mixed>
	 */
	public static function get_section( string $section ): array {
		return OptionsStorage::get_section( $section );
	}

	/**
	 * Merge defaults.
	 *
	 * @param array<mixed> $defaults Defaults.
	 * @param array<mixed> $saved Saved.
	 * @return array<mixed>
	 */
	public static function merge_defaults( array $defaults, array $saved ): array {
		return OptionsStorage::merge_defaults( $defaults, $saved );
	}

	/**
	 * Update section.
	 *
	 * @param string       $section Section.
	 * @param array<mixed> $sanitized Sanitized.
	 * @return bool
	 */
	public static function update_section( string $section, array $sanitized ): bool {
		return OptionsStorage::update_section( $section, $sanitized );
	}

	/** Revision فعلی تنظیمات برای کنترل هم‌زمانی ذخیره (OptionsStorage). */
	/**
	 * Revision.
	 *
	 * @return int
	 */
	public static function revision(): int {
		return OptionsStorage::revision();
	}

	/**
	 * Bump revision.
	 *
	 * @return int
	 */
	public static function bump_revision(): int {
		return OptionsStorage::bump_revision();
	}

	/**
	 * Reset section.
	 *
	 * @param string $section Section.
	 * @return bool
	 */
	public static function reset_section( string $section ): bool {
		return OptionsStorage::reset_section( $section );
	}

	/**
	 * Sanitize image value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_image_value( $value ): string {
		return OptionsSanitizer::sanitize_image_value( $value );
	}

	/**
	 * Sanitize icon.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function sanitize_icon( $value ): string {
		return OptionsSanitizer::sanitize_icon( $value );
	}

	/**
	 * Sanitize section.
	 *
	 * @param string       $section Section.
	 * @param array<mixed> $input Input.
	 * @param bool         $from_form From form.
	 * @return array<mixed>
	 */
	public static function sanitize_section( string $section, array $input, bool $from_form = true ): array {
		return OptionsSanitizer::sanitize_section( $section, $input, $from_form );
	}

	/**
	 * Sanitize all.
	 *
	 * @param mixed $input Input.
	 * @return array<mixed>|null
	 */
	public static function sanitize_all( $input ) {
		return OptionsSanitizer::sanitize_all( $input );
	}

	/**
	 * Export json.
	 *
	 * @return string
	 */
	public static function export_json(): string {
		return OptionsSanitizer::export_json();
	}

	/**
	 * Sanitize import.
	 *
	 * @param string $json Json.
	 * @return array<mixed>|null
	 */
	public static function sanitize_import( string $json ) {
		return OptionsSanitizer::sanitize_import( $json );
	}
}
