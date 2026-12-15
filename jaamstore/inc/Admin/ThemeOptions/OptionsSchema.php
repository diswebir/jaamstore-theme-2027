<?php
declare( strict_types=1 );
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

namespace JaamStore\Admin\ThemeOptions;

class OptionsSchema {

	const OPTION_KEY = 'jaamstore_options';

	/** ترتیب تب‌ها: کلید => عنوان فارسی. */
	public static function sections(): array {
		return [
			'general' => 'هویت برند و عمومی',
			'contact' => 'تماس و شبکه‌های اجتماعی',
			'header' => 'هدر، جستجو و مگامنو ساز',
			'homepage' => 'صفحه اصلی ساز',
			'shop' => 'فروشگاه و نگاشت ویژگی‌ها',
			'orders' => 'سبد خرید و سفارش‌ها',
			'tools' => 'ابزارها و پشتیبان‌گیری',
		];
	}

	/** پیش‌فرض‌های همه تب‌ها (OptionsDefaults). */
	public static function defaults(): array {
		return OptionsDefaults::defaults();
	}

	/** خواندن تنظیمات ادغام‌شده با پیش‌فرض‌ها (OptionsStorage). */
	public static function get_options(): array {
		return OptionsStorage::get_options();
	}

	public static function get_section( string $section ): array {
		return OptionsStorage::get_section( $section );
	}

	public static function merge_defaults( array $defaults, array $saved ): array {
		return OptionsStorage::merge_defaults( $defaults, $saved );
	}

	public static function update_section( string $section, array $sanitized ): bool {
		return OptionsStorage::update_section( $section, $sanitized );
	}

	/** revision فعلی تنظیمات برای کنترل هم‌زمانی ذخیره (OptionsStorage). */
	public static function revision(): int {
		return OptionsStorage::revision();
	}

	public static function bump_revision(): int {
		return OptionsStorage::bump_revision();
	}

	public static function reset_section( string $section ): bool {
		return OptionsStorage::reset_section( $section );
	}

	public static function sanitize_image_value( $value ): string {
		return OptionsSanitizer::sanitize_image_value( $value );
	}

	public static function sanitize_icon( $value ): string {
		return OptionsSanitizer::sanitize_icon( $value );
	}

	public static function sanitize_section( string $section, array $input, bool $from_form = true ): array {
		return OptionsSanitizer::sanitize_section( $section, $input, $from_form );
	}

	public static function sanitize_all( $input ) {
		return OptionsSanitizer::sanitize_all( $input );
	}

	public static function export_json(): string {
		return OptionsSanitizer::export_json();
	}

	public static function sanitize_import( string $json ) {
		return OptionsSanitizer::sanitize_import( $json );
	}
}
