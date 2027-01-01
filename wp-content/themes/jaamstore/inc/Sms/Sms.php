<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Bootstrap the JaamStore SMS, OTP authentication, and IPPanel Edge subsystem. */
final class Sms {

	/** Register schema installation, dispatcher, OTP auth, integrations, and admin UI. */
	public static function register(): void {
		add_action( 'after_switch_theme', array( Schema::class, 'install' ) );
		add_action( 'init', static fn() => Schema::install( false ), 3 );
		add_action( 'switch_theme', array( Schema::class, 'deactivate' ) );
		add_action( 'jaam_sms_cleanup', array( Schema::class, 'cleanup' ) );
		add_filter(
			'jaam_protected_payment_options',
			static function ( mixed $keys ): array {
				$list = is_array( $keys ) ? $keys : array();
				foreach ( array( Schema::SECRET_OPTION, Settings::OPTION_KEY ) as $protected_key ) {
					if ( ! in_array( $protected_key, $list, true ) ) {
						$list[] = $protected_key;
					}
				}
				return $list;
			}
		);
		Dispatcher::register();
		OtpService::register();
		Integrations::register();
		if ( is_admin() ) {
			Admin\SmsPage::register();
		}
	}
}
