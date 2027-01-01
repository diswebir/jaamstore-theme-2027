<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Manage structured SMS settings, defaults, sanitization, and JSON backup import/export. */
final class Settings {

	public const OPTION_KEY = 'jaam_sms_settings';

	/**
	 * Return all editable dynamic variable sources mapped to WooCommerce/WordPress data.
	 *
	 * @return array<string,string>
	 */
	public static function variable_sources(): array {
		return array(
			'otp_code'        => __( 'کد تایید OTP', 'jaamstore' ),
			'otp_ttl_seconds' => __( 'مهلت اعتبار کد (ثانیه)', 'jaamstore' ),
			'first_name'      => __( 'نام مشتری', 'jaamstore' ),
			'full_name'       => __( 'نام و نام خانوادگی', 'jaamstore' ),
			'order_code'      => __( 'کد پیگیری جم استور', 'jaamstore' ),
			'order_id'        => __( 'شماره سفارش ووکامرس', 'jaamstore' ),
			'order_total'     => __( 'مبلغ سفارش (تومان)', 'jaamstore' ),
			'order_status'    => __( 'وضعیت سفارش', 'jaamstore' ),
			'postal_code'     => __( 'کد رهگیری پستی', 'jaamstore' ),
			'postal_carrier'  => __( 'شرکت حمل (پست/تیپاکس)', 'jaamstore' ),
			'amount'          => __( 'مبلغ تراکنش کیف پول', 'jaamstore' ),
			'balance_after'   => __( 'موجودی فعلی کیف پول', 'jaamstore' ),
			'product_title'   => __( 'نام محصول', 'jaamstore' ),
			'stock_qty'       => __( 'موجودی انبار', 'jaamstore' ),
			'note'            => __( 'متن یادداشت', 'jaamstore' ),
			'brand_name'      => __( 'نام فروشگاه', 'jaamstore' ),
			'site_url'        => __( 'آدرس سایت', 'jaamstore' ),
		);
	}

