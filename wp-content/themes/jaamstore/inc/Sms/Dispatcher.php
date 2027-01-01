<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Central SMS dispatcher with variable mapping, quiet hours, async queue, failover, logging, and DLR. */
final class Dispatcher {

	/** Register cron handlers and DLR REST webhook endpoint. */
	public static function register(): void {
		add_action( 'jaam_sms_dispatch_queued', array( self::class, 'handle_queued' ), 10, 4 );
		add_action( 'jaam_sms_poll_dlr', array( self::class, 'poll_dlr' ) );
		add_action( 'rest_api_init', array( self::class, 'register_dlr_route' ) );
	}

	/** Register the authenticated DLR callback REST endpoint for external webhook delivery updates. */
	public static function register_dlr_route(): void {
		register_rest_route(
			'jaamstore/v1',
			'/sms/dlr',
			array(
				'methods'             => 'POST',
				'callback'            => array( self::class, 'handle_dlr_webhook' ),
				'permission_callback' => array( self::class, 'verify_dlr_request' ),
			)
		);
	}

	/** Authorize incoming DLR webhooks with constant-time secret comparison. */
	public static function verify_dlr_request( \WP_REST_Request $request ): bool {
		$events = Settings::section( 'events' );
		if ( empty( $events['dlr_webhook_enabled'] ) ) {
			return false;
		}
		$expected = Schema::secrets()['dlr_secret'];
		if ( '' === $expected ) {
			return false;
		}
		$provided = (string) $request->get_header( 'x-jaam-dlr-secret' );
		if ( '' === $provided ) {
			$param    = $request->get_param( 'secret' );
			$provided = is_string( $param ) ? $param : '';
		}
		return '' !== $provided && hash_equals( $expected, $provided );
	}

