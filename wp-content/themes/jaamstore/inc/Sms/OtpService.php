<?php
declare(strict_types=1);
namespace JaamStore\Sms;

use JaamStore\Commerce\Orders;

/** Secure OTP generation, rate limiting, verification, and mobile-first user authentication. */
final class OtpService {

	/** Register REST endpoints and session cookie lifetime filter. */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
		add_filter( 'auth_cookie_expiration', array( self::class, 'cookie_expiration' ), 10, 3 );
	}

	/** Apply admin-configured remember-me duration when SMS login is active. */
	public static function cookie_expiration( int $length, int $user_id, bool $remember ): int {
		if ( ! $remember || ! Settings::sms_login_active() ) {
			return $length;
		}
		$days = max( 1, min( 365, (int) ( Settings::section( 'auth' )['remember_days'] ?? 30 ) ) );
		return $days * DAY_IN_SECONDS;
	}

	/** Register OTP send, verify, and post-login profile completion REST routes. */
	public static function register_routes(): void {
		register_rest_route(
			'jaamstore/v1',
			'/sms/otp/send',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_send' ),
				'permission_callback' => array( self::class, 'check_same_origin' ),
			)
		);
		register_rest_route(
			'jaamstore/v1',
			'/sms/otp/verify',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_verify' ),
				'permission_callback' => array( self::class, 'check_same_origin' ),
			)
		);
		register_rest_route(
			'jaamstore/v1',
			'/sms/otp/profile',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'rest_save_profile' ),
				'permission_callback' => static fn(): bool => is_user_logged_in(),
			)
		);
	}

	/** Reject cross-site POST requests to public OTP endpoints when browser origin metadata is present. */
	public static function check_same_origin( \WP_REST_Request $request ): bool {
		$fetch_site = strtolower( trim( (string) $request->get_header( 'sec-fetch-site' ) ) );
		if ( 'cross-site' === $fetch_site ) {
			return false;
		}
		$origin = (string) $request->get_header( 'origin' );
		if ( '' === $origin ) {
			return '1' === trim( (string) $request->get_header( 'x-jaam-otp' ) );
		}
		$site_host   = wp_parse_url( home_url(), PHP_URL_HOST );
		$origin_host = wp_parse_url( $origin, PHP_URL_HOST );
		if ( ! is_string( $site_host ) || ! is_string( $origin_host ) || strtolower( $site_host ) !== strtolower( $origin_host ) ) {
			return false;
		}
		$site_scheme   = strtolower( (string) ( wp_parse_url( home_url(), PHP_URL_SCHEME ) ?? 'http' ) );
		$origin_scheme = strtolower( (string) ( wp_parse_url( $origin, PHP_URL_SCHEME ) ?? 'http' ) );
		$site_port     = wp_parse_url( home_url(), PHP_URL_PORT ) ?? ( 'https' === $site_scheme ? 443 : 80 );
		$origin_port   = wp_parse_url( $origin, PHP_URL_PORT ) ?? ( 'https' === $origin_scheme ? 443 : 80 );
		return (int) $site_port === (int) $origin_port;
	}

	/** Generate a cryptographically random zero-padded numeric OTP code. */
	public static function generate_code( int $length = 5 ): string {
		$len = max( 4, min( 8, $length ) );
		$max = (int) ( 10 ** $len ) - 1;
		return str_pad( (string) random_int( 0, $max ), $len, '0', STR_PAD_LEFT );
	}

	/** REST handler: request an OTP SMS for a mobile number. */
	public static function rest_send( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! Settings::sms_login_active() ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'ورود با پیامک فعال نیست.', 'jaamstore' ),
				),
				403
			);
		}
		$body     = $request->get_json_params();
		$params   = is_array( $body ) ? $body : $request->get_params();
		$honeypot = isset( $params['website'] ) && is_string( $params['website'] ) ? trim( $params['website'] ) : '';
		if ( '' !== $honeypot ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'درخواست نامعتبر است.', 'jaamstore' ),
				),
				400
			);
		}

		$otp_cfg = Settings::section( 'otp' );
		$regex   = (string) ( $otp_cfg['phone_regex'] ?? '^09[0-9]{9}$' );
		$raw     = isset( $params['phone'] ) && is_string( $params['phone'] ) ? $params['phone'] : '';
		$phone   = Phone::to_local( $raw, $regex );
		if ( '' === $phone ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'لطفاً یک شماره موبایل معتبر ۱۱ رقمی (شروع با ۰۹) وارد کنید.', 'jaamstore' ),
				),
				422
			);
		}

		$ip          = Phone::client_ip();
		$whitelisted = Phone::matches_list( (string) ( $otp_cfg['whitelist'] ?? '' ), $phone, $ip );
		if ( ! $whitelisted && Phone::matches_list( (string) ( $otp_cfg['blacklist'] ?? '' ), $phone, $ip ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'امکان ارسال پیامک به این شماره وجود ندارد.', 'jaamstore' ),
				),
				403
			);
		}

		$phone_hash = Schema::hmac( $phone );
		$ip_hash    = Schema::hmac( $ip );
		$lock_key   = 'jaam_sms_lock_' . substr( $phone_hash, 0, 20 );
		if ( ! $whitelisted && get_transient( $lock_key ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'به‌دلیل تلاش‌های ناموفق متوالی، ارسال کد موقتاً قفل شده است. لطفاً کمی بعد تلاش کنید.', 'jaamstore' ),
				),
				429
			);
		}

		global $wpdb;
		$now       = time();
		$cooldown  = max( 15, (int) ( $otp_cfg['cooldown_seconds'] ?? 60 ) );
		$lock_name = 'jaam_otp_' . substr( $phone_hash, 0, 16 );
		$got_lock  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
		if ( 1 !== $got_lock ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'درخواست قبلی شما در حال پردازش است؛ لطفاً لحظه‌ای صبر کنید.', 'jaamstore' ),
				),
				429
			);
		}
		try {
			if ( ! $whitelisted ) {
				$last_created = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT MAX(created_at) FROM {$wpdb->prefix}jaam_sms_otps WHERE phone_hash = %s",
						$phone_hash
					)
				);
				if ( $last_created > 0 && ( $now - $last_created ) < $cooldown ) {
					$wait = $cooldown - ( $now - $last_created );
					return new \WP_REST_Response(
						array(
							'ok'       => false,
							'cooldown' => $wait,
							/* translators: %d: remaining seconds */
							'message'  => sprintf( __( 'لطفاً %d ثانیه دیگر برای ارسال مجدد صبر کنید.', 'jaamstore' ), $wait ),
						),
						429
					);
				}
				$hour_ago   = $now - HOUR_IN_SECONDS;
				$phone_hits = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_otps WHERE phone_hash = %s AND created_at > %d", $phone_hash, $hour_ago ) );
				if ( $phone_hits >= max( 1, (int) ( $otp_cfg['max_per_phone_hour'] ?? 5 ) ) ) {
					return new \WP_REST_Response(
						array(
							'ok'      => false,
							'message' => __( 'تعداد درخواست‌های شما برای این شماره به سقف مجاز ساعتی رسیده است.', 'jaamstore' ),
						),
						429
					);
				}
				$ip_hits = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_otps WHERE ip_hash = %s AND created_at > %d", $ip_hash, $hour_ago ) );
				if ( $ip_hits >= max( 1, (int) ( $otp_cfg['max_per_ip_hour'] ?? 12 ) ) ) {
					return new \WP_REST_Response(
						array(
							'ok'      => false,
							'message' => __( 'تعداد درخواست‌ها از این شبکه به سقف مجاز ساعتی رسیده است.', 'jaamstore' ),
						),
						429
					);
				}
			}

			$len  = max( 4, min( 8, (int) ( $otp_cfg['length'] ?? 5 ) ) );
			$ttl  = max( 30, (int) ( $otp_cfg['ttl_seconds'] ?? 120 ) );
			$code = self::generate_code( $len );

			$wpdb->insert(
				$wpdb->prefix . 'jaam_sms_otps',
				array(
					'phone_hash'  => $phone_hash,
					'ip_hash'     => $ip_hash,
					'code_hash'   => Schema::hmac( $phone . ':' . $code ),
					'purpose'     => 'login',
					'attempts'    => 0,
					'expires_at'  => $now + $ttl,
					'created_at'  => $now,
					'consumed_at' => 0,
				),
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d' )
			);
			$otp_id = (int) $wpdb->insert_id;

			$send_meta = array( 'force_sync' => true );
			if ( ! empty( $params['voice'] ) && ! empty( $otp_cfg['voice_fallback'] ) ) {
				$send_meta['override_mode'] = 'votp';
			}
			$res = Dispatcher::send_event(
				'otp_login',
				$phone,
				array(
					'otp_code'        => $code,
					'otp_ttl_seconds' => $ttl,
				),
				$send_meta
			);

			if ( ! $res['ok'] ) {
				// Never burn the user's cooldown or hourly quota when the gateway fails to dispatch.
				if ( $otp_id > 0 ) {
					$wpdb->delete( $wpdb->prefix . 'jaam_sms_otps', array( 'id' => $otp_id ), array( '%d' ) );
				}
				return new \WP_REST_Response(
					array(
						'ok'      => false,
						'message' => __( 'ارسال پیامک با خطا مواجه شد. لطفاً لحظاتی دیگر دوباره تلاش کنید.', 'jaamstore' ),
					),
					502
				);
			}

			// Invalidate any older unconsumed OTP codes for this phone number.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}jaam_sms_otps SET consumed_at = %d WHERE phone_hash = %s AND consumed_at = 0 AND id <> %d",
					$now,
					$phone_hash,
					$otp_id
				)
			);
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}

		return new \WP_REST_Response(
			array(
				'ok'             => true,
				'phone_masked'   => Phone::mask( $phone ),
				'length'         => $len,
				'ttl'            => $ttl,
				'cooldown'       => $cooldown,
				'voice_fallback' => ! empty( $otp_cfg['voice_fallback'] ),
				'message'        => __( 'کد تایید ارسال شد.', 'jaamstore' ),
			),
			200
		);
	}

	/** REST handler: verify an OTP code and authenticate or register the customer. */
	public static function rest_verify( \WP_REST_Request $request ): \WP_REST_Response {
		if ( ! Settings::sms_login_active() ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'ورود با پیامک فعال نیست.', 'jaamstore' ),
				),
				403
			);
		}
		$body    = $request->get_json_params();
		$params  = is_array( $body ) ? $body : $request->get_params();
		$otp_cfg = Settings::section( 'otp' );
		$regex   = (string) ( $otp_cfg['phone_regex'] ?? '^09[0-9]{9}$' );
		$phone   = Phone::to_local( isset( $params['phone'] ) && is_string( $params['phone'] ) ? $params['phone'] : '', $regex );
		$code    = preg_replace( '/\D+/', '', Phone::normalize_digits( isset( $params['code'] ) && is_string( $params['code'] ) ? $params['code'] : '' ) );
		if ( '' === $phone || ! is_string( $code ) || '' === $code ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'شماره موبایل یا کد تایید نامعتبر است.', 'jaamstore' ),
				),
				422
			);
		}

		$ip          = Phone::client_ip();
		$whitelisted = Phone::matches_list( (string) ( $otp_cfg['whitelist'] ?? '' ), $phone, $ip );
		if ( ! $whitelisted && Phone::matches_list( (string) ( $otp_cfg['blacklist'] ?? '' ), $phone, $ip ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'امکان ورود با این شماره وجود ندارد.', 'jaamstore' ),
				),
				403
			);
		}
		if ( ! $whitelisted ) {
			$bucket = (int) floor( time() / ( 15 * MINUTE_IN_SECONDS ) );
			$ip_key = 'jaam_otp_vip_' . substr( Schema::hmac( $ip . ':' . $bucket ), 0, 20 );
			$hits   = (int) get_transient( $ip_key );
			if ( $hits >= 25 ) {
				return new \WP_REST_Response(
					array(
						'ok'      => false,
						'message' => __( 'تعداد تلاش‌های بررسی کد از این آدرس بیش از حد مجاز است؛ لطفاً بعداً تلاش کنید.', 'jaamstore' ),
					),
					429
				);
			}
			set_transient( $ip_key, $hits + 1, 15 * MINUTE_IN_SECONDS );
		}

		$phone_hash = Schema::hmac( $phone );
		$lock_key   = 'jaam_sms_lock_' . substr( $phone_hash, 0, 20 );
		if ( get_transient( $lock_key ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'حساب شما موقتاً برای بررسی کد تایید قفل است.', 'jaamstore' ),
				),
				429
			);
		}

		global $wpdb;
		$lock_name = 'jaam_otp_v_' . substr( $phone_hash, 0, 16 );
		$got_lock  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 3)', $lock_name ) );
		if ( 1 !== $got_lock ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'درخواست قبلی در حال بررسی است؛ لطفاً لحظه‌ای صبر کنید.', 'jaamstore' ),
				),
				429
			);
		}
		try {
			$now = time();
			$row = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}jaam_sms_otps WHERE phone_hash = %s AND consumed_at = 0 ORDER BY id DESC LIMIT 1",
					$phone_hash
				),
				ARRAY_A
			);
			if ( ! is_array( $row ) || (int) $row['expires_at'] < $now ) {
				return new \WP_REST_Response(
					array(
						'ok'      => false,
						'message' => __( 'کد تایید منقضی شده است. لطفاً کد جدید دریافت کنید.', 'jaamstore' ),
					),
					400
				);
			}

			$expected     = (string) $row['code_hash'];
			$actual       = Schema::hmac( $phone . ':' . $code );
			$max_attempts = max( 2, (int) ( $otp_cfg['max_attempts'] ?? 5 ) );
			if ( ! hash_equals( $expected, $actual ) ) {
				$wpdb->query(
					$wpdb->prepare(
						"UPDATE {$wpdb->prefix}jaam_sms_otps SET attempts = attempts + 1 WHERE id = %d AND consumed_at = 0 AND attempts < %d",
						(int) $row['id'],
						$max_attempts
					)
				);
				$attempts = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT attempts FROM {$wpdb->prefix}jaam_sms_otps WHERE id = %d",
						(int) $row['id']
					)
				);
				if ( $attempts >= $max_attempts ) {
					$lock_mins = max( 1, (int) ( $otp_cfg['lockout_minutes'] ?? 15 ) );
					set_transient( $lock_key, '1', $lock_mins * MINUTE_IN_SECONDS );
					$wpdb->update( $wpdb->prefix . 'jaam_sms_otps', array( 'consumed_at' => $now ), array( 'id' => (int) $row['id'] ), array( '%d' ), array( '%d' ) );
					return new \WP_REST_Response(
						array(
							'ok'      => false,
							'message' => __( 'تعداد تلاش‌های اشتباه بیش از حد مجاز بود. لطفاً دقایقی دیگر کد جدید بگیرید.', 'jaamstore' ),
						),
						429
					);
				}
				return new \WP_REST_Response(
					array(
						'ok'      => false,
						'message' => __( 'کد تایید واردشده صحیح نیست.', 'jaamstore' ),
					),
					400
				);
			}

			// Mark single-use OTP consumed atomically.
			$consumed = $wpdb->query(
				$wpdb->prepare(
					"UPDATE {$wpdb->prefix}jaam_sms_otps SET consumed_at = %d WHERE id = %d AND consumed_at = 0",
					$now,
					(int) $row['id']
				)
			);
			if ( 1 !== $consumed ) {
				return new \WP_REST_Response(
					array(
						'ok'      => false,
						'message' => __( 'این کد قبلاً استفاده شده است.', 'jaamstore' ),
					),
					400
				);
			}
		} finally {
			$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		}

		$user_res = self::authenticate_or_register( $phone );
		if ( ! $user_res['ok'] ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => $user_res['message'],
				),
				403
			);
		}

		$auth_cfg = Settings::section( 'auth' );
		$redirect = self::resolve_redirect( isset( $params['redirect'] ) && is_string( $params['redirect'] ) ? $params['redirect'] : '', (string) ( $auth_cfg['redirect_mode'] ?? 'referer' ) );

		return new \WP_REST_Response(
			array(
				'ok'            => true,
				'user_id'       => $user_res['user_id'],
				'is_new'        => $user_res['is_new'],
				'needs_profile' => $user_res['needs_profile'],
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'redirect'      => $redirect,
				'message'       => __( 'ورود با موفقیت انجام شد.', 'jaamstore' ),
			),
			200
		);
	}

	/** REST handler: complete first name, last name, and national code after OTP signup. */
	public static function rest_save_profile( \WP_REST_Request $request ): \WP_REST_Response {
		$user_id = get_current_user_id();
		$prof_k  = 'jaam_otp_prof_' . $user_id;
		$hits    = (int) get_transient( $prof_k );
		if ( $hits >= 10 ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'تعداد تلاش‌ها بیش از حد مجاز است؛ لطفاً کمی بعد تلاش کنید.', 'jaamstore' ),
				),
				429
			);
		}
		set_transient( $prof_k, $hits + 1, 15 * MINUTE_IN_SECONDS );

		$cur_first = trim( (string) get_user_meta( $user_id, 'first_name', true ) );
		$cur_last  = trim( (string) get_user_meta( $user_id, 'last_name', true ) );
		$cur_nid   = trim( (string) get_user_meta( $user_id, Orders::CODEMELI_USER_META, true ) );
		if ( '' !== $cur_first && '' !== $cur_last && '' !== $cur_nid ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'اطلاعات حساب شما قبلاً تکمیل شده است.', 'jaamstore' ),
				),
				403
			);
		}

		$body    = $request->get_json_params();
		$params  = is_array( $body ) ? $body : $request->get_params();
		$first   = isset( $params['first_name'] ) && is_string( $params['first_name'] ) ? sanitize_text_field( trim( $params['first_name'] ) ) : '';
		$last    = isset( $params['last_name'] ) && is_string( $params['last_name'] ) ? sanitize_text_field( trim( $params['last_name'] ) ) : '';
		$nid_raw = isset( $params['national_code'] ) && is_string( $params['national_code'] ) ? $params['national_code'] : '';
		$nid     = Orders::normalize_national_code( $nid_raw );

		if ( mb_strlen( $first ) < 2 || mb_strlen( $last ) < 2 ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'لطفاً نام و نام خانوادگی را کامل وارد کنید.', 'jaamstore' ),
				),
				422
			);
		}
		if ( ! Orders::valid_national_code( $nid ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'کد ملی واردشده معتبر نیست.', 'jaamstore' ),
				),
				422
			);
		}
		$dup_nid = get_users(
			array(
				'exclude'    => array( $user_id ),
				'number'     => 1,
				'fields'     => 'ID',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Prevent duplicate national code binding during signup.
					array(
						'key'   => Orders::CODEMELI_USER_META,
						'value' => $nid,
					),
				),
			)
		);
		if ( array() !== $dup_nid ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => __( 'این کد ملی قبلاً برای حساب کاربری دیگری ثبت شده است.', 'jaamstore' ),
				),
				409
			);
		}

		update_user_meta( $user_id, 'first_name', $first );
		update_user_meta( $user_id, 'last_name', $last );
		update_user_meta( $user_id, 'billing_first_name', $first );
		update_user_meta( $user_id, 'billing_last_name', $last );
		update_user_meta( $user_id, Orders::CODEMELI_USER_META, $nid );
		wp_update_user(
			array(
				'ID'           => $user_id,
				'display_name' => $first . ' ' . $last,
			)
		);

		$auth_cfg = Settings::section( 'auth' );
		$redirect = self::resolve_redirect( isset( $params['redirect'] ) && is_string( $params['redirect'] ) ? $params['redirect'] : '', (string) ( $auth_cfg['redirect_mode'] ?? 'referer' ) );
		return new \WP_REST_Response(
			array(
				'ok'       => true,
				'redirect' => $redirect,
			),
			200
		);
	}

	/**
	 * Locate an existing customer safely (verified phone first, then exact phone login)
	 * without granting access via unverified billing_phone metadata, or register a new customer
	 * and start a WordPress session with synchronized REST nonce cookie.
	 *
	 * @return array{ok:bool,user_id:int,is_new:bool,needs_profile:bool,message:string}
	 */
	private static function authenticate_or_register( string $phone_local ): array {
		$auth_cfg = Settings::section( 'auth' );
		$allow_ad = ! empty( $auth_cfg['allow_admin_otp'] );
		$user     = null;
		$is_new   = false;

		$by_login = get_user_by( 'login', $phone_local );
		if ( ! empty( $auth_cfg['merge_existing'] ) ) {
			$variants = array_unique( array( $phone_local, Phone::to_e164( $phone_local ), '98' . ltrim( $phone_local, '0' ), ltrim( $phone_local, '0' ) ) );
			$matches  = get_users(
				array(
					'number'     => 10,
					'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Exact match on verified billing_phone during OTP login.
						'relation' => 'AND',
						array(
							'key'     => 'billing_phone',
							'value'   => $variants,
							'compare' => 'IN',
						),
						array(
							'key'   => '_jaam_phone_verified',
							'value' => '1',
						),
					),
				)
			);
			if ( 1 === count( $matches ) ) {
				$user = $matches[0];
			} elseif ( count( $matches ) > 1 ) {
				return array(
					'ok'            => false,
					'user_id'       => 0,
					'is_new'        => false,
					'needs_profile' => false,
					'message'       => __( 'بیش از یک حساب کاربری به این شماره متصل است؛ لطفاً با پشتیبانی تماس بگیرید.', 'jaamstore' ),
				);
			} elseif ( $by_login instanceof \WP_User ) {
				$user = $by_login;
			}
		} elseif ( $by_login instanceof \WP_User ) {
			$user = $by_login;
		}

		if ( $user instanceof \WP_User && \JaamStore\Staff\Approval::owner() && \JaamStore\Staff\Approval::owner() === $user->ID ) {
			return array(
				'ok'            => false,
				'user_id'       => 0,
				'is_new'        => false,
				'needs_profile' => false,
				'message'       => __( 'ورود با کد پیامکی برای این حساب مجاز نیست.', 'jaamstore' ),
			);
		}
		if ( $user instanceof \WP_User && ! $allow_ad && user_can( $user, 'manage_options' ) ) {
			return array(
				'ok'            => false,
				'user_id'       => 0,
				'is_new'        => false,
				'needs_profile' => false,
				'message'       => __( 'ورود با کد پیامکی برای این حساب در دسترس نیست. لطفاً از روش جایگزین یا پشتیبانی استفاده کنید.', 'jaamstore' ),
			);
		}

		if ( ! ( $user instanceof \WP_User ) ) {
			if ( empty( $auth_cfg['auto_register'] ) ) {
				return array(
					'ok'            => false,
					'user_id'       => 0,
					'is_new'        => false,
					'needs_profile' => false,
					'message'       => __( 'حساب کاربری با این شماره یافت نشد.', 'jaamstore' ),
				);
			}
			$user_id = wp_insert_user(
				array(
					'user_login'   => $phone_local,
					'user_pass'    => wp_generate_password( 28, true, true ),
					'user_email'   => '',
					'display_name' => $phone_local,
					'role'         => 'customer',
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return array(
					'ok'            => false,
					'user_id'       => 0,
					'is_new'        => false,
					'needs_profile' => false,
					'message'       => $user_id->get_error_message(),
				);
			}
			$user   = get_user_by( 'id', $user_id );
			$is_new = true;
			if ( ! ( $user instanceof \WP_User ) ) {
				return array(
					'ok'            => false,
					'user_id'       => 0,
					'is_new'        => false,
					'needs_profile' => false,
					'message'       => __( 'خطا در ایجاد حساب کاربری.', 'jaamstore' ),
				);
			}
		}

		update_user_meta( $user->ID, 'billing_phone', $phone_local );
		update_user_meta( $user->ID, '_jaam_phone_verified', '1' );

		// Mirror the newly minted auth cookie into $_COOKIE so wp_create_nonce('wp_rest') matches the next request.
		$cookie_sync = static function ( string $cookie_val ): void {
			if ( defined( 'LOGGED_IN_COOKIE' ) ) {
				$_COOKIE[ LOGGED_IN_COOKIE ] = $cookie_val;
			}
		};
		if ( defined( 'LOGGED_IN_COOKIE' ) ) {
			unset( $_COOKIE[ LOGGED_IN_COOKIE ] );
		}
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		add_action( 'set_logged_in_cookie', $cookie_sync, 10, 1 );
		wp_set_auth_cookie( $user->ID, true, is_ssl() );
		remove_action( 'set_logged_in_cookie', $cookie_sync, 10 );
		do_action( 'wp_login', $user->user_login, $user );

		$needs_profile = false;
		if ( ! empty( $auth_cfg['require_profile'] ) ) {
			$first = trim( (string) get_user_meta( $user->ID, 'first_name', true ) );
			$nid   = Orders::normalize_national_code( (string) get_user_meta( $user->ID, Orders::CODEMELI_USER_META, true ) );
			if ( mb_strlen( $first ) < 2 || ! Orders::valid_national_code( $nid ) ) {
				$needs_profile = true;
			}
		}

		return array(
			'ok'            => true,
			'user_id'       => $user->ID,
			'is_new'        => $is_new,
			'needs_profile' => $needs_profile,
			'message'       => '',
		);
	}

	/** Resolve safe post-login redirect URL. */
	private static function resolve_redirect( string $requested, string $mode ): string {
		$account_url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		if ( 'home' === $mode ) {
			return home_url( '/' );
		}
		if ( 'account' === $mode ) {
			return $account_url;
		}
		if ( '' !== $requested ) {
			$safe = wp_validate_redirect( $requested, $account_url );
			if ( ! empty( Settings::section( 'auth' )['hide_lost_password'] ) && str_contains( $safe, 'lost-password' ) ) {
				return $account_url;
			}
			return $safe;
		}
		return $account_url;
	}
}
