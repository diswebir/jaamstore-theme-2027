<?php
/**
 * Mobile OTP login/registration form rendered when SMS login replaces email auth.
 *
 * @var array<string,mixed> $args
 */
defined( 'ABSPATH' ) || exit;

$otp_cfg  = \JaamStore\Sms\Settings::section( 'otp' );
$redirect = isset( $args['redirect'] ) && is_string( $args['redirect'] ) ? $args['redirect'] : ( function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );
$otp_len  = max( 4, min( 8, (int) ( $otp_cfg['length'] ?? 5 ) ) );
$webotp   = ! empty( $otp_cfg['webotp_enabled'] );
$fa_dig   = ! empty( $otp_cfg['fa_digits_enabled'] );
$auto_sub = ! empty( $otp_cfg['auto_submit'] );
$voice    = ! empty( $otp_cfg['voice_fallback'] );
$cooldown = max( 15, (int) ( $otp_cfg['cooldown_seconds'] ?? 60 ) );
?>
<div class="jaam-otp-card"
	data-jaam-otp
	data-send-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/send' ) ); ?>"
	data-verify-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/verify' ) ); ?>"
	data-profile-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/profile' ) ); ?>"
	data-redirect="<?php echo esc_url( $redirect ); ?>"
	data-length="<?php echo esc_attr( (string) $otp_len ); ?>"
	data-cooldown="<?php echo esc_attr( (string) $cooldown ); ?>"
	data-fa-digits="<?php echo $fa_dig ? '1' : '0'; ?>"
	data-auto-submit="<?php echo $auto_sub ? '1' : '0'; ?>"
	data-voice="<?php echo $voice ? '1' : '0'; ?>">

	<div class="jaam-otp-step" data-otp-step="phone">
		<h2><?php esc_html_e( 'ورود یا ثبت‌نام با شماره موبایل', 'jaamstore' ); ?></h2>
		<p class="jaam-otp-lead"><?php esc_html_e( 'شماره موبایل خود را وارد کنید تا کد تایید یک‌بارمصرف برایتان پیامک شود.', 'jaamstore' ); ?></p>
		<form class="jaam-otp-form" data-otp-form="phone" novalidate>
			<label class="jaam-otp-field">
				<span><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?></span>
				<input type="tel" name="phone" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="16" placeholder="09123456789" required>
			</label>
			<input type="text" name="website" tabindex="-1" autocomplete="off" class="jaam-otp-hp" aria-hidden="true">
			<p class="jaam-otp-error" role="alert" data-otp-error hidden></p>
			<button type="submit" class="button yellow jaam-otp-submit"><?php esc_html_e( 'دریافت کد تایید', 'jaamstore' ); ?></button>
		</form>
	</div>

	<div class="jaam-otp-step" data-otp-step="code" hidden>
		<h2><?php esc_html_e( 'کد تایید را وارد کنید', 'jaamstore' ); ?></h2>
		<p class="jaam-otp-lead">
			<?php
			/* translators: %s: OTP length */
			echo esc_html( sprintf( __( 'کد %s رقمی ارسال‌شده به شماره زیر را وارد کنید:', 'jaamstore' ), \JaamStore\Catalog\Normalizer::fa( (string) $otp_len ) ) );
			?>
			<bdi dir="ltr" class="jaam-otp-phone-label" data-otp-phone-label></bdi>
		</p>
		<form class="jaam-otp-form" data-otp-form="code" novalidate>
			<label class="jaam-otp-field">
				<span class="screen-reader-text"><?php esc_html_e( 'کد تایید', 'jaamstore' ); ?></span>
				<input type="text" name="code" class="jaam-otp-code-input" inputmode="numeric" dir="ltr" maxlength="<?php echo esc_attr( (string) $otp_len ); ?>" <?php echo $webotp ? 'autocomplete="one-time-code"' : 'autocomplete="off"'; ?> placeholder="<?php echo esc_attr( str_repeat( '•', $otp_len ) ); ?>" required>
			</label>
			<p class="jaam-otp-error" role="alert" data-otp-error hidden></p>
			<button type="submit" class="button yellow jaam-otp-submit"><?php esc_html_e( 'تایید و ورود', 'jaamstore' ); ?></button>
			<div class="jaam-otp-actions">
				<button type="button" class="jaam-otp-link" data-otp-edit-phone><?php esc_html_e( 'ویرایش شماره', 'jaamstore' ); ?></button>
				<button type="button" class="jaam-otp-link" data-otp-resend disabled></button>
				<?php if ( $voice ) : ?>
				<button type="button" class="jaam-otp-link" data-otp-voice hidden><?php esc_html_e( 'ارسال کد با تماس صوتی', 'jaamstore' ); ?></button>
				<?php endif; ?>
			</div>
		</form>
	</div>

	<div class="jaam-otp-step" data-otp-step="profile" hidden>
		<h2><?php esc_html_e( 'تکمیل مشخصات حساب کاربری', 'jaamstore' ); ?></h2>
		<p class="jaam-otp-lead"><?php esc_html_e( 'برای صدور فاکتور و ارسال سریع سفارش، نام و کد ملی خود را تکمیل کنید.', 'jaamstore' ); ?></p>
		<form class="jaam-otp-form" data-otp-form="profile" novalidate>
			<label class="jaam-otp-field">
				<span><?php esc_html_e( 'نام', 'jaamstore' ); ?></span>
				<input type="text" name="first_name" autocomplete="given-name" required>
			</label>
			<label class="jaam-otp-field">
				<span><?php esc_html_e( 'نام خانوادگی', 'jaamstore' ); ?></span>
				<input type="text" name="last_name" autocomplete="family-name" required>
			</label>
			<label class="jaam-otp-field">
				<span><?php esc_html_e( 'کد ملی (۱۰ رقم)', 'jaamstore' ); ?></span>
				<input type="text" name="national_code" inputmode="numeric" dir="ltr" maxlength="10" required>
			</label>
			<p class="jaam-otp-error" role="alert" data-otp-error hidden></p>
			<button type="submit" class="button yellow jaam-otp-submit"><?php esc_html_e( 'ذخیره و ورود به حساب', 'jaamstore' ); ?></button>
		</form>
	</div>
</div>