	/** Update a delivery log row when a DLR webhook callback arrives. */
	public static function handle_dlr_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$params    = $request->get_json_params();
		$data      = is_array( $params ) ? $params : array();
		$outbox_id = isset( $data['message_outbox_id'] ) && is_scalar( $data['message_outbox_id'] )
			? sanitize_text_field( (string) $data['message_outbox_id'] )
			: ( isset( $data['bulk_id'] ) && is_scalar( $data['bulk_id'] ) ? sanitize_text_field( (string) $data['bulk_id'] ) : '' );
		$status_id = isset( $data['message_status'] ) && is_scalar( $data['message_status'] ) ? (string) $data['message_status'] : '';
		if ( '' === $outbox_id ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => 'missing outbox_id',
				),
				400
			);
		}
		$mapped = self::map_dlr_status( $status_id );
		$wpdb->update(
			$wpdb->prefix . 'jaam_sms_logs',
			array(
				'status'      => $mapped,
				'status_code' => 'dlr:' . sanitize_key( $status_id ),
				'updated_at'  => time(),
			),
			array( 'outbox_id' => $outbox_id ),
			array( '%s', '%s', '%d' ),
			array( '%s' )
		);
		return new \WP_REST_Response(
			array(
				'ok'     => true,
				'status' => $mapped,
			),
			200
		);
	}

	/** Map IPPanel Edge recipient message_status (0..4) to internal log status. */
	public static function map_dlr_status( string $code ): string {
		return match ( trim( $code ) ) {
			'2'     => 'delivered',
			'3'     => 'failed',
			'4'     => 'blacklisted',
			default => 'sent',
		};
	}

	/**
	 * Determine whether a local HH:MM clock string falls inside the configured quiet window.
	 */
	public static function is_quiet_time( string $now_hhmm, string $start_hhmm, string $end_hhmm ): bool {
		if ( $start_hhmm === $end_hhmm ) {
			return false;
		}
		if ( $start_hhmm < $end_hhmm ) {
			return $now_hhmm >= $start_hhmm && $now_hhmm < $end_hhmm;
		}
		return $now_hhmm >= $start_hhmm || $now_hhmm < $end_hhmm;
	}

	/** Compute the next UTC Unix timestamp when quiet hours end (0 when not currently quiet). */
	public static function quiet_end_timestamp(): int {
		$events = Settings::section( 'events' );
		if ( empty( $events['quiet_hours_enabled'] ) ) {
			return 0;
		}
		$start = (string) ( $events['quiet_start'] ?? '23:00' );
		$end   = (string) ( $events['quiet_end'] ?? '08:00' );
		$tz    = wp_timezone();
		$now   = new \DateTimeImmutable( 'now', $tz );
		if ( ! self::is_quiet_time( $now->format( 'H:i' ), $start, $end ) ) {
			return 0;
		}
		list( $eh, $em ) = array_map( 'intval', explode( ':', $end ) );
		$target          = $now->setTime( $eh, $em, 0 );
		if ( $target->getTimestamp() <= $now->getTimestamp() ) {
			$target = $target->modify( '+1 day' );
		}
		return $target->getTimestamp();
	}

	/**
	 * Resolve mapped pattern variables from a context dictionary.
	 *
	 * @param array<string,string> $var_map Pattern placeholder => context source key.
	 * @param array<string,scalar> $context Runtime event values.
	 * @return array<string,string>
	 */
	public static function resolve_vars( array $var_map, array $context ): array {
		$defaults = array(
			'brand_name'      => (string) ( function_exists( 'jaam_settings' ) ? ( jaam_settings( 'brand' )['name'] ?? get_bloginfo( 'name' ) ) : get_bloginfo( 'name' ) ),
			'site_url'        => (string) home_url( '/' ),
			'otp_ttl_seconds' => (string) ( Settings::section( 'otp' )['ttl_seconds'] ?? 120 ),
		);
		$pool     = array_merge( $defaults, $context );
		$out      = array();
		foreach ( $var_map as $token => $source ) {
			$key = trim( (string) $token, "% \t\n\r\0\x0B" );
			if ( '' !== $key ) {
				$out[ $key ] = isset( $pool[ $source ] ) ? (string) $pool[ $source ] : '';
			}
		}
		return $out;
	}

	/**
	 * Substitute %token% placeholders inside a message body using resolved var map and context.
	 *
	 * @param array<string,string> $var_map Pattern variable mapping.
	 * @param array<string,scalar> $context Runtime event values.
	 */
	public static function render_body( string $body, array $var_map, array $context ): string {
		$resolved = self::resolve_vars( $var_map, $context );
		$replace  = array();
		foreach ( $resolved as $token => $val ) {
			$replace[ '%' . $token . '%' ] = $val;
		}
		// Fallback common tokens even if removed from mapping.
		foreach ( array(
			'code'     => 'otp_code',
			'ttl'      => 'otp_ttl_seconds',
			'name'     => 'first_name',
			'order'    => 'order_code',
			'total'    => 'order_total',
			'tracking' => 'postal_code',
			'carrier'  => 'postal_carrier',
			'amount'   => 'amount',
			'balance'  => 'balance_after',
			'brand'    => 'brand_name',
			'product'  => 'product_title',
			'stock'    => 'stock_qty',
			'status'   => 'order_status',
			'note'     => 'note',
		) as $tok => $src ) {
			$ph = '%' . $tok . '%';
			if ( ! isset( $replace[ $ph ] ) && isset( $context[ $src ] ) ) {
				$replace[ $ph ] = (string) $context[ $src ];
			}
		}
		return strtr( $body, $replace );
	}

	/**
	 * Send or queue an SMS for a configured event key.
	 *
	 * @param array<string,scalar> $context Runtime variables for the event pattern.
	 * @param array<string,mixed>  $meta    Optional keys: ref_type, ref_id, force_sync, override_code, override_body, override_mode.
	 * @return array{ok:bool,status:string,message:string,outbox_id:string,log_id:int}
	 */
	public static function send_event( string $event, string $recipient_raw, array $context = array(), array $meta = array() ): array {
		$otp_cfg  = Settings::section( 'otp' );
		$regex    = (string) ( $otp_cfg['phone_regex'] ?? '^09[0-9]{9}$' );
		$local    = Phone::to_local( $recipient_raw, $regex );
		$is_otp   = 'otp_login' === $event;
		$ref_type = isset( $meta['ref_type'] ) && is_string( $meta['ref_type'] ) ? sanitize_key( $meta['ref_type'] ) : '';
		$ref_id   = isset( $meta['ref_id'] ) ? absint( $meta['ref_id'] ) : 0;

		if ( '' === $local ) {
			$log_id = self::insert_log( $recipient_raw, $event, 'pattern', '', 'ippanel_edge', '', 'failed', 'invalid_phone', __( 'شماره موبایل معتبر نیست.', 'jaamstore' ), 1, $ref_type, $ref_id, 0, 0 );
			return array(
				'ok'        => false,
				'status'    => 'failed',
				'message'   => __( 'شماره موبایل معتبر نیست.', 'jaamstore' ),
				'outbox_id' => '',
				'log_id'    => $log_id,
			);
		}

		$is_whitelisted = Phone::matches_list( (string) ( $otp_cfg['whitelist'] ?? '' ), $local, '' );
		if ( ! $is_whitelisted && Phone::matches_list( (string) ( $otp_cfg['blacklist'] ?? '' ), $local, '' ) ) {
			$log_id = self::insert_log( $local, $event, 'pattern', '', 'ippanel_edge', '', 'blacklisted', 'blacklist', __( 'شماره در لیست سیاه قرار دارد.', 'jaamstore' ), 1, $ref_type, $ref_id, 0, 0 );
			return array(
				'ok'        => false,
				'status'    => 'blacklisted',
				'message'   => __( 'شماره در لیست سیاه قرار دارد.', 'jaamstore' ),
				'outbox_id' => '',
				'log_id'    => $log_id,
			);
		}

		$patterns = Settings::section( 'patterns' );
		$pat      = is_array( $patterns[ $event ] ?? null ) ? $patterns[ $event ] : array(
			'code' => '',
			'body' => '',
			'vars' => array(),
			'mode' => 'pattern',
		);
		$mode     = isset( $meta['override_mode'] ) && is_string( $meta['override_mode'] ) ? $meta['override_mode'] : (string) ( $pat['mode'] ?? 'pattern' );
		$code     = isset( $meta['override_code'] ) && is_string( $meta['override_code'] ) ? $meta['override_code'] : (string) ( $pat['code'] ?? '' );
		$body     = isset( $meta['override_body'] ) && is_string( $meta['override_body'] ) ? $meta['override_body'] : (string) ( $pat['body'] ?? '' );
		$vars     = is_array( $pat['vars'] ?? null ) ? $pat['vars'] : array();
		$events   = Settings::section( 'events' );
		$sync     = $is_otp || ! empty( $meta['force_sync'] ) || empty( $events['async_orders'] );

		$quiet_until = $is_otp ? 0 : self::quiet_end_timestamp();
		if ( $quiet_until > 0 && empty( $meta['force_sync'] ) ) {
			$log_id = self::insert_log( $local, $event, $mode, $code, 'ippanel_edge', '', 'queued', 'quiet_hours', '', 1, $ref_type, $ref_id, 0, $quiet_until );
			wp_schedule_single_event(
				$quiet_until,
				'jaam_sms_dispatch_queued',
				array(
					$event,
					$local,
					$context,
					array(
						'log_id'   => $log_id,
						'ref_type' => $ref_type,
						'ref_id'   => $ref_id,
					),
				)
			);
			return array(
				'ok'        => true,
				'status'    => 'queued',
				'message'   => __( 'به‌دلیل ساعات سکوت در صف زمان‌بندی قرار گرفت.', 'jaamstore' ),
				'outbox_id' => '',
				'log_id'    => $log_id,
			);
		}

		if ( ! $sync ) {
			$log_id = self::insert_log( $local, $event, $mode, $code, 'ippanel_edge', '', 'queued', 'async_queue', '', 1, $ref_type, $ref_id, 0, time() );
			wp_schedule_single_event(
				time() + 2,
				'jaam_sms_dispatch_queued',
				array(
					$event,
					$local,
					$context,
					array(
						'log_id'   => $log_id,
						'ref_type' => $ref_type,
						'ref_id'   => $ref_id,
					),
				)
			);
			return array(
				'ok'        => true,
				'status'    => 'queued',
				'message'   => __( 'در صف ارسال قرار گرفت.', 'jaamstore' ),
				'outbox_id' => '',
				'log_id'    => $log_id,
			);
		}

		$existing_log = isset( $meta['log_id'] ) ? absint( $meta['log_id'] ) : 0;
		return self::deliver_now( $event, $local, $mode, $code, $body, $vars, $context, $ref_type, $ref_id, $existing_log );
	}

	/**
	 * Execute a queued background SMS job.
	 *
	 * @param array<string,scalar> $context Runtime variables.
	 * @param array<string,mixed>  $meta    Queue metadata.
	 */
	public static function handle_queued( string $event, string $phone_local, array $context, array $meta ): void {
		$meta['force_sync'] = true;
		self::send_event( $event, $phone_local, $context, $meta );
	}

	/**
	 * Perform the synchronous provider request with automatic failover fallback.
	 *
	 * @param array<string,string> $vars    Variable mapping.
	 * @param array<string,scalar> $context Runtime values.
	 * @return array{ok:bool,status:string,message:string,outbox_id:string,log_id:int}
	 */
	private static function deliver_now(
		string $event,
		string $local,
		string $mode,
		string $code,
		string $body,
		array $vars,
		array $context,
		string $ref_type,
		int $ref_id,
		int $log_id
	): array {
		$gw       = Settings::section( 'gateway' );
		$provider = (string) ( $gw['provider'] ?? 'ippanel_edge' );
		$from     = (string) ( $gw['from_number'] ?? '' );
		if ( '' === $from ) {
			$from = (string) ( $gw['promo_number'] ?? '' );
		}
		$resolved_params = self::resolve_vars( $vars, $context );
		$rendered_text   = self::render_body( $body, $vars, $context );
		$msg_parts       = max( 1, (int) ceil( mb_strlen( $rendered_text ) / 70 ) );

		$result = self::send_via_provider( $provider, $mode, $from, $code, $local, $resolved_params, $rendered_text, $context );
		$used   = $provider;

		// Failover fallback if primary request failed.
		$fallback = (string) ( $gw['fallback_provider'] ?? 'none' );
		if ( ! $result['ok'] && 'none' !== $fallback ) {
			if ( 'votp' === $fallback && isset( $context['otp_code'] ) && '' !== (string) $context['otp_code'] ) {
				$fb_res = IpPanelEdgeClient::from_settings()->send_votp( $local, (string) $context['otp_code'] );
				if ( $fb_res['ok'] ) {
					$result = $fb_res;
					$used   = 'ippanel_votp';
					$mode   = 'votp';
				}
			} elseif ( 'webhook' === $fallback && '' !== trim( (string) ( $gw['webhook_url'] ?? '' ) ) ) {
				$fb_res = self::send_webhook( (string) $gw['webhook_url'], $local, $event, $code, $rendered_text, $resolved_params );
				if ( $fb_res['ok'] ) {
					$result = $fb_res;
					$used   = 'webhook';
				}
			}
		}

		$status = $result['ok'] ? 'sent' : 'failed';
		if ( $log_id > 0 ) {
			global $wpdb;
			$wpdb->update(
				$wpdb->prefix . 'jaam_sms_logs',
				array(
					'channel'       => $mode,
					'pattern_code'  => $code,
					'gateway'       => $used,
					'outbox_id'     => $result['outbox_id'],
					'status'        => $status,
					'status_code'   => $result['status_code'],
					'error_message' => $result['ok'] ? '' : mb_substr( $result['message'], 0, 500 ),
					'msg_parts'     => $msg_parts,
					'attempts'      => 1,
					'updated_at'    => time(),
				),
				array( 'id' => $log_id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d' ),
				array( '%d' )
			);
		} else {
			$log_id = self::insert_log( $local, $event, $mode, $code, $used, $result['outbox_id'], $status, $result['status_code'], $result['ok'] ? '' : $result['message'], $msg_parts, $ref_type, $ref_id, 1, 0 );
		}

		if ( $result['ok'] ) {
			do_action( 'jaam_sms_sent', $event, $local, $result['outbox_id'], $log_id );
		} else {
			do_action( 'jaam_sms_failed', $event, $local, $result['message'], $log_id );
		}

		return array(
			'ok'        => $result['ok'],
			'status'    => $status,
			'message'   => $result['message'],
			'outbox_id' => $result['outbox_id'],
			'log_id'    => $log_id,
		);
	}

	/**
	 * Dispatch through IPPanel Edge or custom webhook.
	 *
	 * @param array<string,string> $params  Pattern variable map.
	 * @param array<string,scalar> $context Runtime context.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	private static function send_via_provider(
		string $provider,
		string $mode,
		string $from,
		string $code,
		string $local,
		array $params,
		string $rendered_text,
		array $context
	): array {
		if ( 'webhook' === $provider ) {
			$url = (string) ( Settings::section( 'gateway' )['webhook_url'] ?? '' );
			return self::send_webhook( $url, $local, $mode, $code, $rendered_text, $params );
		}
		$client = IpPanelEdgeClient::from_settings();
		if ( 'votp' === $mode ) {
			$otp = isset( $context['otp_code'] ) ? (string) $context['otp_code'] : $rendered_text;
			return $client->send_votp( $local, $otp );
		}
		if ( 'webservice' === $mode ) {
			return $client->send_webservice( $from, array( $local ), $rendered_text );
		}
		return $client->send_pattern( $from, $code, $local, $params );
	}

	/**
	 * Send an SMS payload to a custom HTTPS webhook endpoint.
	 *
	 * @param array<string,string> $params Dynamic variables.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	private static function send_webhook( string $url, string $local, string $mode, string $code, string $text, array $params ): array {
		$clean = trim( $url );
		if ( '' === $clean || ! str_starts_with( $clean, 'https://' ) ) {
			return array(
				'ok'          => false,
				'http'        => 0,
				'status_code' => 'webhook',
				'message'     => __( 'آدرس وب‌هوک باید معتبر و با HTTPS باشد.', 'jaamstore' ),
				'outbox_id'   => '',
				'data'        => null,
				'raw'         => null,
			);
		}
		$timeout = max( 3, min( 30, (int) ( Settings::section( 'gateway' )['timeout'] ?? 8 ) ) );
		$resp    = wp_remote_post(
			$clean,
			array(
				'timeout' => $timeout,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => (string) wp_json_encode(
					array(
						'recipient' => Phone::to_e164( $local ),
						'mode'      => $mode,
						'pattern'   => $code,
						'message'   => $text,
						'params'    => (object) $params,
					),
					JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
				),
			)
		);
		if ( is_wp_error( $resp ) ) {
			return array(
				'ok'          => false,
				'http'        => 0,
				'status_code' => 'wp_error',
				'message'     => $resp->get_error_message(),
				'outbox_id'   => '',
				'data'        => null,
				'raw'         => null,
			);
		}
		$http = (int) wp_remote_retrieve_response_code( $resp );
		$ok   = $http >= 200 && $http < 300;
		return array(
			'ok'          => $ok,
			'http'        => $http,
			'status_code' => (string) $http,
			'message'     => $ok ? __( 'ارسال وب‌هوک انجام شد.', 'jaamstore' ) : sprintf( 'HTTP %d', $http ),
			'outbox_id'   => '',
			'data'        => null,
			'raw'         => null,
		);
	}

	/** Insert a delivery record into jaam_sms_logs. */
	private static function insert_log(
		string $phone_raw,
		string $event,
		string $channel,
		string $pattern_code,
		string $gateway,
		string $outbox_id,
		string $status,
		string $status_code,
		string $error_message,
		int $msg_parts,
		string $ref_type,
		int $ref_id,
		int $attempts,
		int $scheduled_for
	): int {
		global $wpdb;
		$now            = time();
		$local_for_hash = Phone::to_local( $phone_raw );
		$wpdb->insert(
			$wpdb->prefix . 'jaam_sms_logs',
			array(
				'recipient_masked' => Phone::mask( $phone_raw ),
				'recipient_hash'   => Schema::hmac( '' !== $local_for_hash ? $local_for_hash : $phone_raw ),
				'event'            => sanitize_key( $event ),
				'channel'          => sanitize_key( $channel ),
				'pattern_code'     => mb_substr( sanitize_text_field( $pattern_code ), 0, 64 ),
				'gateway'          => sanitize_key( $gateway ),
				'outbox_id'        => mb_substr( sanitize_text_field( $outbox_id ), 0, 64 ),
				'status'           => sanitize_key( $status ),
				'status_code'      => mb_substr( sanitize_text_field( $status_code ), 0, 24 ),
				'error_message'    => mb_substr( sanitize_text_field( $error_message ), 0, 500 ),
				'msg_parts'        => max( 1, min( 20, $msg_parts ) ),
				'ref_type'         => sanitize_key( $ref_type ),
				'ref_id'           => $ref_id,
				'attempts'         => $attempts,
				'scheduled_for'    => $scheduled_for,
				'created_at'       => $now,
				'updated_at'       => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%d' )
		);
		return (int) $wpdb->insert_id;
	}

	/** Poll IPPanel Edge recipient report API for recent pending delivery rows. */
	public static function poll_dlr( int $limit = 20 ): int {
		if ( ! Settings::gateway_ready() || 'ippanel_edge' !== ( Settings::section( 'gateway' )['provider'] ?? 'ippanel_edge' ) ) {
			return 0;
		}
		global $wpdb;
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, outbox_id FROM {$wpdb->prefix}jaam_sms_logs WHERE status = 'sent' AND outbox_id <> '' AND created_at > %d ORDER BY id DESC LIMIT %d",
				time() - ( 2 * DAY_IN_SECONDS ),
				max( 1, min( 50, $limit ) )
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || array() === $rows ) {
			return 0;
		}
		$client  = IpPanelEdgeClient::from_settings();
		$updated = 0;
		foreach ( $rows as $row ) {
			$outbox_id = isset( $row['outbox_id'] ) ? (string) $row['outbox_id'] : '';
			if ( '' === $outbox_id ) {
				continue;
			}
			$res = $client->recipients_report( $outbox_id, 1, 5 );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) || ! is_array( $res['data'][0] ?? null ) ) {
				continue;
			}
			$code   = isset( $res['data'][0]['message_status'] ) && is_scalar( $res['data'][0]['message_status'] ) ? (string) $res['data'][0]['message_status'] : '';
			$status = self::map_dlr_status( $code );
			if ( 'sent' !== $status ) {
				$wpdb->update(
					$wpdb->prefix . 'jaam_sms_logs',
					array(
						'status'      => $status,
						'status_code' => 'dlr:' . $code,
						'updated_at'  => time(),
					),
					array( 'id' => (int) $row['id'] ),
					array( '%s', '%s', '%d' ),
					array( '%d' )
				);
				++$updated;
			}
		}
		return $updated;
	}

	/** Send a once-per-day alert email when credit falls below the configured threshold. */
	public static function maybe_alert_low_credit( float $credit_value ): void {
		$gw        = Settings::section( 'gateway' );
		$threshold = (int) ( $gw['low_credit_threshold'] ?? 0 );
		$email     = sanitize_email( (string) ( $gw['low_credit_email'] ?? '' ) );
		if ( $threshold <= 0 || '' === $email || $credit_value > $threshold ) {
			return;
		}
		if ( get_transient( 'jaam_sms_low_credit_sent' ) ) {
			return;
		}
		set_transient( 'jaam_sms_low_credit_sent', '1', DAY_IN_SECONDS );
		$subject = sprintf( '%s | %s', get_bloginfo( 'name' ), __( 'هشدار کاهش اعتبار پنل پیامک', 'jaamstore' ) );
		$body    = sprintf(
			/* translators: 1: current credit, 2: threshold */
			__( "موجودی فعلی پنل پیامک IPPanel Edge (%1\$s ریال) به کمتر از آستانه هشدار (%2\$s ریال) رسیده است.\nلطفاً جهت جلوگیری از اختلال در ارسال کدهای OTP، اعتبار پنل را شارژ کنید.", 'jaamstore' ),
			number_format_i18n( $credit_value ),
			number_format_i18n( $threshold )
		);
		wp_mail( $email, $subject, $body );
	}
}