	/**
	 * Return default pattern definitions for authentication, orders, admin alerts, and wallet.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public static function default_patterns(): array {
		return array(
			'otp_login'                => array(
				'label'            => __( 'کد تایید ورود و عضویت (OTP)', 'jaamstore' ),
				'code'             => '',
				'body'             => "کد تایید ورود شما به %brand%: %code%\nاعتبار: %ttl% ثانیه",
				'vars'             => array(
					'code'  => 'otp_code',
					'ttl'   => 'otp_ttl_seconds',
					'brand' => 'brand_name',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'otp',
			),
			'order_pending'            => array(
				'label'            => __( 'ثبت سفارش جدید (در انتظار پرداخت)', 'jaamstore' ),
				'code'             => '',
				'body'             => '%name% عزیز، سفارش %order% به مبلغ %total% تومان در جم استور ثبت شد.',
				'vars'             => array(
					'name'  => 'first_name',
					'order' => 'order_code',
					'total' => 'order_total',
				),
				'customer_enabled' => true,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'order_processing'         => array(
				'label'            => __( 'پرداخت موفق / در حال پردازش', 'jaamstore' ),
				'code'             => '',
				'body'             => '%name% عزیز، پرداخت سفارش %order% تأیید شد و در حال آماده‌سازی است.',
				'vars'             => array(
					'name'  => 'first_name',
					'order' => 'order_code',
					'total' => 'order_total',
				),
				'customer_enabled' => true,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'order_shipped'            => array(
				'label'            => __( 'ارسال سفارش + کد رهگیری پستی', 'jaamstore' ),
				'code'             => '',
				'body'             => '%name% عزیز، سفارش %order% از طریق %carrier% ارسال شد. کد رهگیری: %tracking%',
				'vars'             => array(
					'name'     => 'first_name',
					'order'    => 'order_code',
					'carrier'  => 'postal_carrier',
					'tracking' => 'postal_code',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'order_completed'          => array(
				'label'            => __( 'تکمیل سفارش', 'jaamstore' ),
				'code'             => '',
				'body'             => '%name% عزیز، سفارش %order% تکمیل شد. از خرید شما از جم استور سپاسگزاریم.',
				'vars'             => array(
					'name'  => 'first_name',
					'order' => 'order_code',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'order_cancelled'          => array(
				'label'            => __( 'لغو یا استرداد سفارش', 'jaamstore' ),
				'code'             => '',
				'body'             => '%name% عزیز، وضعیت سفارش %order% به «%status%» تغییر یافت.',
				'vars'             => array(
					'name'   => 'first_name',
					'order'  => 'order_code',
					'status' => 'order_status',
				),
				'customer_enabled' => true,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'order_note'               => array(
				'label'            => __( 'یادداشت جدید مشتری روی سفارش', 'jaamstore' ),
				'code'             => '',
				'body'             => 'پیام جدید درباره سفارش %order%: %note%',
				'vars'             => array(
					'order' => 'order_code',
					'note'  => 'note',
				),
				'customer_enabled' => false,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'order',
			),
			'admin_high_value'         => array(
				'label'            => __( 'هشدار فروش بالای سقف برای مدیر', 'jaamstore' ),
				'code'             => '',
				'body'             => 'فروش ویژه! سفارش %order% به مبلغ %total% تومان توسط %name% ثبت شد.',
				'vars'             => array(
					'order' => 'order_code',
					'total' => 'order_total',
					'name'  => 'full_name',
				),
				'customer_enabled' => false,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'admin',
			),
			'admin_low_stock'          => array(
				'label'            => __( 'هشدار موجودی کم کالا برای مدیر', 'jaamstore' ),
				'code'             => '',
				'body'             => 'موجودی محصول «%product%» به %stock% عدد رسید.',
				'vars'             => array(
					'product' => 'product_title',
					'stock'   => 'stock_qty',
				),
				'customer_enabled' => false,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'admin',
			),
			'wallet_topup'             => array(
				'label'            => __( 'شارژ آنلاین کیف پول جم', 'jaamstore' ),
				'code'             => '',
				'body'             => 'کیف پول جم شما به مبلغ %amount% تومان شارژ شد. موجودی فعلی: %balance% تومان',
				'vars'             => array(
					'amount'  => 'amount',
					'balance' => 'balance_after',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'wallet',
			),
			'wallet_transfer_approved' => array(
				'label'            => __( 'تأیید حواله کارت‌به‌کارت کیف پول', 'jaamstore' ),
				'code'             => '',
				'body'             => 'حواله کیف پول شما به مبلغ %amount% تومان تأیید شد. موجودی: %balance% تومان',
				'vars'             => array(
					'amount'  => 'amount',
					'balance' => 'balance_after',
				),
				'customer_enabled' => true,
				'admin_enabled'    => true,
				'mode'             => 'pattern',
				'category'         => 'wallet',
			),
			'wallet_transfer_rejected' => array(
				'label'            => __( 'رد حواله کارت‌به‌کارت کیف پول', 'jaamstore' ),
				'code'             => '',
				'body'             => 'درخواست حواله کیف پول شما تأیید نشد. علت: %note%',
				'vars'             => array(
					'note' => 'note',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'wallet',
			),
			'wallet_adjust'            => array(
				'label'            => __( 'تراکنش دستی ادمین روی کیف پول', 'jaamstore' ),
				'code'             => '',
				'body'             => 'تغییر موجودی کیف پول به مبلغ %amount% تومان ثبت شد. موجودی: %balance% تومان',
				'vars'             => array(
					'amount'  => 'amount',
					'balance' => 'balance_after',
				),
				'customer_enabled' => true,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'wallet',
			),
			'price_alert'              => array(
				'label'            => __( 'هشدار موجودشدن / تغییر قیمت کالا', 'jaamstore' ),
				'code'             => '',
				'body'             => 'خبر خوب! محصول «%product%» در جم استور به‌روزرسانی شد.',
				'vars'             => array(
					'product' => 'product_title',
				),
				'customer_enabled' => false,
				'admin_enabled'    => false,
				'mode'             => 'pattern',
				'category'         => 'admin',
			),
		);
	}

	/**
	 * Return full default SMS configuration structure.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'auth'     => array(
				'enabled'               => false,
				'auto_register'         => true,
				'merge_existing'        => true,
				'require_profile'       => false,
				'hide_lost_password'    => true,
				'replace_checkout_auth' => true,
				'allow_admin_otp'       => false,
				'form_style'            => 'island',
				'redirect_mode'         => 'referer',
				'remember_days'         => 30,
			),
			'gateway'  => array(
				'provider'             => 'ippanel_edge',
				'base_url'             => IpPanelEdgeClient::BASE_URL_DEFAULT,
				'username'             => '',
				'from_number'          => '',
				'promo_number'         => '',
				'fallback_provider'    => 'none',
				'webhook_url'          => '',
				'retry_count'          => 2,
				'timeout'              => 8,
				'low_credit_threshold' => 1000000,
				'low_credit_email'     => '',
			),
			'otp'      => array(
				'length'             => 5,
				'ttl_seconds'        => 120,
				'cooldown_seconds'   => 60,
				'max_per_phone_hour' => 5,
				'max_per_ip_hour'    => 12,
				'max_attempts'       => 5,
				'lockout_minutes'    => 15,
				'webotp_enabled'     => true,
				'fa_digits_enabled'  => true,
				'auto_submit'        => true,
				'voice_fallback'     => false,
				'phone_regex'        => '^09[0-9]{9}$',
				'whitelist'          => '',
				'blacklist'          => '',
			),
			'patterns' => self::default_patterns(),
			'events'   => array(
				'admin_mobiles'        => '',
				'high_value_threshold' => 50000000,
				'quiet_hours_enabled'  => false,
				'quiet_start'          => '23:00',
				'quiet_end'            => '08:00',
				'async_orders'         => true,
				'dlr_webhook_enabled'  => true,
			),
		);
	}

	/**
	 * Load merged SMS settings from wp_options.
	 *
	 * @return array<string,mixed>
	 */
	public static function all(): array {
		$defaults = self::defaults();
		$saved    = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}
		foreach ( array( 'auth', 'gateway', 'otp', 'events' ) as $sec ) {
			if ( is_array( $saved[ $sec ] ?? null ) ) {
				$defaults[ $sec ] = array_merge( $defaults[ $sec ], $saved[ $sec ] );
			}
		}
		if ( is_array( $saved['patterns'] ?? null ) ) {
			foreach ( $defaults['patterns'] as $key => $pat_default ) {
				if ( is_array( $saved['patterns'][ $key ] ?? null ) ) {
					$merged_vars                  = is_array( $saved['patterns'][ $key ]['vars'] ?? null )
						? $saved['patterns'][ $key ]['vars']
						: $pat_default['vars'];
					$defaults['patterns'][ $key ] = array_merge( $pat_default, $saved['patterns'][ $key ], array( 'vars' => $merged_vars ) );
				}
			}
		}
		return $defaults;
	}

	/**
	 * Retrieve a single section of SMS settings.
	 *
	 * @return array<string,mixed>
	 */
	public static function section( string $name ): array {
		$all = self::all();
		return is_array( $all[ $name ] ?? null ) ? $all[ $name ] : array();
	}

	/** Whether SMS provider credentials and primary sender line are minimally configured. */
	public static function gateway_ready(): bool {
		$gw = self::section( 'gateway' );
		if ( 'webhook' === ( $gw['provider'] ?? 'ippanel_edge' ) ) {
			return '' !== trim( (string) ( $gw['webhook_url'] ?? '' ) );
		}
		return '' !== trim( Schema::secrets()['api_key'] ) && '' !== Phone::sender_to_e164( (string) ( $gw['from_number'] ?? '' ) );
	}

	/** Whether SMS OTP login should replace email/password authentication on storefront screens. */
	public static function sms_login_active(): bool {
		$auth = self::section( 'auth' );
		if ( empty( $auth['enabled'] ) ) {
			return false;
		}
		$patterns = self::section( 'patterns' );
		$otp_pat  = is_array( $patterns['otp_login'] ?? null ) ? $patterns['otp_login'] : array();
		$has_otp  = 'pattern' !== ( $otp_pat['mode'] ?? 'pattern' ) || '' !== trim( (string) ( $otp_pat['code'] ?? '' ) );
		return self::gateway_ready() && $has_otp;
	}

	/**
	 * Sanitize a raw settings payload (for a single section or full JSON import).
	 *
	 * @param array<string,mixed> $raw Incoming payload.
	 * @return array<string,mixed>
	 */
	public static function sanitize_all( array $raw ): array {
		$base = self::all();
		if ( is_array( $raw['auth'] ?? null ) ) {
			$a            = $raw['auth'];
			$base['auth'] = array(
				'enabled'               => ! empty( $a['enabled'] ),
				'auto_register'         => ! empty( $a['auto_register'] ),
				'merge_existing'        => ! empty( $a['merge_existing'] ),
				'require_profile'       => ! empty( $a['require_profile'] ),
				'hide_lost_password'    => ! empty( $a['hide_lost_password'] ),
				'replace_checkout_auth' => ! empty( $a['replace_checkout_auth'] ),
				'allow_admin_otp'       => ! empty( $a['allow_admin_otp'] ),
				'form_style'            => in_array( $a['form_style'] ?? 'island', array( 'island', 'titanium' ), true ) ? (string) ( $a['form_style'] ?? 'island' ) : 'island',
				'redirect_mode'         => in_array( $a['redirect_mode'] ?? 'referer', array( 'referer', 'account', 'home' ), true ) ? (string) ( $a['redirect_mode'] ?? 'referer' ) : 'referer',
				'remember_days'         => max( 1, min( 365, (int) ( $a['remember_days'] ?? 30 ) ) ),
			);
		}
		if ( is_array( $raw['gateway'] ?? null ) ) {
			$g               = $raw['gateway'];
			$base_url        = IpPanelEdgeClient::normalize_base_url( (string) ( $g['base_url'] ?? IpPanelEdgeClient::BASE_URL_DEFAULT ) );
			$fallback        = (string) ( $g['fallback_provider'] ?? 'none' );
			$base['gateway'] = array(
				'provider'             => 'webhook' === ( $g['provider'] ?? 'ippanel_edge' ) ? 'webhook' : 'ippanel_edge',
				'base_url'             => $base_url,
				'username'             => sanitize_text_field( (string) ( $g['username'] ?? '' ) ),
				'from_number'          => sanitize_text_field( (string) ( $g['from_number'] ?? '' ) ),
				'promo_number'         => sanitize_text_field( (string) ( $g['promo_number'] ?? '' ) ),
				'fallback_provider'    => in_array( $fallback, array( 'none', 'votp', 'webhook' ), true ) ? $fallback : 'none',
				'webhook_url'          => esc_url_raw( trim( (string) ( $g['webhook_url'] ?? '' ) ) ),
				'retry_count'          => max( 0, min( 5, (int) ( $g['retry_count'] ?? 2 ) ) ),
				'timeout'              => max( 3, min( 30, (int) ( $g['timeout'] ?? 8 ) ) ),
				'low_credit_threshold' => max( 0, (int) ( $g['low_credit_threshold'] ?? 1000000 ) ),
				'low_credit_email'     => sanitize_email( (string) ( $g['low_credit_email'] ?? '' ) ),
			);
		}
		if ( is_array( $raw['otp'] ?? null ) ) {
			$o             = $raw['otp'];
			$regex         = sanitize_text_field( trim( (string) ( $o['phone_regex'] ?? '^09[0-9]{9}$' ) ) );
			$allowed_regex = array( '^09[0-9]{9}$', '^09\d{9}$', '^09[0-39][0-9]{8}$', '^09[0-39]\d{8}$' );
			$safe_regex    = in_array( $regex, $allowed_regex, true ) ? $regex : '^09[0-9]{9}$';
			$base['otp']   = array(
				'length'             => max( 4, min( 8, (int) ( $o['length'] ?? 5 ) ) ),
				'ttl_seconds'        => max( 30, min( 900, (int) ( $o['ttl_seconds'] ?? 120 ) ) ),
				'cooldown_seconds'   => max( 15, min( 600, (int) ( $o['cooldown_seconds'] ?? 60 ) ) ),
				'max_per_phone_hour' => max( 1, min( 50, (int) ( $o['max_per_phone_hour'] ?? 5 ) ) ),
				'max_per_ip_hour'    => max( 1, min( 200, (int) ( $o['max_per_ip_hour'] ?? 12 ) ) ),
				'max_attempts'       => max( 2, min( 15, (int) ( $o['max_attempts'] ?? 5 ) ) ),
				'lockout_minutes'    => max( 1, min( 1440, (int) ( $o['lockout_minutes'] ?? 15 ) ) ),
				'webotp_enabled'     => ! empty( $o['webotp_enabled'] ),
				'fa_digits_enabled'  => ! empty( $o['fa_digits_enabled'] ),
				'auto_submit'        => ! empty( $o['auto_submit'] ),
				'voice_fallback'     => ! empty( $o['voice_fallback'] ),
				'phone_regex'        => $safe_regex,
				'whitelist'          => sanitize_textarea_field( (string) ( $o['whitelist'] ?? '' ) ),
				'blacklist'          => sanitize_textarea_field( (string) ( $o['blacklist'] ?? '' ) ),
			);
		}
		if ( is_array( $raw['patterns'] ?? null ) ) {
			$allowed_sources = array_keys( self::variable_sources() );
			foreach ( self::default_patterns() as $key => $def ) {
				if ( ! is_array( $raw['patterns'][ $key ] ?? null ) ) {
					continue;
				}
				$p    = $raw['patterns'][ $key ];
				$mode = (string) ( $p['mode'] ?? $def['mode'] );
				$vars = array();
				if ( is_array( $p['vars'] ?? null ) ) {
					foreach ( $p['vars'] as $token => $source ) {
						$clean_token  = trim( (string) preg_replace( '/[^a-zA-Z0-9_]/', '', (string) $token ) );
						$clean_source = sanitize_key( (string) $source );
						if ( '' !== $clean_token && in_array( $clean_source, $allowed_sources, true ) ) {
							$vars[ $clean_token ] = $clean_source;
						}
					}
				}
				$base['patterns'][ $key ] = array(
					'label'            => $def['label'],
					'code'             => sanitize_text_field( trim( (string) ( $p['code'] ?? '' ) ) ),
					'body'             => sanitize_textarea_field( (string) ( $p['body'] ?? $def['body'] ) ),
					'vars'             => $vars,
					'customer_enabled' => ! empty( $p['customer_enabled'] ),
					'admin_enabled'    => ! empty( $p['admin_enabled'] ),
					'mode'             => in_array( $mode, array( 'pattern', 'webservice', 'votp' ), true ) ? $mode : 'pattern',
					'category'         => $def['category'],
				);
			}
		}
		if ( is_array( $raw['events'] ?? null ) ) {
			$e              = $raw['events'];
			$q_start        = (string) ( $e['quiet_start'] ?? '23:00' );
			$q_end          = (string) ( $e['quiet_end'] ?? '08:00' );
			$base['events'] = array(
				'admin_mobiles'        => sanitize_text_field( (string) ( $e['admin_mobiles'] ?? '' ) ),
				'high_value_threshold' => max( 0, (int) ( $e['high_value_threshold'] ?? 50000000 ) ),
				'quiet_hours_enabled'  => ! empty( $e['quiet_hours_enabled'] ),
				'quiet_start'          => 1 === preg_match( '/^\d{2}:\d{2}$/', $q_start ) ? $q_start : '23:00',
				'quiet_end'            => 1 === preg_match( '/^\d{2}:\d{2}$/', $q_end ) ? $q_end : '08:00',
				'async_orders'         => ! empty( $e['async_orders'] ),
				'dlr_webhook_enabled'  => ! empty( $e['dlr_webhook_enabled'] ),
			);
		}
		return $base;
	}

	/**
	 * Persist sanitized SMS settings and record an audit trail entry.
	 *
	 * @param array<string,mixed> $raw Incoming payload.
	 * @return array<string,mixed>
	 */
	public static function save( array $raw, string $audit_action = 'settings_saved' ): array {
		$clean = self::sanitize_all( $raw );
		update_option( self::OPTION_KEY, $clean, false );
		$sections = implode( ', ', array_keys( array_intersect_key( $raw, self::defaults() ) ) );
		Schema::log_audit( $audit_action, sprintf( 'به‌روزرسانی تنظیمات (%s)', '' !== $sections ? $sections : 'all' ) );
		return $clean;
	}

	/**
	 * Export non-secret SMS settings for JSON backup.
	 *
	 * @return array<string,mixed>
	 */
	public static function export_payload(): array {
		return array(
			'schema'   => 'jaam_sms_v1',
			'exported' => gmdate( 'c' ),
			'settings' => self::all(),
		);
	}
}
