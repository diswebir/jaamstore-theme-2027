<?php
/**
 * Template Name: پیگیری سفارش
 *
 * jaamstore — استعلام وضعیت سفارش با کد پیگیری + موبایل (فاز ۶).
 *
 * @package JaamStore
 */

use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();

$prefill = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : ''; // phpcs:ignore
$support = (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_mobile', '' );
?>
<div class="wrap inner-page">
	<?php get_template_part( 'template-parts/ui/crumbs', null, array( 'items' => array( __( 'پیگیری سفارش', 'jaamstore' ) ) ) ); ?>

	<div class="tracking-area">
		<div class="tracking-title">
			<div class="empty-symbol"><?php echo Icons::get( 'PackageCheck', 28 ); // phpcs:ignore ?></div>
			<h1><?php esc_html_e( 'پیگیری سفارش', 'jaamstore' ); ?></h1>
			<p><?php esc_html_e( 'کد پیگیری و شماره موبایل زمان ثبت درخواست را وارد کنید.', 'jaamstore' ); ?></p>
		</div>

		<form class="form-panel" novalidate data-tracing-form>
			<label>
				<?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?>
				<input required name="code" dir="ltr" maxlength="32" placeholder="<?php esc_attr_e( 'کد دریافتی پس از ثبت درخواست', 'jaamstore' ); ?>" value="<?php echo esc_attr( $prefill ); ?>">
			</label>
			<label>
				<?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
				<input required name="phone" type="tel" dir="ltr" inputmode="tel" maxlength="15" placeholder="۰۹۱۲۱۲۳۴۵۶۷">
			</label>
			<p class="form-error" role="alert" data-tracing-error hidden></p>
			<button class="button yellow" type="submit" data-tracing-submit>
				<?php esc_html_e( 'پیگیری درخواست', 'jaamstore' ); ?>
				<?php echo Icons::get( 'ArrowLeft', 18 ); // phpcs:ignore ?>
			</button>
		</form>

		<div class="tracking-result" role="status" data-tracing-result hidden></div>

		<p><?php esc_html_e( 'برای پیگیری سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.', 'jaamstore' ); ?></p>
		<a class="support-link" href="<?php echo esc_url( 'tel:' . $support ); ?>">
			<?php echo Icons::get( 'Headset', 21 ); // phpcs:ignore ?>
			<span><?php esc_html_e( 'مشاوره خرید', 'jaamstore' ); ?></span>
			<b dir="ltr"><?php echo esc_html( (string) \JaamStore\Admin\ThemeOptions\OptionsSchema::get( 'contact.support_label', '' ) ); ?></b>
		</a>
	</div>
</div>
<?php
get_footer();
