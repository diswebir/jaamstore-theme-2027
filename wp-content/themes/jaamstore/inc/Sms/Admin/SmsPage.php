<?php
declare(strict_types=1);
namespace JaamStore\Sms\Admin;

use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\Sms\{Dispatcher, IpPanelEdgeClient, Phone, Schema, Settings};

/** Register and render the Design 1 Studio Light SMS & IPPanel Edge Admin Panel. */
final class SmsPage {

	private const SLUG       = 'jaam-sms';
	private const NONCE_KEY  = 'jaam_sms_admin';
	private const CREDIT_OPT = 'jaam_sms_cached_credit';

	private static string $hook = '';

	/** Register admin submenu, asset enqueuing, and AJAX actions. */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ), 25 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_action( 'wp_ajax_jaam_sms_admin', array( self::class, 'handle_ajax' ) );
	}

	/** Add the SMS Studio submenu under the JaamStore admin menu. */
	public static function add_menu(): void {
		$hook       = add_submenu_page(
			'jaamstore',
			__( 'پنل پیامک و ورود OTP جم استور', 'jaamstore' ),
			__( 'پنل پیامک', 'jaamstore' ),
			'manage_options',
			self::SLUG,
			array( self::class, 'render' )
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/** Enqueue Design 1 CSS/JS only on the SMS admin screen. */
	public static function assets( string $hook ): void {
		if ( '' === self::$hook || $hook !== self::$hook ) {
			return;
		}
		$fonts_css = 'assets/css/fonts.css';
		$css       = 'assets/css/sms-admin.css';
		$js        = 'assets/js/sms-admin.js';
		wp_enqueue_style( 'jaam-fonts', get_theme_file_uri( $fonts_css ), array(), (string) filemtime( get_theme_file_path( $fonts_css ) ) );
		wp_enqueue_style( 'jaam-sms-admin', get_theme_file_uri( $css ), array( 'jaam-fonts' ), (string) filemtime( get_theme_file_path( $css ) ) );
		wp_enqueue_script( 'jaam-sms-admin', get_theme_file_uri( $js ), array(), (string) filemtime( get_theme_file_path( $js ) ), true );

		$secrets = Schema::secrets();
		wp_localize_script(
			'jaam-sms-admin',
			'JaamSmsAdmin',
			array(
				'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE_KEY ),
				'settings'  => Settings::all(),
				'hasApiKey' => '' !== $secrets['api_key'],
				'dlrUrl'    => rest_url( 'jaamstore/v1/sms/dlr' ),
				'sources'   => Settings::variable_sources(),
				'brandName' => (string) ( function_exists( 'jaam_settings' ) ? ( jaam_settings( 'brand' )['name'] ?? get_bloginfo( 'name' ) ) : get_bloginfo( 'name' ) ),
			)
		);
	}

	/** Build an IPPanel Edge client honoring optional unsaved draft base_url/api_key from AJAX POST. */
	private static function draft_client(): IpPanelEdgeClient {
		$gw = Settings::section( 'gateway' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Called strictly inside handle_ajax() after check_ajax_referer().
		$draft_url = isset( $_POST['base_url'] ) && is_string( $_POST['base_url'] ) ? sanitize_text_field( wp_unslash( $_POST['base_url'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Token must preserve exact characters; trimmed inside client constructor.
		$draft_key = isset( $_POST['api_key'] ) && is_string( $_POST['api_key'] ) ? wp_unslash( $_POST['api_key'] ) : '';
		$saved_url = (string) ( $gw['base_url'] ?? IpPanelEdgeClient::BASE_URL_DEFAULT );
		$base_url  = '' !== $draft_url ? $draft_url : $saved_url;
		$same_host = rtrim( strtolower( trim( $base_url ) ), '/' ) === rtrim( strtolower( trim( $saved_url ) ), '/' );
		$token     = '' !== trim( $draft_key ) ? $draft_key : ( $same_host ? Schema::secrets()['api_key'] : '' );
		return new IpPanelEdgeClient(
			$base_url,
			$token,
			(int) ( $gw['timeout'] ?? 8 ),
			(int) ( $gw['retry_count'] ?? 2 )
		);
	}

	/** Handle all authorized AJAX operations for the SMS Studio. */
	public static function handle_ajax(): void {
		check_ajax_referer( self::NONCE_KEY, 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'jaamstore' ) ), 403 );
		}
		$op = isset( $_POST['op'] ) && is_string( $_POST['op'] ) ? sanitize_key( wp_unslash( $_POST['op'] ) ) : '';
		if ( in_array( $op, array( 'save', 'reset', 'login_token', 'rotate_dlr_secret', 'import' ), true ) && ! \JaamStore\Staff\Approval::allowed() ) {
			wp_send_json_error( array( 'message' => __( 'تغییر تنظیمات یا کلیدهای پنل پیامک فقط توسط مالک سایت مجاز است.', 'jaamstore' ) ), 403 );
		}

		if ( 'save' === $op ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON string decoded and strictly sanitized by Settings::sanitize_all().
			$json    = isset( $_POST['payload'] ) && is_string( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '{}';
			$decoded = json_decode( $json, true );
			if ( ! is_array( $decoded ) ) {
				wp_send_json_error( array( 'message' => __( 'داده ارسالی معتبر نیست.', 'jaamstore' ) ), 400 );
			}
			$api_key_action = isset( $decoded['api_key_action'] ) && is_string( $decoded['api_key_action'] ) ? $decoded['api_key_action'] : '';
			$new_token      = isset( $decoded['api_key'] ) && is_string( $decoded['api_key'] ) ? trim( $decoded['api_key'] ) : '';
			if ( '' !== $new_token ) {
				Schema::set_api_key( $new_token );
				Schema::log_audit( 'api_key_updated', 'به‌روزرسانی کلید API درگاه پیامک' );
			} elseif ( 'clear' === $api_key_action ) {
				Schema::set_api_key( '' );
				Schema::log_audit( 'api_key_cleared', 'حذف کلید API درگاه پیامک' );
			}
			unset( $decoded['api_key'], $decoded['api_key_action'] );
			$saved = Settings::save( $decoded, 'settings_saved' );
			wp_send_json_success(
				array(
					'message'    => __( 'تنظیمات پنل پیامک با موفقیت ذخیره شد.', 'jaamstore' ),
					'settings'   => $saved,
					'hasApiKey'  => '' !== Schema::secrets()['api_key'],
					'loginReady' => Settings::sms_login_active(),
				)
			);
		}

		if ( 'reset' === $op ) {
			$defaults = Settings::defaults();
			update_option( Settings::OPTION_KEY, $defaults, false );
			Schema::log_audit( 'settings_reset', 'بازنشانی تنظیمات پیامک به مقادیر پیش‌فرض' );
			wp_send_json_success(
				array(
					'message'  => __( 'تنظیمات به حالت پیش‌فرض بازنشانی شد.', 'jaamstore' ),
					'settings' => $defaults,
				)
			);
		}

		if ( 'test_connection' === $op ) {
			$client = self::draft_client();
			$tok    = $client->check_token();
			if ( ! $tok['ok'] ) {
				wp_send_json_error( array( 'message' => __( 'خطا در تأیید توکن IPPanel Edge: ', 'jaamstore' ) . $tok['message'] ), 400 );
			}
			$credit_res = $client->my_credit();
			$credit_val = null;
			$gift_val   = 0.0;
			if ( $credit_res['ok'] && is_array( $credit_res['data'] ) && isset( $credit_res['data']['credit'] ) && is_numeric( $credit_res['data']['credit'] ) ) {
				$credit_val = (float) $credit_res['data']['credit'];
				$gift_val   = isset( $credit_res['data']['gift'] ) && is_numeric( $credit_res['data']['gift'] ) ? (float) $credit_res['data']['gift'] : 0.0;
				update_option(
					self::CREDIT_OPT,
					array(
						'credit'     => $credit_val,
						'gift'       => $gift_val,
						'updated_at' => time(),
					),
					false
				);
				Dispatcher::maybe_alert_low_credit( $credit_val );
			}
			$user_info = is_array( $tok['data'] ) ? $tok['data'] : array();
			$user_name = isset( $user_info['user_name'] ) && is_string( $user_info['user_name'] ) ? $user_info['user_name'] : '';
			wp_send_json_success(
				array(
					'message'        => __( 'اتصال به IPPanel Edge با موفقیت برقرار شد.', 'jaamstore' ),
					'user'           => $user_name,
					'send_block'     => ! empty( $user_info['send_block'] ),
					'document_block' => ! empty( $user_info['document_block'] ),
					'credit_rial'    => $credit_val,
					'gift_rial'      => $gift_val,
				)
			);
		}

		if ( 'login_token' === $op ) {
			$user = isset( $_POST['username'] ) && is_string( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
			$pass = isset( $_POST['password'] ) && is_string( $_POST['password'] ) ? wp_unslash( $_POST['password'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must not be altered before API auth.
			if ( '' === $user || '' === $pass ) {
				wp_send_json_error( array( 'message' => __( 'نام کاربری و رمز عبور IPPanel را وارد کنید.', 'jaamstore' ) ), 422 );
			}
			$res = self::draft_client()->login( $user, $pass );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
				wp_send_json_error( array( 'message' => __( 'دریافت توکن ناموفق بود: ', 'jaamstore' ) . $res['message'] ), 400 );
			}
			$method = isset( $res['data']['method'] ) && is_string( $res['data']['method'] ) ? $res['data']['method'] : '';
			$token  = isset( $res['data']['token'] ) && is_string( $res['data']['token'] ) ? $res['data']['token'] : '';
			if ( 'login' !== $method ) {
				wp_send_json_error(
					array(
						/* translators: %s: 2FA method */
						'message' => sprintf( __( 'حساب شما تأیید دومرحله‌ای (%s) دارد؛ لطفاً API Token را مستقیماً از پنل IPPanel کپی و در فیلد کلید API قرار دهید.', 'jaamstore' ), $method ),
					),
					400
				);
			}
			if ( '' === $token ) {
				wp_send_json_error( array( 'message' => __( 'توکنی از سرور دریافت نشد.', 'jaamstore' ) ), 400 );
			}
			Schema::set_api_key( $token );
			Schema::log_audit( 'api_token_login', 'دریافت و ذخیره خودکار توکن از IPPanel Edge' );
			wp_send_json_success(
				array(
					'message'   => __( 'توکن IPPanel Edge دریافت و به‌صورت امن ذخیره شد.', 'jaamstore' ),
					'hasApiKey' => true,
				)
			);
		}

		if ( 'fetch_numbers' === $op ) {
			$res = self::draft_client()->list_numbers( 1, 50 );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
				wp_send_json_error( array( 'message' => __( 'دریافت خطوط ارسال ناموفق بود: ', 'jaamstore' ) . $res['message'] ), 400 );
			}
			$numbers = array();
			foreach ( $res['data'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['number'] ) && is_string( $item['number'] ) ) {
					$numbers[] = array(
						'number' => $item['number'],
						'alias'  => isset( $item['alias'] ) && is_string( $item['alias'] ) ? $item['alias'] : '',
					);
				}
			}
			wp_send_json_success( array( 'numbers' => $numbers ) );
		}

		if ( 'fetch_patterns' === $op ) {
			$res = self::draft_client()->list_all_patterns( 5 );
			if ( ! $res['ok'] ) {
				wp_send_json_error( array( 'message' => __( 'دریافت پترن‌ها ناموفق بود: ', 'jaamstore' ) . $res['message'] ), 400 );
			}
			$list = array();
			foreach ( $res['patterns'] as $item ) {
				$list[] = array(
					'code'      => (string) ( $item['pattern_code'] ?? '' ),
					'message'   => isset( $item['pattern_message'] ) && is_string( $item['pattern_message'] ) ? $item['pattern_message'] : '',
					'status'    => isset( $item['pattern_status'] ) && is_string( $item['pattern_status'] ) ? $item['pattern_status'] : '',
					'status_fa' => isset( $item['pattern_status_fa'] ) && is_string( $item['pattern_status_fa'] ) ? $item['pattern_status_fa'] : '',
					'variables' => is_array( $item['variable'] ?? null ) ? $item['variable'] : array(),
				);
			}
			wp_send_json_success( array( 'patterns' => $list ) );
		}

		if ( 'send_test' === $op ) {
			$rl_slot = (int) floor( time() / ( 5 * MINUTE_IN_SECONDS ) );
			$rl_key  = 'jaam_sms_test_rl_' . get_current_user_id() . '_' . $rl_slot;
			$rl_hits = (int) get_transient( $rl_key );
			if ( $rl_hits >= 15 ) {
				wp_send_json_error( array( 'message' => __( 'سقف ارسال پیامک تستی در بازه ۵ دقیقه‌ای تکمیل شده است.', 'jaamstore' ) ), 429 );
			}
			set_transient( $rl_key, $rl_hits + 1, 5 * MINUTE_IN_SECONDS );
			$phone = isset( $_POST['phone'] ) && is_string( $_POST['phone'] ) ? sanitize_text_field( wp_unslash( $_POST['phone'] ) ) : '';
			$event = isset( $_POST['event'] ) && is_string( $_POST['event'] ) ? sanitize_key( wp_unslash( $_POST['event'] ) ) : 'otp_login';
			if ( ! array_key_exists( $event, Settings::default_patterns() ) ) {
				wp_send_json_error( array( 'message' => __( 'رویداد انتخاب‌شده معتبر نیست.', 'jaamstore' ) ), 400 );
			}
			$sample    = isset( $_POST['sample'] ) && is_string( $_POST['sample'] ) ? sanitize_text_field( wp_unslash( $_POST['sample'] ) ) : '48291';
			$test_meta = array(
				'force_sync' => true,
				'ref_type'   => 'test',
				'client'     => self::draft_client(),
			);
			foreach ( array(
				'override_from'     => 'from_number',
				'override_code'     => 'pattern_code',
				'override_mode'     => 'pattern_mode',
				'override_body'     => 'pattern_body',
				'override_provider' => 'provider',
			) as $mk => $pk ) {
				if ( isset( $_POST[ $pk ] ) && is_string( $_POST[ $pk ] ) ) {
					$val = 'override_body' === $mk
						? sanitize_textarea_field( wp_unslash( $_POST[ $pk ] ) )
						: sanitize_text_field( wp_unslash( $_POST[ $pk ] ) );
					if ( '' !== trim( $val ) ) {
						$test_meta[ $mk ] = $val;
					}
				}
			}
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and mapped strictly to string pairs.
			$raw_vars = isset( $_POST['pattern_vars'] ) && is_string( $_POST['pattern_vars'] ) ? wp_unslash( $_POST['pattern_vars'] ) : '';
			if ( '' !== $raw_vars ) {
				$decoded_vars = json_decode( $raw_vars, true );
				if ( is_array( $decoded_vars ) ) {
					$clean_vars = array();
					foreach ( $decoded_vars as $vk => $vs ) {
						if ( is_string( $vk ) && is_string( $vs ) ) {
							$clean_vars[ $vk ] = $vs;
						}
					}
					$test_meta['override_vars'] = $clean_vars;
				}
			}
			$res = Dispatcher::send_event(
				$event,
				$phone,
				array(
					'otp_code'       => $sample,
					'first_name'     => __( 'مشتری تست', 'jaamstore' ),
					'full_name'      => __( 'مشتری تست جم استور', 'jaamstore' ),
					'order_code'     => 'JM999001',
					'order_id'       => '999001',
					'order_total'    => '45,900,000',
					'order_status'   => __( 'در حال پردازش', 'jaamstore' ),
					'postal_code'    => '49102938471029384',
					'postal_carrier' => __( 'پست پیشتاز', 'jaamstore' ),
					'amount'         => '2,500,000',
					'balance_after'  => '8,900,000',
					'product_title'  => 'Galaxy S26 Ultra',
					'stock_qty'      => '2',
					'note'           => __( 'پیام آزمایشی از پنل ادمین', 'jaamstore' ),
				),
				$test_meta
			);
			if ( ! $res['ok'] ) {
				wp_send_json_error( array( 'message' => __( 'ارسال تستی ناموفق بود: ', 'jaamstore' ) . $res['message'] ), 400 );
			}
			Schema::log_audit( 'test_sms_sent', sprintf( 'ارسال تستی (%s) به %s', $event, Phone::mask( $phone ) ) );
			wp_send_json_success(
				array(
					'message'   => '' !== $res['outbox_id']
						/* translators: %s: outbox ID */
						? sprintf( __( 'پیامک تستی ارسال شد (شناسه: %s)', 'jaamstore' ), $res['outbox_id'] )
						: __( 'پیامک تستی با موفقیت ارسال شد.', 'jaamstore' ),
					'outbox_id' => $res['outbox_id'],
				)
			);
		}

		if ( 'poll_dlr' === $op ) {
			$updated = Dispatcher::poll_dlr( 25 );
			wp_send_json_success(
				array(
					'updated' => $updated,
					/* translators: %d: updated count */
					'message' => sprintf( __( 'استعلام وضعیت تحویل انجام شد (%d رکورد به‌روز شد).', 'jaamstore' ), $updated ),
				)
			);
		}

		if ( 'rotate_dlr_secret' === $op ) {
			$secret = Schema::rotate_dlr_secret();
			Schema::log_audit( 'dlr_secret_rotated', 'تعویض کلید محرمانه Webhook DLR' );
			wp_send_json_success(
				array(
					'dlrSecret' => $secret,
					'message'   => __( 'کلید محرمانه وب‌هوک بازتولید شد.', 'jaamstore' ),
				)
			);
		}

		if ( 'export' === $op ) {
			wp_send_json_success( Settings::export_payload() );
		}

		if ( 'import' === $op ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Raw JSON backup string decoded and strictly sanitized by Settings::sanitize_all().
			$json    = isset( $_POST['payload'] ) && is_string( $_POST['payload'] ) ? wp_unslash( $_POST['payload'] ) : '';
			$decoded = json_decode( $json, true );
			if ( ! is_array( $decoded ) || 'jaam_sms_v1' !== ( $decoded['schema'] ?? '' ) || ! is_array( $decoded['settings'] ?? null ) ) {
				wp_send_json_error( array( 'message' => __( 'ساختار فایل JSON نامعتبر است.', 'jaamstore' ) ), 400 );
			}
			$saved = Settings::save( $decoded['settings'], 'settings_imported' );
			wp_send_json_success(
				array(
					'message'  => __( 'پشتیبان تنظیمات پیامک درون‌ریزی شد.', 'jaamstore' ),
					'settings' => $saved,
				)
			);
		}

		if ( 'logs' === $op ) {
			$status = isset( $_POST['status'] ) && is_string( $_POST['status'] ) ? sanitize_key( wp_unslash( $_POST['status'] ) ) : '';
			$search = isset( $_POST['q'] ) && is_string( $_POST['q'] ) ? sanitize_text_field( wp_unslash( $_POST['q'] ) ) : '';
			wp_send_json_success( array( 'logs' => self::query_logs( $status, $search ) ) );
		}

		wp_send_json_error( array( 'message' => __( 'عملیات ناشناخته.', 'jaamstore' ) ), 400 );
	}

	/**
	 * Fetch recent delivery log entries with optional status and text filters.
	 *
	 * @return list<array<string,mixed>>
	 */
	private static function query_logs( string $status = '', string $search = '', int $limit = 30 ): array {
		global $wpdb;
		$where  = array( '1=1' );
		$params = array();
		if ( in_array( $status, array( 'queued', 'sent', 'delivered', 'failed', 'blacklisted' ), true ) ) {
			$where[]  = 'status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$where[]  = 'created_at >= %d';
			$params[] = time() - ( 30 * DAY_IN_SECONDS );
			$prefix   = $wpdb->esc_like( $search ) . '%';
			$where[]  = '(recipient_masked LIKE %s OR event LIKE %s OR outbox_id LIKE %s OR pattern_code LIKE %s)';
			$params[] = $prefix;
			$params[] = $prefix;
			$params[] = $prefix;
			$params[] = $prefix;
		}
		$sql      = "SELECT id, recipient_masked, event, channel, pattern_code, gateway, outbox_id, status, status_code, error_message, msg_parts, created_at FROM {$wpdb->prefix}jaam_sms_logs WHERE " . implode( ' AND ', $where ) . ' ORDER BY id DESC LIMIT %d';
		$params[] = max( 1, min( 100, $limit ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic WHERE clauses are strictly parameterized above.
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, ...$params ), ARRAY_A );
		if ( ! is_array( $rows ) ) {
			return array();
		}
		$out = array();
		foreach ( $rows as $row ) {
			$ts    = (int) ( $row['created_at'] ?? 0 );
			$out[] = array(
				'id'               => (int) ( $row['id'] ?? 0 ),
				'recipient_masked' => (string) ( $row['recipient_masked'] ?? '' ),
				'event'            => (string) ( $row['event'] ?? '' ),
				'channel'          => (string) ( $row['channel'] ?? '' ),
				'pattern_code'     => (string) ( $row['pattern_code'] ?? '' ),
				'gateway'          => (string) ( $row['gateway'] ?? '' ),
				'outbox_id'        => (string) ( $row['outbox_id'] ?? '' ),
				'status'           => (string) ( $row['status'] ?? '' ),
				'status_code'      => (string) ( $row['status_code'] ?? '' ),
				'error_message'    => (string) ( $row['error_message'] ?? '' ),
				'time_label'       => $ts > 0 ? PersianDate::format_timestamp( 'Y/m/d H:i', $ts ) : '',
			);
		}
		return $out;
	}

	/** Render the Design 1 Studio Light SMS dashboard screen. */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'دسترسی غیرمجاز.', 'jaamstore' ), 403 );
		}
		global $wpdb;
		$cfg        = Settings::all();
		$auth       = $cfg['auth'];
		$gw         = $cfg['gateway'];
		$otp        = $cfg['otp'];
		$patterns   = $cfg['patterns'];
		$events     = $cfg['events'];
		$secrets    = Schema::secrets();
		$has_key    = '' !== $secrets['api_key'];
		$login_live = Settings::sms_login_active();
		$cached     = get_option( self::CREDIT_OPT, array() );
		$credit_str = is_array( $cached ) && isset( $cached['credit'] ) && is_numeric( $cached['credit'] )
			? Normalizer::fa( number_format( (float) $cached['credit'], 0, '', '٬' ) ) . ' ' . __( 'ریال', 'jaamstore' )
			: __( 'بررسی نشده', 'jaamstore' );

		$day_ago     = time() - DAY_IN_SECONDS;
		$month_ago   = time() - ( 30 * DAY_IN_SECONDS );
		$sent_24h    = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at > %d", $day_ago ) );
		$ok_24h      = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at > %d AND status IN ('sent','delivered')", $day_ago ) );
		$rate_24h    = $sent_24h > 0 ? round( ( $ok_24h / $sent_24h ) * 100, 1 ) : 0;
		$total_30d   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at > %d", $month_ago ) );
		$otp_30d     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at > %d AND event = 'otp_login'", $month_ago ) );
		$order_30d   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at > %d AND ref_type = 'order' AND event LIKE %s", $month_ago, 'order_%' ) );
		$other_30d   = max( 0, $total_30d - $otp_30d - $order_30d );
		$active_pats = 0;
		foreach ( $patterns as $p ) {
			if ( is_array( $p ) && '' !== trim( (string) ( $p['code'] ?? '' ) ) ) {
				++$active_pats;
			}
		}
		$logs       = self::query_logs();
		$audit_rows = $wpdb->get_results( "SELECT actor_name, action, summary, created_at FROM {$wpdb->prefix}jaam_sms_audit ORDER BY id DESC LIMIT 12", ARRAY_A );
		$audit_list = is_array( $audit_rows ) ? $audit_rows : array();
		$otp_pct    = $total_30d > 0 ? (int) round( ( $otp_30d / $total_30d ) * 100 ) : 0;
		$order_pct  = $total_30d > 0 ? (int) round( ( $order_30d / $total_30d ) * 100 ) : 0;
		$other_pct  = $total_30d > 0 ? max( 0, 100 - $otp_pct - $order_pct ) : 0;
		$sources    = Settings::variable_sources();
		?>
		<div class="wrap jaam-sms-studio" id="jaam-sms-app" dir="rtl">
			<section class="jsms-hero">
				<div class="jsms-hero-copy">
					<span class="jsms-eyebrow"><?php esc_html_e( 'IPPanel Edge v1 · استودیو روشن جم استور', 'jaamstore' ); ?></span>
					<h1><?php esc_html_e( 'تنظیمات پنل پیامک، ورود OTP و اعلان سفارشات', 'jaamstore' ); ?></h1>
					<p><?php esc_html_e( 'کاملاً منطبق با مستندات رسمی IPPanel Edge (edge.ippanel.com/v1)؛ ارسال پترن تک‌گیرنده، وب‌سرویس، پیامک صوتی VOTP، استعلام اعتبار، خطوط، پترن‌ها و گزارش تحویل DLR.', 'jaamstore' ); ?></p>
				</div>
				<div class="jsms-kpis">
					<div class="jsms-kpi">
						<span><?php esc_html_e( 'حالت ورود سایت', 'jaamstore' ); ?></span>
						<strong class="is-gold" id="jsms-kpi-auth"><?php echo esc_html( $login_live ? __( 'فقط پیامک OTP', 'jaamstore' ) : __( 'ایمیل و گذرواژه', 'jaamstore' ) ); ?></strong>
					</div>
					<div class="jsms-kpi">
						<span><?php esc_html_e( 'موجودی اعتبار', 'jaamstore' ); ?></span>
						<strong class="is-green" id="jsms-kpi-credit"><?php echo esc_html( $credit_str ); ?></strong>
					</div>
					<div class="jsms-kpi">
						<span><?php esc_html_e( 'نرخ تحویل ۲۴ ساعت', 'jaamstore' ); ?></span>
						<strong><?php echo esc_html( $sent_24h > 0 ? Normalizer::fa( (string) $rate_24h ) . '٪' : '—' ); ?></strong>
					</div>
					<div class="jsms-kpi">
						<span><?php esc_html_e( 'پترن‌های تنظیم‌شده', 'jaamstore' ); ?></span>
						<strong><?php echo esc_html( Normalizer::fa( (string) $active_pats ) . ' / ' . Normalizer::fa( (string) count( $patterns ) ) ); ?></strong>
					</div>
				</div>
			</section>

			<div class="jsms-alert" id="jsms-alert" role="alert" <?php echo ( ! empty( $auth['enabled'] ) && ! $login_live ) ? '' : 'hidden'; ?>>
				<strong><?php esc_html_e( 'توجه:', 'jaamstore' ); ?></strong>
				<?php esc_html_e( 'کلید جایگزینی ورود پیامکی روشن است، اما تا زمانی که کلید API، خط ارسال (+98…) و کد پترن ورود OTP تکمیل نشوند، برای جلوگیری از قفل‌شدن حساب کاربران، فرم ایمیل فعلاً فعال می‌ماند.', 'jaamstore' ); ?>
			</div>

			<div class="jsms-layout">
				<nav class="jsms-nav" role="tablist" aria-label="<?php esc_attr_e( 'بخش‌های پنل پیامک', 'jaamstore' ); ?>">
					<span class="jsms-nav-label"><?php esc_html_e( 'بخش‌های تنظیمات', 'jaamstore' ); ?></span>
					<button type="button" role="tab" data-jsms-tab="auth" aria-selected="true">
						<span class="jsms-nav-num">۰۱</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'احراز هویت و ورود', 'jaamstore' ); ?><small><?php esc_html_e( 'جایگزینی ایمیل با موبایل', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot <?php echo $login_live ? '' : 'is-warn'; ?>" id="jsms-dot-auth"></i>
					</button>
					<button type="button" role="tab" data-jsms-tab="gateway" aria-selected="false">
						<span class="jsms-nav-num">۰۲</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'درگاه‌ها و اتصال', 'jaamstore' ); ?><small><?php esc_html_e( 'IPPanel Edge، خطوط و Failover', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot <?php echo Settings::gateway_ready() ? '' : 'is-warn'; ?>" id="jsms-dot-gw"></i>
					</button>
					<button type="button" role="tab" data-jsms-tab="otp" aria-selected="false">
						<span class="jsms-nav-num">۰۳</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'کد OTP و امنیت', 'jaamstore' ); ?><small><?php esc_html_e( 'محدودیت نرخ و لیست‌ها', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot"></i>
					</button>
					<button type="button" role="tab" data-jsms-tab="patterns" aria-selected="false">
						<span class="jsms-nav-num">۰۴</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'پترن‌ها و متغیرها', 'jaamstore' ); ?><small><?php esc_html_e( 'ویرایشگر + ارسال تستی', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot"></i>
					</button>
					<button type="button" role="tab" data-jsms-tab="events" aria-selected="false">
						<span class="jsms-nav-num">۰۵</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'سفارشات و اعلان‌ها', 'jaamstore' ); ?><small><?php esc_html_e( 'مشتری، مدیر و کیف پول', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot"></i>
					</button>
					<button type="button" role="tab" data-jsms-tab="logs" aria-selected="false">
						<span class="jsms-nav-num">۰۶</span>
						<span class="jsms-nav-meta"><?php esc_html_e( 'گزارش‌ها و ابزارها', 'jaamstore' ); ?><small><?php esc_html_e( 'آمار، لاگ، DLR و بکاپ', 'jaamstore' ); ?></small></span>
						<i class="jsms-nav-dot <?php echo $sent_24h > 0 ? '' : 'is-warn'; ?>"></i>
					</button>
					<div class="jsms-nav-foot">
						<strong><?php esc_html_e( 'درگاه فعال', 'jaamstore' ); ?></strong>
						<span id="jsms-foot-gw"><?php echo 'webhook' === $gw['provider'] ? esc_html__( 'وب‌هوک سفارشی', 'jaamstore' ) : 'IPPanel Edge v1'; ?></span>
						<small dir="ltr"><?php echo esc_html( '' !== (string) $gw['from_number'] ? (string) $gw['from_number'] : __( 'خط ارسال تنظیم نشده', 'jaamstore' ) ); ?></small>
					</div>
				</nav>

				<div class="jsms-main">
					<!-- TAB 01: AUTH -->
					<section class="jsms-card" data-jsms-panel="auth">
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'جایگزینی احراز هویت و رفتار ورود/عضویت', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'با فعال‌شدن این کلید و تکمیل اتصال IPPanel Edge، فرم ایمیل/رمز در حساب کاربری و تسویه حذف و فقط ورود/ثبت‌نام با موبایل و OTP فعال می‌شود.', 'jaamstore' ); ?></p>
							</div>
							<span class="jsms-pill <?php echo $login_live ? '' : 'is-off'; ?>" id="jsms-auth-pill">
								<?php echo esc_html( $login_live ? __( '● ورود پیامکی فعال است', 'jaamstore' ) : __( '○ حالت پیش‌فرض ایمیل', 'jaamstore' ) ); ?>
							</span>
						</div>
						<div class="jsms-grid-2">
							<label class="jsms-toggle jsms-full <?php echo ! empty( $auth['enabled'] ) ? 'is-checked' : ''; ?>">
								<div>
									<strong><?php esc_html_e( 'فعال‌سازی کامل پنل پیامک و حذف ورود/ثبت‌نام با ایمیل', 'jaamstore' ); ?></strong>
									<span><?php esc_html_e( 'صفحه /my_account/ و ورود مهمان تسویه به شماره موبایل + کد یک‌بارمصرف تغییر می‌کنند. (ورود مدیران از wp-login.php همیشه حفظ می‌شود)', 'jaamstore' ); ?></span>
								</div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="enabled" <?php checked( ! empty( $auth['enabled'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $auth['auto_register'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'ساخت خودکار حساب برای شماره جدید', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'در نخستین ورود با موبایل، حساب مشتری ساخته شود', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="auto_register" <?php checked( ! empty( $auth['auto_register'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $auth['merge_existing'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'ادغام هوشمند با حساب‌های ایمیلی قبلی', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'جست‌وجو روی billing_phone برای جلوگیری از حساب تکراری', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="merge_existing" <?php checked( ! empty( $auth['merge_existing'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $auth['require_profile'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'اجبار تکمیل نام و کد ملی پس از عضویت', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'درخواست کوتاه نام، نام خانوادگی و کد ملی ۱۰ رقمی معتبر', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="require_profile" <?php checked( ! empty( $auth['require_profile'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $auth['hide_lost_password'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'مخفی‌سازی فراموشی گذرواژه ایمیلی', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'وقتی پیامک فعال است، فرم lost-password به ورود پیامکی هدایت می‌شود', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="hide_lost_password" <?php checked( ! empty( $auth['hide_lost_password'] ) ); ?>>
							</label>
							<div class="jsms-field">
								<label for="jsms-redirect-mode"><?php esc_html_e( 'مسیر ریدایرکت پس از ورود موفق', 'jaamstore' ); ?></label>
								<select id="jsms-redirect-mode" class="jsms-select" data-sec="auth" data-key="redirect_mode">
									<option value="referer" <?php selected( $auth['redirect_mode'], 'referer' ); ?>><?php esc_html_e( 'همان صفحه قبلی (تسویه / محصول)', 'jaamstore' ); ?></option>
									<option value="account" <?php selected( $auth['redirect_mode'], 'account' ); ?>><?php esc_html_e( 'پیشخوان حساب کاربری (/my_account/)', 'jaamstore' ); ?></option>
									<option value="home" <?php selected( $auth['redirect_mode'], 'home' ); ?>><?php esc_html_e( 'صفحه اصلی فروشگاه', 'jaamstore' ); ?></option>
								</select>
							</div>
							<div class="jsms-field">
								<label for="jsms-remember-days"><?php esc_html_e( 'مدت ماندگاری نشست کاربر (روز)', 'jaamstore' ); ?></label>
								<input id="jsms-remember-days" type="number" class="jsms-input tabular" min="1" max="365" data-sec="auth" data-key="remember_days" value="<?php echo esc_attr( (string) $auth['remember_days'] ); ?>">
							</div>
							<label class="jsms-toggle <?php echo ! empty( $auth['replace_checkout_auth'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'جایگزینی احراز هویت در صفحه تسویه حساب', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'کاربران مهمان در صفحه پرداخت هم مستقیماً با موبایل و کد OTP وارد شوند', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="replace_checkout_auth" <?php checked( ! empty( $auth['replace_checkout_auth'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $auth['allow_admin_otp'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'اجازه ورود مدیران سایت با OTP', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'برای امنیت بیشتر به‌صورت پیش‌فرض خاموش است (مدیران از wp-login.php وارد شوند)', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="auth" data-key="allow_admin_otp" <?php checked( ! empty( $auth['allow_admin_otp'] ) ); ?>>
							</label>
							<div class="jsms-field jsms-full">
								<label><?php esc_html_e( 'طرح ظاهری فرم ورود و ثبت‌نام OTP', 'jaamstore' ); ?></label>
								<?php $selected_style = in_array( $auth['form_style'] ?? 'island', array( 'island', 'titanium' ), true ) ? (string) $auth['form_style'] : 'island'; ?>
								<div class="jsms-style-grid" role="radiogroup" aria-label="<?php esc_attr_e( 'انتخاب طرح فرم OTP', 'jaamstore' ); ?>">
									<button type="button" class="jsms-style-card" data-form-style="island" role="radio" aria-checked="<?php echo 'island' === $selected_style ? 'true' : 'false'; ?>">
										<div class="jsms-style-mock is-island" aria-hidden="true">
											<span class="m-pill"><i></i></span>
											<span class="m-icon"></span>
											<span class="m-bar"></span>
											<span class="m-otp"><b></b><b></b><b></b><b></b><b></b></span>
											<span class="m-btn"></span>
										</div>
										<div class="jsms-style-meta">
											<strong><?php esc_html_e( 'طرح اپلیکیشنی + داینامیک آیلند (طرح ۵)', 'jaamstore' ); ?></strong>
											<span><?php esc_html_e( 'کپسول هوشمند واکنش‌گرا به وضعیت ارسال پیامک، دکمه‌های گرد لمس‌پسند، نشانگر دایره‌ای و شماره پشتیبانی.', 'jaamstore' ); ?></span>
										</div>
									</button>
									<button type="button" class="jsms-style-card" data-form-style="titanium" role="radio" aria-checked="<?php echo 'titanium' === $selected_style ? 'true' : 'false'; ?>">
										<div class="jsms-style-mock is-titanium" aria-hidden="true">
											<span class="m-top"><b></b><em>EDGE</em></span>
											<span class="m-bar is-dark"></span>
											<span class="m-otp is-dark"><b></b><b></b><b></b><b></b><b></b></span>
											<span class="m-btn is-gold"></span>
											<span class="m-tel">TLS · HMAC-SHA256</span>
										</div>
										<div class="jsms-style-meta">
											<strong><?php esc_html_e( 'طرح تاریک تیتانیوم پرچمدار (طرح ۳)', 'jaamstore' ); ?></strong>
											<span><?php esc_html_e( 'بدنه ابسیدین لوکس با بازتاب نور دنبال‌کننده موس، خانه‌های کد طلایی درخشان و نوار امنیت رمزنگاری.', 'jaamstore' ); ?></span>
										</div>
									</button>
								</div>
							</div>
						</div>
					</section>

					<!-- TAB 02: GATEWAY -->
					<section class="jsms-card" data-jsms-panel="gateway" hidden>
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'اتصال IPPanel Edge v1، خطوط ارسال و Failover', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'هدر Authorization دقیقاً طبق مستندات Edge API ارسال می‌شود و شماره‌ها خودکار به فرمت E.164 (+98…) تبدیل می‌شوند.', 'jaamstore' ); ?></p>
							</div>
							<button type="button" class="jsms-btn jsms-btn-navy" id="jsms-btn-test-conn"><?php esc_html_e( 'تست اتصال و استعلام اعتبار', 'jaamstore' ); ?></button>
						</div>
						<div class="jsms-providers jsms-full">
							<button type="button" class="jsms-provider" data-provider="ippanel_edge" aria-pressed="<?php echo 'ippanel_edge' === $gw['provider'] ? 'true' : 'false'; ?>">
								<div class="jsms-provider-top"><span class="jsms-provider-badge" style="background:#0f766e">IP</span><span class="jsms-status ok"><?php esc_html_e( 'رسمی', 'jaamstore' ); ?></span></div>
								<strong>IPPanel Edge v1</strong>
								<span>edge.ippanel.com/v1</span>
							</button>
							<button type="button" class="jsms-provider" data-provider="webhook" aria-pressed="<?php echo 'webhook' === $gw['provider'] ? 'true' : 'false'; ?>">
								<div class="jsms-provider-top"><span class="jsms-provider-badge" style="background:#334155">{ }</span><span class="jsms-status wait"><?php esc_html_e( 'سفارشی', 'jaamstore' ); ?></span></div>
								<strong><?php esc_html_e( 'وب‌هوک HTTPS سفارشی', 'jaamstore' ); ?></strong>
								<span><?php esc_html_e( 'اتصال به هر سرویس داخلی', 'jaamstore' ); ?></span>
							</button>
						</div>
						<div class="jsms-grid-2" style="margin-top:16px">
							<div class="jsms-field">
								<label for="jsms-base-url"><?php esc_html_e( 'آدرس پایه API (Base URL)', 'jaamstore' ); ?></label>
								<input id="jsms-base-url" type="url" class="jsms-input mono" data-sec="gateway" data-key="base_url" value="<?php echo esc_attr( (string) $gw['base_url'] ); ?>">
							</div>
							<div class="jsms-field">
								<label for="jsms-api-key"><?php esc_html_e( 'API Key / Token (Authorization)', 'jaamstore' ); ?></label>
								<div class="jsms-input-wrap">
									<input id="jsms-api-key" type="password" class="jsms-input mono" autocomplete="new-password" placeholder="<?php echo esc_attr( $has_key ? __( '•••••••• (ذخیره شده — برای تعویض وارد کنید)', 'jaamstore' ) : __( 'توکن یا API Key پنل IPPanel', 'jaamstore' ) ); ?>">
									<button type="button" class="jsms-btn" data-toggle-pass="jsms-api-key"><?php esc_html_e( 'نمایش', 'jaamstore' ); ?></button>
									<button type="button" class="jsms-btn jsms-btn-danger" id="jsms-btn-clear-key" <?php echo $has_key ? '' : 'hidden'; ?>><?php esc_html_e( 'حذف', 'jaamstore' ); ?></button>
								</div>
								<small id="jsms-api-key-note"><?php echo esc_html( $has_key ? __( 'کلید API به‌صورت امن ذخیره شده است.', 'jaamstore' ) : __( 'هنوز کلید API ثبت نشده است.', 'jaamstore' ) ); ?></small>
							</div>
							<div class="jsms-field jsms-full jsms-subbox">
								<strong><?php esc_html_e( 'دریافت خودکار توکن از نام کاربری و رمز عبور IPPanel (اختیاری)', 'jaamstore' ); ?></strong>
								<div class="jsms-grid-3" style="margin-top:8px;align-items:end">
									<div class="jsms-field"><label><?php esc_html_e( 'نام کاربری IPPanel', 'jaamstore' ); ?></label><input type="text" id="jsms-login-user" class="jsms-input mono" data-sec="gateway" data-key="username" value="<?php echo esc_attr( (string) $gw['username'] ); ?>"></div>
									<div class="jsms-field"><label><?php esc_html_e( 'رمز عبور (ذخیره نمی‌شود)', 'jaamstore' ); ?></label><input type="password" id="jsms-login-pass" class="jsms-input mono" autocomplete="off"></div>
									<button type="button" class="jsms-btn" id="jsms-btn-login-token"><?php esc_html_e( 'دریافت توکن (auth/login)', 'jaamstore' ); ?></button>
								</div>
							</div>
							<div class="jsms-field">
								<label for="jsms-from-number"><?php esc_html_e( 'خط خدماتی اصلی (فرمت E.164 یا شماره خط)', 'jaamstore' ); ?></label>
								<div class="jsms-input-wrap">
									<input id="jsms-from-number" type="text" class="jsms-input mono" list="jsms-numbers-list" placeholder="+983000505" data-sec="gateway" data-key="from_number" value="<?php echo esc_attr( (string) $gw['from_number'] ); ?>">
									<button type="button" class="jsms-btn" id="jsms-btn-fetch-numbers"><?php esc_html_e( 'دریافت خطوط', 'jaamstore' ); ?></button>
								</div>
								<datalist id="jsms-numbers-list"></datalist>
							</div>
							<div class="jsms-field">
								<label for="jsms-promo-number"><?php esc_html_e( 'خط اطلاع‌رسانی / پشتیبان', 'jaamstore' ); ?></label>
								<input id="jsms-promo-number" type="text" class="jsms-input mono" list="jsms-numbers-list" data-sec="gateway" data-key="promo_number" value="<?php echo esc_attr( (string) $gw['promo_number'] ); ?>">
							</div>
							<div class="jsms-field">
								<label for="jsms-fallback"><?php esc_html_e( 'مسیر پشتیبان خودکار (Failover)', 'jaamstore' ); ?></label>
								<select id="jsms-fallback" class="jsms-select" data-sec="gateway" data-key="fallback_provider">
									<option value="none" <?php selected( $gw['fallback_provider'], 'none' ); ?>><?php esc_html_e( 'غیرفعال', 'jaamstore' ); ?></option>
									<option value="votp" <?php selected( $gw['fallback_provider'], 'votp' ); ?>><?php esc_html_e( 'تماس صوتی VOTP در IPPanel Edge (برای OTP)', 'jaamstore' ); ?></option>
									<option value="webhook" <?php selected( $gw['fallback_provider'], 'webhook' ); ?>><?php esc_html_e( 'وب‌هوک HTTPS پشتیبان', 'jaamstore' ); ?></option>
								</select>
							</div>
							<div class="jsms-field">
								<label><?php esc_html_e( 'تعداد تلاش مجدد (Retry) و Timeout (ثانیه)', 'jaamstore' ); ?></label>
								<div class="jsms-input-wrap">
									<input type="number" class="jsms-input tabular" min="0" max="5" data-sec="gateway" data-key="retry_count" value="<?php echo esc_attr( (string) $gw['retry_count'] ); ?>" aria-label="<?php esc_attr_e( 'تعداد تلاش مجدد', 'jaamstore' ); ?>">
									<input type="number" class="jsms-input tabular" min="3" max="30" data-sec="gateway" data-key="timeout" value="<?php echo esc_attr( (string) $gw['timeout'] ); ?>" aria-label="<?php esc_attr_e( 'مهلت پاسخ به ثانیه', 'jaamstore' ); ?>">
								</div>
							</div>
							<div class="jsms-field jsms-full">
								<label for="jsms-webhook-url"><?php esc_html_e( 'آدرس وب‌هوک HTTPS سفارشی (برای درگاه سفارشی یا Failover)', 'jaamstore' ); ?></label>
								<input id="jsms-webhook-url" type="url" class="jsms-input mono" placeholder="https://example.com/sms-hook" data-sec="gateway" data-key="webhook_url" value="<?php echo esc_attr( (string) $gw['webhook_url'] ); ?>">
							</div>
							<div class="jsms-field">
								<label for="jsms-low-credit"><?php esc_html_e( 'آستانه ایمیل هشدار افت اعتبار (ریال)', 'jaamstore' ); ?></label>
								<input id="jsms-low-credit" type="number" class="jsms-input tabular" min="0" data-sec="gateway" data-key="low_credit_threshold" value="<?php echo esc_attr( (string) $gw['low_credit_threshold'] ); ?>">
							</div>
							<div class="jsms-field">
								<label for="jsms-low-email"><?php esc_html_e( 'ایمیل دریافت هشدار افت اعتبار', 'jaamstore' ); ?></label>
								<input id="jsms-low-email" type="email" class="jsms-input ltr" placeholder="admin@jaamstore.ir" data-sec="gateway" data-key="low_credit_email" value="<?php echo esc_attr( (string) $gw['low_credit_email'] ); ?>">
							</div>
						</div>
					</section>

					<!-- TAB 03: OTP & SECURITY -->
					<section class="jsms-card" data-jsms-panel="otp" hidden>
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'تنظیمات کد یک‌بارمصرف (OTP) و ضدسوءاستفاده', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'کدهای OTP فقط به‌صورت هش‌شده با HMAC ذخیره می‌شوند و سقف نرخ ساعتی بر اساس شماره و IP محافظت می‌شود.', 'jaamstore' ); ?></p>
							</div>
							<span class="jsms-pill"><?php esc_html_e( 'محافظت SMS Pumping', 'jaamstore' ); ?></span>
						</div>
						<div class="jsms-grid-3">
							<div class="jsms-field">
								<label><?php esc_html_e( 'طول کد OTP', 'jaamstore' ); ?></label>
								<select class="jsms-select" data-sec="otp" data-key="length">
									<?php foreach ( array( 4, 5, 6, 7, 8 ) as $len ) : ?>
									<option value="<?php echo esc_attr( (string) $len ); ?>" <?php selected( (int) $otp['length'], $len ); ?>><?php echo esc_html( Normalizer::fa( (string) $len ) . ' ' . __( 'رقمی', 'jaamstore' ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div class="jsms-field"><label><?php esc_html_e( 'مدت اعتبار کد (ثانیه)', 'jaamstore' ); ?></label><input type="number" class="jsms-input tabular" min="30" max="900" data-sec="otp" data-key="ttl_seconds" value="<?php echo esc_attr( (string) $otp['ttl_seconds'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'انتظار ارسال مجدد (ثانیه)', 'jaamstore' ); ?></label><input type="number" class="jsms-input tabular" min="15" max="600" data-sec="otp" data-key="cooldown_seconds" value="<?php echo esc_attr( (string) $otp['cooldown_seconds'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'سقف هر شماره در ساعت', 'jaamstore' ); ?></label><input type="number" class="jsms-input tabular" min="1" max="50" data-sec="otp" data-key="max_per_phone_hour" value="<?php echo esc_attr( (string) $otp['max_per_phone_hour'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'سقف هر IP در ساعت', 'jaamstore' ); ?></label><input type="number" class="jsms-input tabular" min="1" max="200" data-sec="otp" data-key="max_per_ip_hour" value="<?php echo esc_attr( (string) $otp['max_per_ip_hour'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'حداکثر تلاش اشتباه / قفل (دقیقه)', 'jaamstore' ); ?></label><div class="jsms-input-wrap"><input type="number" class="jsms-input tabular" min="2" max="15" data-sec="otp" data-key="max_attempts" value="<?php echo esc_attr( (string) $otp['max_attempts'] ); ?>"><input type="number" class="jsms-input tabular" min="1" max="1440" data-sec="otp" data-key="lockout_minutes" value="<?php echo esc_attr( (string) $otp['lockout_minutes'] ); ?>"></div></div>
						</div>
						<div class="jsms-grid-2" style="margin-top:16px">
							<label class="jsms-toggle <?php echo ! empty( $otp['webotp_enabled'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'تکمیل خودکار کد (WebOTP / Auto-Fill)', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'افزودن autocomplete="one-time-code" در موبایل', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="otp" data-key="webotp_enabled" <?php checked( ! empty( $otp['webotp_enabled'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $otp['fa_digits_enabled'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'تبدیل خودکار ارقام فارسی و عربی', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'پذیرش ۰۹۱۳… و کدهای فارسی بدون خطا', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="otp" data-key="fa_digits_enabled" <?php checked( ! empty( $otp['fa_digits_enabled'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $otp['auto_submit'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'ارسال خودکار پس از تکمیل رقم آخر', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'تأیید فوری بدون نیاز به لمس دکمه', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="otp" data-key="auto_submit" <?php checked( ! empty( $otp['auto_submit'] ) ); ?>>
							</label>
							<label class="jsms-toggle <?php echo ! empty( $otp['voice_fallback'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'دکمه ارسال کد صوتی (IPPanel VOTP)', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'نمایش گزینه «دریافت کد با تماس صوتی» پس از ارسال پیامک', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="otp" data-key="voice_fallback" <?php checked( ! empty( $otp['voice_fallback'] ) ); ?>>
							</label>
							<div class="jsms-field"><label><?php esc_html_e( 'الگوی اعتبارسنجی موبایل (Regex)', 'jaamstore' ); ?></label><input type="text" class="jsms-input mono" data-sec="otp" data-key="phone_regex" value="<?php echo esc_attr( (string) $otp['phone_regex'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'لیست سفید تست ادمین (شماره یا IP)', 'jaamstore' ); ?></label><input type="text" class="jsms-input ltr" data-sec="otp" data-key="whitelist" value="<?php echo esc_attr( (string) $otp['whitelist'] ); ?>"></div>
							<div class="jsms-field jsms-full"><label><?php esc_html_e( 'لیست سیاه شماره‌ها یا IPهای مسدودشده (هر خط یک مورد)', 'jaamstore' ); ?></label><textarea class="jsms-textarea ltr" data-sec="otp" data-key="blacklist"><?php echo esc_textarea( (string) $otp['blacklist'] ); ?></textarea></div>
						</div>
					</section>

					<!-- TAB 04: PATTERNS & TEST -->
					<section class="jsms-card" data-jsms-panel="patterns" hidden>
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'کتابخانه پترن‌ها، نگاشت متغیرها و ارسال تستی', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'پترن‌های حساب IPPanel Edge خود را مستقیماً دریافت کنید و نام متغیرها (بدون علامت %) را به فیلدهای ووکامرس متصل نمایید.', 'jaamstore' ); ?></p>
							</div>
							<button type="button" class="jsms-btn jsms-btn-primary" id="jsms-btn-fetch-patterns"><?php esc_html_e( 'همگام‌سازی پترن‌ها از IPPanel', 'jaamstore' ); ?></button>
						</div>
						<div id="jsms-remote-patterns" class="jsms-remote-pats" hidden></div>
						<div class="jsms-sms-layout">
							<div class="jsms-pat-editor">
								<div class="jsms-grid-2">
									<div class="jsms-field">
										<label for="jsms-pat-select"><?php esc_html_e( 'انتخاب رویداد / پترن', 'jaamstore' ); ?></label>
										<select id="jsms-pat-select" class="jsms-select">
											<?php foreach ( $patterns as $key => $pat ) : ?>
											<option value="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( (string) ( $pat['label'] ?? $key ) ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div class="jsms-field">
										<label for="jsms-pat-mode"><?php esc_html_e( 'روش ارسال در IPPanel Edge', 'jaamstore' ); ?></label>
										<select id="jsms-pat-mode" class="jsms-select">
											<option value="pattern"><?php esc_html_e( 'پترن خدماتی (pattern)', 'jaamstore' ); ?></option>
											<option value="webservice"><?php esc_html_e( 'وب‌سرویس متن آزاد (webservice)', 'jaamstore' ); ?></option>
											<option value="votp"><?php esc_html_e( 'تماس صوتی (votp)', 'jaamstore' ); ?></option>
										</select>
									</div>
									<div class="jsms-field jsms-full">
										<label for="jsms-pat-code"><?php esc_html_e( 'کد پترن در IPPanel Edge (pattern_code)', 'jaamstore' ); ?></label>
										<input id="jsms-pat-code" type="text" class="jsms-input mono" placeholder="aibg4dsfertj5ht">
									</div>
								</div>
								<div class="jsms-field">
									<label for="jsms-pat-body"><?php esc_html_e( 'متن قالب پترن (برای پیش‌نمایش و ارسال webservice)', 'jaamstore' ); ?></label>
									<textarea id="jsms-pat-body" class="jsms-textarea"></textarea>
									<div class="jsms-var-chips" id="jsms-var-chips">
										<?php foreach ( array( 'code', 'ttl', 'name', 'order', 'total', 'tracking', 'carrier', 'amount', 'balance', 'product', 'stock', 'status', 'note', 'brand' ) as $chip ) : ?>
										<button type="button" class="jsms-chip" data-insert="%<?php echo esc_attr( $chip ); ?>%">%<?php echo esc_html( $chip ); ?>%</button>
										<?php endforeach; ?>
									</div>
								</div>
								<div class="jsms-field">
									<div class="jsms-inline-head">
										<label><?php esc_html_e( 'جدول نگاشت متغیرها (params در API)', 'jaamstore' ); ?></label>
										<button type="button" class="jsms-btn jsms-btn-sm" id="jsms-btn-add-var"><?php esc_html_e( '+ افزودن متغیر', 'jaamstore' ); ?></button>
									</div>
									<div class="jsms-table-wrap">
										<table class="jsms-table">
											<thead><tr><th><?php esc_html_e( 'نام متغیر (بدون %)', 'jaamstore' ); ?></th><th><?php esc_html_e( 'مقدار پویا از سایت', 'jaamstore' ); ?></th><th></th></tr></thead>
											<tbody id="jsms-vars-body"></tbody>
										</table>
									</div>
									<select id="jsms-sources-template" hidden>
										<?php foreach ( $sources as $sk => $sl ) : ?>
										<option value="<?php echo esc_attr( $sk ); ?>"><?php echo esc_html( $sl ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="jsms-subbox">
									<div class="jsms-grid-3" style="align-items:end">
										<div class="jsms-field"><label><?php esc_html_e( 'شماره موبایل تست', 'jaamstore' ); ?></label><input type="tel" id="jsms-test-phone" class="jsms-input ltr" placeholder="09138008763"></div>
										<div class="jsms-field"><label><?php echo esc_html( 'مقدار نمونه %code%' ); ?></label><input type="text" id="jsms-test-sample" class="jsms-input tabular" value="48291"></div>
										<button type="button" class="jsms-btn jsms-btn-navy" id="jsms-btn-send-test"><?php esc_html_e( 'ارسال پیامک تستی', 'jaamstore' ); ?></button>
									</div>
								</div>
							</div>
							<aside class="jsms-phone" aria-label="<?php esc_attr_e( 'پیش‌نمایش پیامک', 'jaamstore' ); ?>">
								<div class="jsms-phone-notch"></div>
								<div class="jsms-phone-head"><strong id="jsms-preview-from"><?php echo esc_html( '' !== (string) $gw['from_number'] ? (string) $gw['from_number'] : '+983000505' ); ?></strong><span><?php esc_html_e( 'پیامک خدماتی جم استور', 'jaamstore' ); ?></span></div>
								<div class="jsms-bubble" id="jsms-sms-preview"></div>
								<div class="jsms-phone-foot"><span id="jsms-preview-parts"></span><span><?php echo esc_html( Normalizer::fa( (string) wp_date( 'H:i' ) ) ); ?></span></div>
							</aside>
						</div>
					</section>

					<!-- TAB 05: EVENTS MATRIX -->
					<section class="jsms-card" data-jsms-panel="events" hidden>
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'ماتریس اعلان سفارشات، مدیران، کیف پول و ساعات سکوت', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'برای هر رویداد مشخص کنید پیامک مشتری، مدیر سایت و کد پترن مربوطه فعال باشد. برای هر مدیر یک درخواست مستقل pattern ارسال می‌شود.', 'jaamstore' ); ?></p>
							</div>
							<span class="jsms-pill is-warn"><?php esc_html_e( 'ساعات سکوت با استثنای OTP', 'jaamstore' ); ?></span>
						</div>
						<div class="jsms-table-wrap" style="margin-bottom:16px">
							<table class="jsms-table">
								<thead><tr><th><?php esc_html_e( 'رویداد', 'jaamstore' ); ?></th><th><?php esc_html_e( 'مشتری', 'jaamstore' ); ?></th><th><?php esc_html_e( 'مدیر', 'jaamstore' ); ?></th><th><?php esc_html_e( 'کد پترن', 'jaamstore' ); ?></th></tr></thead>
								<tbody id="jsms-matrix-body">
									<?php foreach ( $patterns as $ek => $ep ) : ?>
										<?php
										if ( 'otp_login' === $ek ) {
											continue;
										}
										?>
									<tr data-event-row="<?php echo esc_attr( $ek ); ?>">
										<td><?php echo esc_html( (string) ( $ep['label'] ?? $ek ) ); ?></td>
										<td><input type="checkbox" class="jsms-switch" data-pat-flag="customer_enabled" data-pat-key="<?php echo esc_attr( $ek ); ?>" <?php checked( ! empty( $ep['customer_enabled'] ) ); ?>></td>
										<td><input type="checkbox" class="jsms-switch" data-pat-flag="admin_enabled" data-pat-key="<?php echo esc_attr( $ek ); ?>" <?php checked( ! empty( $ep['admin_enabled'] ) ); ?>></td>
										<td><input type="text" class="jsms-input mono jsms-input-sm" data-pat-code="<?php echo esc_attr( $ek ); ?>" value="<?php echo esc_attr( (string) ( $ep['code'] ?? '' ) ); ?>"></td>
									</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
						<div class="jsms-grid-2">
							<div class="jsms-field"><label><?php esc_html_e( 'شماره‌های مدیران و تیم فروش (با ویرگول جدا کنید)', 'jaamstore' ); ?></label><input type="text" class="jsms-input ltr" placeholder="09138008763, 09131112233" data-sec="events" data-key="admin_mobiles" value="<?php echo esc_attr( (string) $events['admin_mobiles'] ); ?>"></div>
							<div class="jsms-field"><label><?php esc_html_e( 'آستانه هشدار ویژه سفارش بالا (تومان)', 'jaamstore' ); ?></label><input type="number" class="jsms-input tabular" min="0" data-sec="events" data-key="high_value_threshold" value="<?php echo esc_attr( (string) $events['high_value_threshold'] ); ?>"></div>
							<label class="jsms-toggle <?php echo ! empty( $events['quiet_hours_enabled'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'فعال‌سازی ساعات سکوت شبانه', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'پیامک‌های غیراضطراری تا پایان ساعت سکوت زمان‌بندی می‌شوند', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="events" data-key="quiet_hours_enabled" <?php checked( ! empty( $events['quiet_hours_enabled'] ) ); ?>>
							</label>
							<div class="jsms-field">
								<label><?php esc_html_e( 'بازه ساعات سکوت', 'jaamstore' ); ?></label>
								<div class="jsms-input-wrap">
									<input type="time" class="jsms-input ltr" data-sec="events" data-key="quiet_start" value="<?php echo esc_attr( (string) $events['quiet_start'] ); ?>">
									<span><?php esc_html_e( 'تا', 'jaamstore' ); ?></span>
									<input type="time" class="jsms-input ltr" data-sec="events" data-key="quiet_end" value="<?php echo esc_attr( (string) $events['quiet_end'] ); ?>">
								</div>
							</div>
							<label class="jsms-toggle jsms-full <?php echo ! empty( $events['async_orders'] ) ? 'is-checked' : ''; ?>">
								<div><strong><?php esc_html_e( 'ارسال صفی (Async) برای سفارشات و کیف پول', 'jaamstore' ); ?></strong><span><?php esc_html_e( 'کدهای OTP همیشه فوری و هم‌زمان ارسال می‌شوند؛ اعلان‌های سفارش در صف پس‌زمینه پردازش می‌گردند.', 'jaamstore' ); ?></span></div>
								<input type="checkbox" class="jsms-switch" data-sec="events" data-key="async_orders" <?php checked( ! empty( $events['async_orders'] ) ); ?>>
							</label>
						</div>
					</section>

					<!-- TAB 06: LOGS & TOOLS -->
					<section class="jsms-card" data-jsms-panel="logs" hidden>
						<div class="jsms-card-head">
							<div>
								<h2><?php esc_html_e( 'آمار مصرف، گزارش ارسال، Webhook DLR و پشتیبان‌گیری', 'jaamstore' ); ?></h2>
								<p><?php esc_html_e( 'استعلام مستقیم وضعیت تحویل از /api/report/recipients، خروجی JSON تنظیمات و تاریخچه تغییرات ادمین.', 'jaamstore' ); ?></p>
							</div>
							<div class="jsms-btn-group">
								<button type="button" class="jsms-btn jsms-btn-navy" id="jsms-btn-poll-dlr"><?php esc_html_e( 'استعلام DLR', 'jaamstore' ); ?></button>
								<button type="button" class="jsms-btn" id="jsms-btn-export"><?php esc_html_e( 'دانلود JSON', 'jaamstore' ); ?></button>
								<label class="jsms-btn jsms-file-btn"><?php esc_html_e( 'درون‌ریزی', 'jaamstore' ); ?><input type="file" id="jsms-file-import" accept=".json"></label>
							</div>
						</div>
						<div class="jsms-grid-2" style="margin-bottom:16px">
							<div class="jsms-subbox">
								<?php /* translators: %s: total SMS sent in last 30 days */ ?>
								<strong class="jsms-box-title"><?php echo esc_html( sprintf( __( 'تفکیک مصرف ۳۰ روز اخیر (%s پیامک)', 'jaamstore' ), Normalizer::fa( (string) $total_30d ) ) ); ?></strong>
								<div class="jsms-bars tabular">
									<div class="jsms-bar-row"><span><?php esc_html_e( 'ورود OTP', 'jaamstore' ); ?> (<?php echo esc_html( Normalizer::fa( (string) $otp_30d ) ); ?>)</span><div class="jsms-bar-track"><div class="jsms-bar-fill gold" style="width:<?php echo esc_attr( (string) $otp_pct ); ?>%"></div></div><strong><?php echo esc_html( Normalizer::fa( (string) $otp_pct ) ); ?>٪</strong></div>
									<div class="jsms-bar-row"><span><?php esc_html_e( 'سفارش مشتری', 'jaamstore' ); ?> (<?php echo esc_html( Normalizer::fa( (string) $order_30d ) ); ?>)</span><div class="jsms-bar-track"><div class="jsms-bar-fill" style="width:<?php echo esc_attr( (string) $order_pct ); ?>%"></div></div><strong><?php echo esc_html( Normalizer::fa( (string) $order_pct ) ); ?>٪</strong></div>
									<div class="jsms-bar-row"><span><?php esc_html_e( 'مدیر / کیف پول', 'jaamstore' ); ?> (<?php echo esc_html( Normalizer::fa( (string) $other_30d ) ); ?>)</span><div class="jsms-bar-track"><div class="jsms-bar-fill green" style="width:<?php echo esc_attr( (string) $other_pct ); ?>%"></div></div><strong><?php echo esc_html( Normalizer::fa( (string) $other_pct ) ); ?>٪</strong></div>
								</div>
							</div>
							<div class="jsms-subbox">
								<label class="jsms-box-title"><?php esc_html_e( 'آدرس Webhook DLR (هدر X-Jaam-Dlr-Secret)', 'jaamstore' ); ?></label>
								<input type="text" class="jsms-input mono" readonly value="<?php echo esc_attr( rest_url( 'jaamstore/v1/sms/dlr' ) ); ?>">
								<div class="jsms-input-wrap" style="margin-top:8px">
									<input type="password" class="jsms-input mono" id="jsms-dlr-secret" readonly autocomplete="off" value="<?php echo esc_attr( $secrets['dlr_secret'] ); ?>">
									<button type="button" class="jsms-btn jsms-btn-sm" id="jsms-btn-rotate-dlr"><?php esc_html_e( 'تعویض کلید', 'jaamstore' ); ?></button>
								</div>
								<label class="jsms-toggle <?php echo ! empty( $events['dlr_webhook_enabled'] ) ? 'is-checked' : ''; ?>" style="margin-top:8px">
									<div><strong><?php esc_html_e( 'پذیرش وب‌هوک DLR فعال باشد', 'jaamstore' ); ?></strong></div>
									<input type="checkbox" class="jsms-switch" data-sec="events" data-key="dlr_webhook_enabled" <?php checked( ! empty( $events['dlr_webhook_enabled'] ) ); ?>>
								</label>
							</div>
						</div>
						<div class="jsms-log-filters">
							<input type="search" id="jsms-log-search" class="jsms-input" placeholder="<?php esc_attr_e( 'جست‌وجوی شماره، رویداد یا کد پیگیری…', 'jaamstore' ); ?>">
							<select id="jsms-log-status" class="jsms-select">
								<option value=""><?php esc_html_e( 'همه وضعیت‌ها', 'jaamstore' ); ?></option>
								<option value="delivered"><?php esc_html_e( 'تحویل شده', 'jaamstore' ); ?></option>
								<option value="sent"><?php esc_html_e( 'ارسال شده', 'jaamstore' ); ?></option>
								<option value="queued"><?php esc_html_e( 'در صف', 'jaamstore' ); ?></option>
								<option value="failed"><?php esc_html_e( 'ناموفق', 'jaamstore' ); ?></option>
								<option value="blacklisted"><?php esc_html_e( 'لیست سیاه', 'jaamstore' ); ?></option>
							</select>
							<button type="button" class="jsms-btn" id="jsms-btn-filter-logs"><?php esc_html_e( 'بروزرسانی', 'jaamstore' ); ?></button>
						</div>
						<div class="jsms-table-wrap">
							<table class="jsms-table">
								<thead><tr><th><?php esc_html_e( 'شماره', 'jaamstore' ); ?></th><th><?php esc_html_e( 'رویداد', 'jaamstore' ); ?></th><th><?php esc_html_e( 'کانال', 'jaamstore' ); ?></th><th><?php esc_html_e( 'وضعیت', 'jaamstore' ); ?></th><th><?php esc_html_e( 'کد پیگیری', 'jaamstore' ); ?></th><th><?php esc_html_e( 'زمان', 'jaamstore' ); ?></th></tr></thead>
								<tbody id="jsms-logs-body">
									<?php if ( array() === $logs ) : ?>
									<tr><td colspan="6" class="jsms-empty"><?php esc_html_e( 'هنوز پیامکی ثبت نشده است.', 'jaamstore' ); ?></td></tr>
									<?php else : ?>
										<?php foreach ( $logs as $l ) : ?>
											<?php $cls = in_array( $l['status'], array( 'delivered', 'sent' ), true ) ? 'ok' : ( 'queued' === $l['status'] ? 'wait' : 'err' ); ?>
									<tr>
										<td class="ltr"><?php echo esc_html( $l['recipient_masked'] ); ?></td>
										<td><?php echo esc_html( $l['event'] ); ?></td>
										<td class="mono"><?php echo esc_html( $l['channel'] ); ?></td>
										<td>
											<span class="jsms-status <?php echo esc_attr( $cls ); ?>" <?php echo '' !== $l['error_message'] ? 'title="' . esc_attr( $l['error_message'] ) . '"' : ''; ?>><?php echo esc_html( $l['status'] ); ?></span>
											<?php if ( '' !== $l['error_message'] ) : ?>
											<small class="jsms-log-err"><?php echo esc_html( $l['error_message'] ); ?></small>
											<?php endif; ?>
										</td>
										<td class="mono"><?php echo esc_html( '' !== $l['outbox_id'] ? $l['outbox_id'] : $l['status_code'] ); ?></td>
										<td class="tabular"><?php echo esc_html( $l['time_label'] ); ?></td>
									</tr>
										<?php endforeach; ?>
									<?php endif; ?>
								</tbody>
							</table>
						</div>
						<div class="jsms-subbox" style="margin-top:16px">
							<strong class="jsms-box-title"><?php esc_html_e( 'تاریخچه تغییرات ادمین (Audit Trail)', 'jaamstore' ); ?></strong>
							<div class="jsms-audit-list">
								<?php if ( array() === $audit_list ) : ?>
								<p class="jsms-empty-sm"><?php esc_html_e( 'هنوز تغییری ثبت نشده است.', 'jaamstore' ); ?></p>
								<?php else : ?>
									<?php foreach ( $audit_list as $a ) : ?>
								<div class="jsms-audit-row">
									<strong><?php echo esc_html( (string) ( $a['actor_name'] ?? '' ) ); ?></strong>
									<span><?php echo esc_html( (string) ( $a['summary'] ?? '' ) ); ?></span>
									<small class="tabular"><?php echo esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', (int) ( $a['created_at'] ?? 0 ) ) ); ?></small>
								</div>
									<?php endforeach; ?>
								<?php endif; ?>
							</div>
						</div>
					</section>

					<div class="jsms-savebar">
						<div class="jsms-savebar-note" id="jsms-savebar-note"><?php esc_html_e( 'آماده ذخیره تغییرات · مطابق IPPanel Edge v1', 'jaamstore' ); ?></div>
						<div class="jsms-btn-group">
							<button type="button" class="jsms-btn jsms-btn-danger" id="jsms-btn-reset"><?php esc_html_e( 'بازنشانی', 'jaamstore' ); ?></button>
							<button type="button" class="jsms-btn jsms-btn-primary" id="jsms-btn-save"><?php esc_html_e( 'ذخیره تغییرات', 'jaamstore' ); ?></button>
						</div>
					</div>
				</div>
			</div>
			<div class="jsms-toast" id="jsms-toast" role="status" aria-live="polite" hidden></div>
		</div>
		<?php
	}
}
