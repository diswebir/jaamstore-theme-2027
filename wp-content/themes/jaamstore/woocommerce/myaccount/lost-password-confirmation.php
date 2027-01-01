<?php
/**
 * Lost password confirmation text.
 *
 * Overrides WooCommerce's confirmation template to show an identical neutral
 * message whether or not an account exists for the submitted username/email.
 *
 * @see     https://woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates
 * @version 3.9.0
 */

defined( 'ABSPATH' ) || exit;

$jaam_confirmation_notice = \JaamStore\Setup\LostPasswordGuard::is_enabled()
	? \JaamStore\Setup\LostPasswordGuard::neutral_notice()
	: __( 'ایمیل بازیابی گذرواژه ارسال شد.', 'jaamstore' );

$jaam_confirmation_detail = \JaamStore\Setup\LostPasswordGuard::is_enabled()
	? \JaamStore\Setup\LostPasswordGuard::neutral_detail()
	: __( 'یک ایمیل بازیابی گذرواژه به نشانی ثبت‌شده در حساب شما ارسال شد. ممکن است دریافت آن چند دقیقه طول بکشد؛ لطفاً پیش از تلاش مجدد دست‌کم ۱۰ دقیقه صبر کنید.', 'jaamstore' );

$jaam_filtered_detail = apply_filters( 'woocommerce_lost_password_confirmation_message', $jaam_confirmation_detail );

wc_print_notice( esc_html( $jaam_confirmation_notice ) );

do_action( 'woocommerce_before_lost_password_confirmation_message' );
?>

<p><?php echo esc_html( is_string( $jaam_filtered_detail ) ? $jaam_filtered_detail : $jaam_confirmation_detail ); ?></p>

<?php do_action( 'woocommerce_after_lost_password_confirmation_message' ); ?>
