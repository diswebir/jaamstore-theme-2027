<?php
/**
 * Production mobile OTP login/registration form (Style 5: Dynamic Island, Style 3: Obsidian Titanium).
 *
 * @var array<string,mixed> $args
 */
defined( 'ABSPATH' ) || exit;

$otp_cfg       = \JaamStore\Sms\Settings::section( 'otp' );
$auth_cfg      = \JaamStore\Sms\Settings::section( 'auth' );
$raw_style     = isset( $args['style'] ) && is_string( $args['style'] ) ? $args['style'] : (string) ( $auth_cfg['form_style'] ?? 'island' );
$form_style    = in_array( $raw_style, array( 'island', 'titanium' ), true ) ? $raw_style : 'island';
$is_titanium   = 'titanium' === $form_style;
$redirect      = isset( $args['redirect'] ) && is_string( $args['redirect'] ) ? $args['redirect'] : ( function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );
$otp_len       = max( 4, min( 8, (int) ( $otp_cfg['length'] ?? 5 ) ) );
$webotp        = ! empty( $otp_cfg['webotp_enabled'] );
$fa_dig        = ! empty( $otp_cfg['fa_digits_enabled'] );
$auto_sub      = ! empty( $otp_cfg['auto_submit'] );
$voice         = ! empty( $otp_cfg['voice_fallback'] );
$cooldown      = max( 15, (int) ( $otp_cfg['cooldown_seconds'] ?? 60 ) );
$contact_phone = function_exists( 'jaam_settings' ) ? trim( (string) ( jaam_settings( 'contact' )['phone'] ?? '' ) ) : '';
$brand_name    = function_exists( 'jaam_settings' ) ? trim( (string) ( jaam_settings( 'brand' )['name'] ?? get_bloginfo( 'name' ) ) ) : (string) get_bloginfo( 'name' );
$phone_href    = '' !== $contact_phone ? 'tel:' . preg_replace( '/[^\d+]+/', '', \JaamStore\Sms\Phone::normalize_digits( $contact_phone ) ) : '';
$otp_len_fa    = \JaamStore\Catalog\Normalizer::fa( (string) $otp_len );
?>
<div class="jaam-otp-wrap is-<?php echo esc_attr( $form_style ); ?>">
	<div class="jaam-otp-shell is-<?php echo esc_attr( $form_style ); ?>" data-otp-spotlight>
		<div class="jaam-otp-card is-<?php echo esc_attr( $form_style ); ?>"
			data-jaam-otp
			data-style="<?php echo esc_attr( $form_style ); ?>"
			data-brand="<?php echo esc_attr( $brand_name ); ?>"
			data-send-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/send' ) ); ?>"
			data-verify-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/verify' ) ); ?>"
			data-profile-url="<?php echo esc_url( rest_url( 'jaamstore/v1/sms/otp/profile' ) ); ?>"
			data-redirect="<?php echo esc_url( $redirect ); ?>"
			data-length="<?php echo esc_attr( (string) $otp_len ); ?>"
			data-cooldown="<?php echo esc_attr( (string) $cooldown ); ?>"
			data-fa-digits="<?php echo $fa_dig ? '1' : '0'; ?>"
			data-auto-submit="<?php echo $auto_sub ? '1' : '0'; ?>"
			data-webotp="<?php echo $webotp ? '1' : '0'; ?>"
			data-voice="<?php echo $voice ? '1' : '0'; ?>">

			<?php if ( $is_titanium ) : ?>
			<div class="jo-ti-top">
				<div class="jo-ti-brand">
					<span class="jo-ti-shield" aria-hidden="true">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/></svg>
					</span>
					<span><?php echo esc_html( $brand_name ); ?><em aria-hidden="true">.</em></span>
				</div>
				<span class="jo-ti-live"><i aria-hidden="true"></i><span>OTP SECURE</span></span>
			</div>
			<?php else : ?>
			<div class="jo-isl-wrap" aria-live="polite">
				<div class="jo-island" data-island-state="idle" data-otp-island>
					<span class="jo-isl-dot" aria-hidden="true"></span>
					<span class="jo-isl-text" data-otp-island-text><?php esc_html_e( 'ورود امن و سریع', 'jaamstore' ); ?></span>
					<span class="jo-isl-badge" data-otp-island-badge hidden></span>
				</div>
			</div>
			<?php endif; ?>

			<!-- STEP 1: PHONE -->
			<div class="jo-step" data-otp-step="phone">
				<div class="jo-head">
					<?php if ( ! $is_titanium ) : ?>
					<span class="jo-isl-avatar" aria-hidden="true">
						<svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="2" width="14" height="20" rx="3"/><path d="M12 18h.01"/></svg>
					</span>
					<?php endif; ?>
					<h2><?php echo esc_html( $is_titanium ? __( 'احراز هویت سریع و امن', 'jaamstore' ) : __( 'سلام! خوش آمدید', 'jaamstore' ) ); ?></h2>
					<p><?php esc_html_e( 'شماره موبایل خود را وارد کنید تا کد تایید یک‌بارمصرف برایتان پیامک شود.', 'jaamstore' ); ?></p>
				</div>

				<form class="jo-form" data-otp-form="phone" novalidate>
					<label class="jo-field">
						<span class="<?php echo $is_titanium ? 'jo-label' : 'screen-reader-text'; ?>"><?php esc_html_e( 'شماره موبایل', 'jaamstore' ); ?></span>
						<div class="jo-phone-box">
							<?php if ( ! $is_titanium ) : ?>
							<span class="jo-flag-pill" aria-hidden="true">
								<svg width="16" height="12" viewBox="0 0 24 16" xmlns="http://www.w3.org/2000/svg"><rect width="24" height="5.33" fill="#239f40"/><rect y="5.33" width="24" height="5.33" fill="#fff"/><rect y="10.66" width="24" height="5.34" fill="#da0000"/><circle cx="12" cy="8" r="1.4" fill="#da0000"/></svg>
								<bdi dir="ltr">+98</bdi>
							</span>
							<?php endif; ?>
							<input type="tel" name="phone" class="jo-phone-input" inputmode="tel" autocomplete="tel" dir="ltr" maxlength="20" placeholder="0912 345 6789" required>
						</div>
					</label>
					<input type="text" name="website" tabindex="-1" autocomplete="off" class="jo-hp" aria-hidden="true">
					<p class="jo-error" role="alert" data-otp-error hidden></p>
					<button type="submit" class="jo-submit jo-shimmer" data-otp-submit>
						<span class="jo-spinner" aria-hidden="true" hidden></span>
						<span data-otp-btn-label><?php esc_html_e( 'دریافت کد تایید', 'jaamstore' ); ?></span>
					</button>
				</form>
			</div>

			<!-- STEP 2: OTP CODE -->
			<div class="jo-step" data-otp-step="code" hidden>
				<div class="jo-head">
					<?php if ( ! $is_titanium ) : ?>
					<span class="jo-isl-avatar" aria-hidden="true">
						<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
					</span>
					<?php endif; ?>
					<h2><?php esc_html_e( 'کد تایید را وارد کنید', 'jaamstore' ); ?></h2>
					<p>
						<?php
						/* translators: %s: OTP length in Persian digits */
						echo esc_html( sprintf( __( 'کد %s رقمی ارسال‌شده به', 'jaamstore' ), $otp_len_fa ) );
						?>
						<bdi dir="ltr" class="jo-phone-label" data-otp-phone-label></bdi>
					</p>
				</div>

				<form class="jo-form" data-otp-form="code" novalidate>
					<input type="hidden" name="code" value="">
					<div class="jo-otp-grid" data-otp-cells role="group" aria-label="<?php esc_attr_e( 'کد تایید یک‌بارمصرف', 'jaamstore' ); ?>" style="--otp-count:<?php echo esc_attr( (string) $otp_len ); ?>">
						<?php for ( $i = 0; $i < $otp_len; $i++ ) : ?>
						<input
							type="text"
							class="jo-otp-cell"
							data-otp-cell="<?php echo esc_attr( (string) $i ); ?>"
							inputmode="numeric"
							maxlength="<?php echo 0 === $i ? esc_attr( (string) $otp_len ) : '1'; ?>"
							<?php if ( 0 === $i && $webotp ) : ?>
							autocomplete="one-time-code"
							<?php else : ?>
							autocomplete="off"
							<?php endif; ?>
							aria-label="<?php echo esc_attr( sprintf( /* translators: %d: digit index */ __( 'رقم %d کد تایید', 'jaamstore' ), $i + 1 ) ); ?>">
						<?php endfor; ?>
					</div>
					<p class="jo-error" role="alert" data-otp-error hidden></p>
					<button type="submit" class="jo-submit jo-shimmer" data-otp-submit>
						<span class="jo-spinner" aria-hidden="true" hidden></span>
						<span data-otp-btn-label><?php esc_html_e( 'تأیید و ورود به حساب', 'jaamstore' ); ?></span>
					</button>
					<div class="jo-actions">
						<button type="button" class="jo-link" data-otp-edit-phone><?php esc_html_e( 'ویرایش شماره', 'jaamstore' ); ?></button>
						<button type="button" class="jo-timer-btn" data-otp-resend disabled>
							<svg class="jo-ring" viewBox="0 0 24 24" aria-hidden="true">
								<circle class="track" cx="12" cy="12" r="9"></circle>
								<circle class="arc" cx="12" cy="12" r="9" stroke-dasharray="56.5" stroke-dashoffset="0" data-otp-arc></circle>
							</svg>
							<span data-otp-resend-label></span>
						</button>
					</div>
					<?php if ( $voice ) : ?>
					<button type="button" class="jo-voice-btn" data-otp-voice hidden>
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
						<span><?php esc_html_e( 'دریافت کد با تماس صوتی', 'jaamstore' ); ?></span>
					</button>
					<?php endif; ?>
				</form>
			</div>

			<!-- STEP 3: PROFILE -->
			<div class="jo-step" data-otp-step="profile" hidden>
				<div class="jo-head">
					<h2><?php esc_html_e( 'تکمیل مشخصات حساب کاربری', 'jaamstore' ); ?></h2>
					<p><?php esc_html_e( 'برای صدور فاکتور رسمی و ارسال سریع سفارش، اطلاعات زیر را یک بار وارد کنید.', 'jaamstore' ); ?></p>
				</div>
				<form class="jo-form" data-otp-form="profile" novalidate>
					<label class="jo-field">
						<span class="jo-label"><?php esc_html_e( 'نام', 'jaamstore' ); ?></span>
						<input type="text" class="jo-input" name="first_name" autocomplete="given-name" required>
					</label>
					<label class="jo-field">
						<span class="jo-label"><?php esc_html_e( 'نام خانوادگی', 'jaamstore' ); ?></span>
						<input type="text" class="jo-input" name="last_name" autocomplete="family-name" required>
					</label>
					<label class="jo-field">
						<span class="jo-label"><?php esc_html_e( 'کد ملی (۱۰ رقم)', 'jaamstore' ); ?></span>
						<input type="text" class="jo-input" name="national_code" inputmode="numeric" dir="ltr" maxlength="14" required>
					</label>
					<p class="jo-error" role="alert" data-otp-error hidden></p>
					<button type="submit" class="jo-submit jo-shimmer" data-otp-submit>
						<span class="jo-spinner" aria-hidden="true" hidden></span>
						<span data-otp-btn-label><?php esc_html_e( 'ذخیره و ورود به حساب', 'jaamstore' ); ?></span>
					</button>
				</form>
			</div>

			<!-- STEP 4: SUCCESS BURST -->
			<div class="jo-step jo-done" data-otp-step="done" hidden>
				<div class="jo-check-burst" aria-hidden="true">
					<span class="jo-check-circle">
						<svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
					</span>
					<i class="jo-dot" style="--tx:56px;--ty:-18px;--c:#ffda20"></i>
					<i class="jo-dot" style="--tx:-58px;--ty:-16px;--c:#10b981"></i>
					<i class="jo-dot" style="--tx:38px;--ty:-50px;--c:#22d3ee"></i>
					<i class="jo-dot" style="--tx:-36px;--ty:-52px;--c:#fb7185"></i>
					<i class="jo-dot" style="--tx:44px;--ty:42px;--c:#a78bfa"></i>
					<i class="jo-dot" style="--tx:-44px;--ty:44px;--c:#ffda20"></i>
				</div>
				<h2><?php esc_html_e( 'ورود با موفقیت انجام شد!', 'jaamstore' ); ?></h2>
				<p><?php esc_html_e( 'در حال انتقال به حساب کاربری…', 'jaamstore' ); ?></p>
			</div>

			<?php if ( $is_titanium ) : ?>
			<div class="jo-ti-telemetry" aria-hidden="true">
				<span>TLS 1.3</span><span>·</span><span>HMAC-SHA256</span><span>·</span><span>RATE-LIMITED</span>
			</div>
			<?php elseif ( '' !== $contact_phone ) : ?>
			<div class="jo-isl-support">
				<span><?php esc_html_e( 'نیاز به راهنمایی دارید؟', 'jaamstore' ); ?></span>
				<a href="<?php echo esc_url( $phone_href ); ?>"><bdi dir="ltr"><?php echo esc_html( \JaamStore\Catalog\Normalizer::fa( $contact_phone ) ); ?></bdi></a>
			</div>
			<?php endif; ?>
		</div>
	</div>
</div>
