<?php
/**
 * Template Name: پیگیری سفارش
 *
 * صفحه «پیگیری سفارش» (TrackingPage رفرنس — orders.tsx): فرم کد+موبایل،
 * نتیجه با برچسب وضعیت ووکامرس، تاریخ و مبلغ؛ رفتار در orders.js است.
 *
 * @package JaamStore
 */

use JaamStore\UI\Icons;

get_header();

// کد پیش‌فرض از لینک موفقیت (?code=JM...) — فقط برای مقدار اولیه input.
$default_code = '';
if ( isset( $_GET['code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- فقط خواندن مقدار اولیه فرم عمومی است.
	$raw_code     = wp_unslash( $_GET['code'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- بلافاصله sanitize می‌شود.
	$default_code = function_exists( 'sanitize_text_field' )
		? sanitize_text_field( (string) $raw_code )
		: trim( (string) $raw_code );
}
?>
<main id="main-content">
	<div class="wrap inner-page">
		<?php
		get_template_part(
			'template-parts/ui/crumbs',
			null,
			array(
				'items' => array( __( 'پیگیری سفارش', 'jaamstore' ) ),
				'auto'  => false,
			)
		);
		?>
		<div class="tracking-area">
			<div class="tracking-title">
				<div class="empty-symbol">
					<?php echo Icons::get( 'package-check', 33 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</div>
				<h1><?php esc_html_e( 'پیگیری سفارش', 'jaamstore' ); ?></h1>
				<p><?php esc_html_e( 'کد پیگیری و شماره موبایل زمان ثبت درخواست را وارد کنید.', 'jaamstore' ); ?></p>
			</div>

			<form class="form-panel" data-jaam-tracking-form novalidate>
				<label>
					<?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?>
					<input
						required
						name="code"
						data-jaam-tracking-code
						placeholder="<?php esc_attr_e( 'کد دریافتی پس از ثبت درخواست', 'jaamstore' ); ?>"
						dir="ltr"
						maxlength="32"
						value="<?php echo esc_attr( $default_code ); ?>"
					>
				</label>
				<label>
					<?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?>
					<input
						required
						name="phone"
						data-jaam-tracking-phone
						placeholder="<?php esc_attr_e( '۰۹۱۲۱۲۳۴۵۶۷', 'jaamstore' ); ?>"
						type="tel"
						inputmode="tel"
						dir="ltr"
						maxlength="15"
					>
				</label>
				<p class="form-error" role="alert" data-jaam-tracking-error hidden></p>
				<button type="submit" class="button yellow" data-jaam-tracking-submit>
					<span data-jaam-tracking-submit-label><?php esc_html_e( 'پیگیری درخواست', 'jaamstore' ); ?></span>
					<?php echo Icons::get( 'arrow-left', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				</button>
			</form>

			<div class="tracking-result" role="status" data-jaam-tracking-result hidden>
				<strong>
					<?php echo Icons::get( 'badge-check', 20 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
					<span data-jaam-tracking-status></span>
				</strong>
				<p>
					<?php esc_html_e( 'کد درخواست:', 'jaamstore' ); ?>
					<bdi data-jaam-tracking-result-code></bdi>
					•
					<span data-jaam-tracking-date></span>
				</p>
				<p>
					<?php esc_html_e( 'مبلغ تقریبی:', 'jaamstore' ); ?>
					<span data-jaam-tracking-total></span>
				</p>
			</div>

			<p><?php esc_html_e( 'برای پیگیری سفارش‌های سایت اصلی با پشتیبانی تماس بگیرید.', 'jaamstore' ); ?></p>
			<?php get_template_part( 'template-parts/ui/support-link' ); ?>
		</div>
	</div>
</main>

<?php get_footer(); ?>
