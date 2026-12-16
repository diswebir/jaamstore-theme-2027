<?php
/**
 * jaamstore — وضعیت سفارش سفارشی «در انتظار تماس و تأیید» (فاز ۶).
 *
 * ثبت وضعیت در ووکامرس + نمایش کد پیگیری `JM...` در صفحهٔ بازگشت از درگاه.
 *
 * @package JaamStore
 */

namespace JaamStore\Setup;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class OrderStatus {

	/** اسلاگ وضعیت (با پیشوند wc- تا در لیست‌های ووکامرس رسمی باشد). */
	public const SLUG = 'wc-jaam-awaiting';

	/** برچسب فارسی. */
	public const LABEL = 'در انتظار تماس و تأیید';

	/** متای کد پیگیری. */
	public const META_TRACKING = '_jaam_tracking';

	/**
	 * ثبت هوک‌ها.
	 */
	public static function register(): void {
		add_action( 'init', array( __CLASS__, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_status' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'thankyou' ), 20 );
	}

	/**
	 * ثبت پست‌استاتوس سفارشی.
	 */
	public static function register_status(): void {
		woocommerce_register_post_status(
			self::SLUG,
			array(
				'label'                     => self::LABEL,
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				'label_count'               => _n_noop( 'در انتظار تماس و تأیید', 'در انتظار تماس و تأیید', 'jaamstore' ),
			)
		);
	}

	/**
	 * افزودن وضعیت به لیست وضعیت‌های ووکامرس (دراپ‌داون ادمین و نام‌گذاری).
	 *
	 * @param array<string, string> $statuses وضعیت‌های جاری.
	 * @return array<string, string>
	 */
	public static function add_status( array $statuses ): array {
		$rebuilt = array( self::SLUG => self::LABEL );

		foreach ( $statuses as $slug => $label ) {
			$rebuilt[ $slug ] = $label;
		}

		return $rebuilt;
	}

	/**
	 * برچسب فارسی وضعیت (برای REST پیگیری و ستون‌ها).
	 *
	 * @param string $slug اسلاگ وضعیت.
	 * @return string
	 */
	public static function label_for( string $slug ): string {
		if ( self::SLUG === $slug ) {
			return self::LABEL;
		}
		if ( function_exists( 'wc_get_order_status_name' ) ) {
			$name = (string) wc_get_order_status_name( $slug );
			if ( '' !== $name ) {
				return $name;
			}
		}

		return $slug;
	}

	/**
	 * نمایش کد پیگیری بعد از بازگشت از درگاه (همان `.success-box`).
	 *
	 * @param int $order_id شناسهٔ سفارش.
	 */
	public static function thankyou( $order_id ): void {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order_id ) : false;
		if ( ! $order ) {
			return;
		}

		$code = (string) $order->get_meta( self::META_TRACKING );
		if ( '' === $code ) {
			return;
		}
		?>
		<div class="success-box jaam-thankyou">
			<h2><?php esc_html_e( 'درخواست شما ثبت شد', 'jaamstore' ); ?></h2>
			<p><?php esc_html_e( 'کد پیگیری را نگه دارید؛ پرداخت شما در این مرحله انجام شده و سفارش در حال بررسی است.', 'jaamstore' ); ?></p>
			<div class="code-box">
				<span><?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?></span>
				<strong dir="ltr"><?php echo esc_html( $code ); ?></strong>
				<button type="button" data-copy-code aria-label="<?php esc_attr_e( 'کپی کد پیگیری', 'jaamstore' ); ?>">
					<?php echo \JaamStore\UI\Icons::get( 'Clipboard', 19 ); // phpcs:ignore ?>
				</button>
			</div>
		</div>
		<?php
	}
}
