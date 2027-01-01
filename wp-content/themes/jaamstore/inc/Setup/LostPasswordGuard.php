<?php
declare(strict_types=1);
namespace JaamStore\Setup;

/** Prevent user enumeration on email-based password reset requests. */
final class LostPasswordGuard {
	/** Register hooks for WooCommerce and WordPress lost-password flows. */
	public static function register(): void {
		add_action( 'lostpassword_post', array( self::class, 'on_lostpassword_post' ), 999, 2 );
		add_filter( 'wp_login_errors', array( self::class, 'filter_login_errors' ), 10, 1 );
	}

	/**
	 * Determine whether the email-based lost-password guard is active.
	 *
	 * Hook `jaam_lost_password_email_guard` and return false when SMS OTP login
	 * replaces email/password authentication.
	 */
	public static function is_enabled(): bool {
		return (bool) apply_filters( 'jaam_lost_password_email_guard', true );
	}

	/** Return the neutral confirmation notice displayed for both existing and unknown accounts. */
	public static function neutral_notice(): string {
		return __( 'اگر کاربر سایت باشید، ایمیل بازیابی گذرواژه برای شما ارسال شد.', 'jaamstore' );
	}

	/** Return the neutral confirmation body text displayed after submitting the form. */
	public static function neutral_detail(): string {
		return __( 'اگر کاربر سایت باشید و حسابی با این نام کاربری یا ایمیل ثبت شده باشد، ایمیل بازیابی گذرواژه برای شما ارسال شد. لطفاً صندوق ورودی و پوشه هرزنامه (Spam) را بررسی کنید و پیش از درخواست مجدد، دست‌کم ۱۰ دقیقه صبر کنید.', 'jaamstore' );
	}

	/**
	 * Decide whether a missing-user lost-password submission should return a neutral success response.
	 *
	 * @param \WP_Error $errors        Validation errors collected so far.
	 * @param mixed     $user_data     Resolved user object or false when no user matches.
	 * @param string    $login         Submitted username or email value.
	 * @param bool      $is_core_login Whether the request originates from wp-login.php.
	 */
	public static function should_intercept_missing_user( \WP_Error $errors, mixed $user_data, string $login, bool $is_core_login ): bool {
		if ( $user_data instanceof \WP_User || '' === trim( $login ) ) {
			return false;
		}
		$codes = $errors->get_error_codes();
		if ( array() === $codes ) {
			return true;
		}
		return $is_core_login && array( 'invalid_email' ) === $codes;
	}

	/**
	 * Short-circuit missing-account reset requests before any email or reset key is generated.
	 *
	 * @param \WP_Error $errors    Validation errors collected before user lookup completes.
	 * @param mixed     $user_data Matched user object or false if no account was found.
	 */
	public static function on_lostpassword_post( \WP_Error $errors, mixed $user_data ): void {
		if ( ! self::is_enabled() || headers_sent() ) {
			return;
		}
		if ( isset( $_POST['wc_reset_password'], $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ) {
			$nonce = '';
			if ( isset( $_REQUEST['woocommerce-lost-password-nonce'] ) && is_string( $_REQUEST['woocommerce-lost-password-nonce'] ) ) {
				$nonce = sanitize_text_field( wp_unslash( $_REQUEST['woocommerce-lost-password-nonce'] ) );
			} elseif ( isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ) {
				$nonce = sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) );
			}
			if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'lost_password' ) ) {
				return;
			}
			$login = sanitize_user( wp_unslash( $_POST['user_login'] ) );
			if ( ! self::should_intercept_missing_user( $errors, $user_data, $login, false ) ) {
				return;
			}
			if ( function_exists( 'wc_get_account_endpoint_url' ) ) {
				wp_safe_redirect( add_query_arg( 'reset-link-sent', 'true', wc_get_account_endpoint_url( 'lost-password' ) ) );
				exit;
			}
			return;
		}

		$pagenow = isset( $GLOBALS['pagenow'] ) && is_string( $GLOBALS['pagenow'] ) ? $GLOBALS['pagenow'] : '';
		if ( 'wp-login.php' !== $pagenow ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- WordPress core wp-login.php lostpassword POST does not emit a nonce.
		$core_login = isset( $_POST['user_login'] ) && is_string( $_POST['user_login'] ) ? sanitize_text_field( wp_unslash( $_POST['user_login'] ) ) : '';
		if ( ! self::should_intercept_missing_user( $errors, $user_data, $core_login, true ) ) {
			return;
		}
		$fallback = add_query_arg( 'checkemail', 'confirm', wp_login_url() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core wp-login.php lostpassword redirect target.
		$requested = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : '';
		$redirect  = '' !== $requested ? wp_validate_redirect( $requested, $fallback ) : $fallback;
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Keep wp-login.php?checkemail=confirm text neutral and aligned with WooCommerce.
	 *
	 * @param \WP_Error $errors Login screen message container.
	 */
	public static function filter_login_errors( \WP_Error $errors ): \WP_Error {
		if ( ! self::is_enabled() ) {
			return $errors;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status flag from wp-login.php redirect.
		$status = isset( $_GET['checkemail'] ) && is_string( $_GET['checkemail'] ) ? sanitize_key( wp_unslash( $_GET['checkemail'] ) ) : '';
		if ( 'confirm' !== $status ) {
			return $errors;
		}
		$errors->remove( 'confirm' );
		$message = sprintf(
			'%s <a href="%s">%s</a>',
			esc_html( self::neutral_notice() ),
			esc_url( wp_login_url() ),
			esc_html__( 'بازگشت به صفحه ورود', 'jaamstore' )
		);
		$errors->add( 'confirm', $message, 'message' );
		return $errors;
	}
}
