<?php
/**
 * صفحه تنظیمات کلاسیک «داشبورد جم استور» — منوی سطح اول پیشخوان با ۷ تب.
 *
 * پلن فاز ۲ گام ۱. هر تب یک فرم مجزاست (ذخیره AJAX تبی در admin-panel.js)،
 * تکرارگرها مرتب‌شونده‌اند، فیلدهای تصویر به رسانه وردپرس + گالری استودیویی
 * وصل‌اند و جستجوگر محصول/دسته AJAX دارد.
 *
 * @package JaamStore
 * @subpackage Admin\ThemeOptions
 */

declare( strict_types=1 );

namespace JaamStore\Admin\ThemeOptions;

use JaamStore\Admin\MetaBoxes\FieldRenderer;
use JaamStore\Catalog\AttributeMapper;
use JaamStore\UI\Icons;

/**
 * Options page.
 */
class OptionsPage {

	use OptionsTabsRenderer;

	use FieldRenderer;

	const PAGE_SLUG = 'jaamstore-options';

	/**
	 * Register.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
	}

	/**
	 * Register menu.
	 *
	 * @return void
	 */
	public static function register_menu(): void {
		$icon = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 54 48"><path fill="#FFD510" d="M13.5 3h29l9.5 14L27 45 2 17z"/><path fill="#FFB800" d="M2 17h16l9 28zM52 17H36L27 45z"/></svg>' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- روی رشته ثابت SVG آیکون منوی پیشخوان است، نه داده کاربر.
		add_menu_page(
			__( 'تنظیمات جم استور', 'jaamstore' ),
			__( 'جم استور', 'jaamstore' ),
			'manage_options',
			self::PAGE_SLUG,
			array( __CLASS__, 'render' ),
			$icon,
			58
		);
	}

	/**
	 * Term title.
	 *
	 * @param int    $id Value.
	 * @param string $taxonomy Taxonomy.
	 * @return string
	 */
	private static function term_title( int $id, string $taxonomy = 'product_cat' ): string {
		if ( $id <= 0 || ! function_exists( 'get_term' ) ) {
			return '';
		}
		$term = get_term( $id, $taxonomy );
		if ( $term && ! is_wp_error( $term ) && isset( $term->name ) ) {
			return (string) $term->name;
		}
		return '';
	}

	/**
	 * Product title.
	 *
	 * @param int $id Value.
	 * @return string
	 */
	private static function product_title( int $id ): string {
		if ( $id <= 0 ) {
			return '';
		}
		return function_exists( 'get_the_title' ) ? (string) get_the_title( $id ) : '';
	}

	/**
	 * Render.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی کافی ندارید.', 'jaamstore' ) );
		}

		// خواندن سکشن‌به‌سکشن با پرکردن کلیدهای غایب از پیش‌فرض: اگر مقدار
		// ذخیره‌شده یک تب خراب (غیرآرایه) باشد، بقیه تب‌ها و کل پنل سالم
		// رندر می‌شوند و آن تب با پیش‌فرض‌ها نمایش داده می‌شود (نه صفحه سفید).
		$defaults = OptionsDefaults::defaults();
		$options  = array();
		foreach ( array( 'general', 'contact', 'header', 'homepage', 'shop', 'orders' ) as $section_key ) {
			$saved                   = OptionsSchema::get_section( $section_key );
			$options[ $section_key ] = array_merge( is_array( $defaults[ $section_key ] ?? null ) ? $defaults[ $section_key ] : array(), $saved );
		}
		$sections  = OptionsSchema::sections();
		$tab_icons = array(
			'general'  => 'settings',
			'contact'  => 'headset',
			'header'   => 'layout-grid',
			'homepage' => 'home',
			'shop'     => 'shopping-cart',
			'orders'   => 'wallet-cards',
			'tools'    => 'sliders-horizontal',
		);
		?>
		<noscript><style>.jaam-tab-panel{display:block!important;margin-bottom:24px}</style></noscript>
		<div class="wrap jaam-admin" dir="rtl">
			<div class="jaam-admin-head">
				<?php echo Icons::brand_svg( 44 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<div>
					<h1><?php esc_html_e( 'داشبورد جم استور', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'تنظیمات قالب فروشگاه را بدون کدنویسی تغییر دهید؛ هر تب جداگانه ذخیره می‌شود. محصولات و مقالات را در پیشخوان وردپرس بسازید — قالب به‌صورت پویا روی همان داده‌ها نمایش داده می‌شود.', 'jaamstore' ); ?></p>
				</div>
			</div>

			<div class="jaam-admin-shell">
				<nav class="jaam-tabs" role="tablist" aria-label="<?php esc_attr_e( 'تب‌های تنظیمات جم استور', 'jaamstore' ); ?>">
					<?php foreach ( $sections as $key => $label ) : ?>
						<a href="#jaam-tab-<?php echo esc_attr( $key ); ?>" data-jaam-tab-link="jaam-tab-<?php echo esc_attr( $key ); ?>" role="tab" aria-selected="<?php echo 'general' === $key ? 'true' : 'false'; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>"<?php echo 'general' === $key ? ' class="is-active"' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>>
							<?php echo Icons::get( $tab_icons[ $key ] ?? 'settings', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- خروجی HTML داخلی قالب که در همان‌جا escape می‌شود. ?>
							<?php echo esc_html( $label ); ?>
						</a>
					<?php endforeach; ?>
				</nav>

				<div class="jaam-tab-panels">
					<?php
					self::render_general_tab( $options['general'] );
					self::render_contact_tab( $options['contact'] );
					self::render_header_tab( $options['header'] );
					self::render_homepage_tab( $options['homepage'] );
					self::render_shop_tab( $options['shop'] );
					self::render_orders_tab( $options['orders'] );
					self::render_tools_tab();
					?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Open form.
	 *
	 * @param string $section Section.
	 * @param string $title Title.
	 * @param string $description Description.
	 * @return void
	 */
	private static function open_form( string $section, string $title, string $description ): void {
		?>
		<form class="jaam-tab-panel jaam-options-form<?php echo 'general' === $section ? ' is-active' : ''; // phpcs:ignore WordPress.Security.EscapeOutput -- مقدار ثابت داخلی. ?>" id="jaam-tab-<?php echo esc_attr( $section ); ?>" data-section="<?php echo esc_attr( $section ); ?>" role="tabpanel" method="post">
			<input type="hidden" name="jaam_revision" value="<?php echo esc_attr( (string) OptionsSchema::revision() ); ?>">
			<h2><?php echo esc_html( $title ); ?></h2>
			<p class="jaam-tab-desc"><?php echo esc_html( $description ); ?></p>
		<?php
	}

	/**
	 * Close form.
	 *
	 * @return void
	 */
	private static function close_form(): void {
		?>
			<div class="jaam-form-actions">
				<button type="submit" class="button jaam-primary"><?php esc_html_e( 'ذخیره این تب', 'jaamstore' ); ?></button>
				<button type="button" class="button" data-jaam-reset-section><?php esc_html_e( 'بازنشانی این بخش به پیش‌فرض', 'jaamstore' ); ?></button>
				<span class="jaam-form-status" role="status" aria-live="polite"></span>
			</div>
		</form>
		<?php
	}

	/* ---------------- تب ۱: عمومی ---------------- */

	/**
	 * Instance.
	 *
	 * @return OptionsPage
	 */
	private static function instance(): OptionsPage {
		static $instance = null;
		if ( null === $instance ) {
			$instance = new self();
		}
		return $instance;
	}
}
