<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Central SMS dispatcher with variable mapping, quiet hours, async queue, failover, logging, and DLR. */
final class Dispatcher {

	/** Register cron handlers and DLR REST webhook endpoint. */
	public static function register(): void {
		add_action( 'jaam_sms_dispatch_queued', array( self::class, 'handle_queued' ), 10, 4 );
		add_action( 'jaam_sms_poll_dlr', array( self::class, 'poll_dlr' ) );
		add_action( 'jaam_sms_check_credit', array( self::class, 'check_credit' ) );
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
		return '' !== $provided && hash_equals( $expected, $provided );
	}

	/** Update a delivery log row when a DLR webhook callback arrives. */
	public static function handle_dlr_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		global $wpdb;
		$params    = $request->get_json_params();
		$data      = is_array( $params ) ? $params : $request->get_params();
		$outbox_id = '';
		foreach ( array( 'message_outbox_id', 'bulk_id', 'id' ) as $k ) {
			if ( isset( $data[ $k ] ) && is_scalar( $data[ $k ] ) && '' !== trim( (string) $data[ $k ] ) ) {
				$outbox_id = sanitize_text_field( trim( (string) $data[ $k ] ) );
				break;
			}
		}
		$status_id = isset( $data['message_status'] ) && is_scalar( $data['message_status'] )
			? (string) $data['message_status']
			: ( isset( $data['status'] ) && is_scalar( $data['status'] ) ? (string) $data['status'] : '' );
		$outbox_id = substr( $outbox_id, 0, 120 );
		if ( '' === $outbox_id || ! in_array( trim( $status_id ), array( '0', '1', '2', '3', '4' ), true ) ) {
			return new \WP_REST_Response(
				array(
					'ok'      => false,
					'message' => 'invalid outbox_id or message_status',
				),
				400
			);
		}
		$mapped  = self::map_dlr_status( $status_id );
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}jaam_sms_logs SET status = %s, status_code = %s, updated_at = %d WHERE outbox_id = %s AND status IN ('queued','sent')",
				$mapped,
				'dlr:' . sanitize_key( $status_id ),
				time(),
				$outbox_id
			)
		);
		return new \WP_REST_Response(
			array(
				'ok'      => true,
				'status'  => $mapped,
				'updated' => false === $updated ? 0 : (int) $updated,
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
		$otp_cfg      = Settings::section( 'otp' );
		$regex        = (string) ( $otp_cfg['phone_regex'] ?? '^09[0-9]{9}$' );
		$local        = Phone::to_local( $recipient_raw, $regex );
		$is_otp       = 'otp_login' === $event;
		$ref_type     = isset( $meta['ref_type'] ) && is_string( $meta['ref_type'] ) ? sanitize_key( $meta['ref_type'] ) : '';
		$ref_id       = isset( $meta['ref_id'] ) ? absint( $meta['ref_id'] ) : 0;
		$existing_log = isset( $meta['log_id'] ) ? absint( $meta['log_id'] ) : 0;

		if ( '' === $local ) {
			$msg    = __( 'شماره موبایل معتبر نیست.', 'jaamstore' );
			$log_id = self::write_log( $existing_log, $recipient_raw, $event, 'pattern', '', 'ippanel_edge', '', 'failed', 'invalid_phone', $msg, 1, $ref_type, $ref_id, 0, 0 );
			return array(
				'ok'        => false,
				'status'    => 'failed',
				'message'   => $msg,
				'outbox_id' => '',
				'log_id'    => $log_id,
			);
		}

		$is_whitelisted = Phone::matches_list( (string) ( $otp_cfg['whitelist'] ?? '' ), $local, '' );
		if ( ! $is_whitelisted && Phone::matches_list( (string) ( $otp_cfg['blacklist'] ?? '' ), $local, '' ) ) {
			$msg    = __( 'شماره در لیست سیاه قرار دارد.', 'jaamstore' );
			$log_id = self::write_log( $existing_log, $local, $event, 'pattern', '', 'ippanel_edge', '', 'blacklisted', 'blacklist', $msg, 1, $ref_type, $ref_id, 0, 0 );
			return array(
				'ok'        => false,
				'status'    => 'blacklisted',
				'message'   => $msg,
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
		$vars     = isset( $meta['override_vars'] ) && is_array( $meta['override_vars'] ) ? $meta['override_vars'] : ( is_array( $pat['vars'] ?? null ) ? $pat['vars'] : array() );
		$events   = Settings::section( 'events' );
		$sync     = $is_otp || ! empty( $meta['force_sync'] ) || empty( $events['async_orders'] );

		$quiet_until   = $is_otp ? 0 : self::quiet_end_timestamp();
		$send_time_utc = '';
		if ( $quiet_until > 0 && empty( $meta['force_sync'] ) ) {
			if ( 'webservice' === $mode && 'ippanel_edge' === ( Settings::section( 'gateway' )['provider'] ?? 'ippanel_edge' ) ) {
				// Use IPPanel Edge's native UTC send_time scheduler for webservice messages.
				$send_time_utc = gmdate( 'Y-m-d H:i:s', $quiet_until );
				$sync          = true;
			} else {
				$log_id = self::write_log( $existing_log, $local, $event, $mode, $code, 'ippanel_edge', '', 'queued', 'quiet_hours', '', 1, $ref_type, $ref_id, 0, $quiet_until );
				set_transient( 'jaam_sms_ctx_' . $log_id, $context, max( 48 * HOUR_IN_SECONDS, ( $quiet_until - time() ) + DAY_IN_SECONDS ) );
				wp_schedule_single_event(
					$quiet_until,
					'jaam_sms_dispatch_queued',
					array(
						$event,
						$local,
						array(),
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
		}

		if ( ! $sync ) {
			$log_id = self::write_log( $existing_log, $local, $event, $mode, $code, 'ippanel_edge', '', 'queued', 'async_queue', '', 1, $ref_type, $ref_id, 0, time() );
			set_transient( 'jaam_sms_ctx_' . $log_id, $context, 48 * HOUR_IN_SECONDS );
			wp_schedule_single_event(
				time() + 2,
				'jaam_sms_dispatch_queued',
				array(
					$event,
					$local,
					array(),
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

		return self::deliver_now( $event, $local, $mode, $code, $body, $vars, $context, $ref_type, $ref_id, $existing_log, $meta, $send_time_utc );
	}

	/**
	 * Execute a queued background SMS job.
	 *
	 * @param array<string,scalar> $context Runtime variables.
	 * @param array<string,mixed>  $meta    Queue metadata.
	 */
	public static function handle_queued( string $event, string $phone_local, array $context, array $meta ): void {
		$log_id = isset( $meta['log_id'] ) ? (int) $meta['log_id'] : 0;
		if ( array() === $context && $log_id > 0 ) {
			$stored = get_transient( 'jaam_sms_ctx_' . $log_id );
			if ( is_array( $stored ) ) {
				$context = $stored;
			}
			delete_transient( 'jaam_sms_ctx_' . $log_id );
		}
		$meta['force_sync'] = true;
		self::send_event( $event, $phone_local, $context, $meta );
	}

	/**
	 * Perform the synchronous provider request with automatic failover fallback.
	 *
	 * @param array<string,string> $vars          Variable mapping.
	 * @param array<string,scalar> $context       Runtime values.
	 * @param array<string,mixed>  $meta          Optional draft overrides (override_from, client).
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
		int $log_id,
		array $meta = array(),
		string $send_time_utc = ''
	): array {
		$gw       = Settings::section( 'gateway' );
		$provider = isset( $meta['override_provider'] ) && is_string( $meta['override_provider'] ) ? $meta['override_provider'] : (string) ( $gw['provider'] ?? 'ippanel_edge' );
		$from     = isset( $meta['override_from'] ) && is_string( $meta['override_from'] ) && '' !== trim( $meta['override_from'] )
			? trim( $meta['override_from'] )
			: (string) ( $gw['from_number'] ?? '' );
		if ( '' === $from ) {
			$from = (string) ( $gw['promo_number'] ?? '' );
		}
		$client          = ( $meta['client'] ?? null ) instanceof IpPanelEdgeClient ? $meta['client'] : IpPanelEdgeClient::from_settings();
		$resolved_params = self::resolve_vars( $vars, $context );
		$rendered_text   = self::render_body( $body, $vars, $context );
		$msg_parts       = max( 1, (int) ceil( mb_strlen( $rendered_text ) / 70 ) );

		$result = self::send_via_provider( $provider, $mode, $from, $code, $local, $resolved_params, $rendered_text, $context, $client, $send_time_utc );
		$used   = $provider;

		// Failover fallback if primary request failed.
		$fallback = (string) ( $gw['fallback_provider'] ?? 'none' );
		if ( ! $result['ok'] && 'none' !== $fallback ) {
			if ( 'votp' === $fallback && ! empty( Settings::section( 'otp' )['voice_fallback'] ) && isset( $context['otp_code'] ) && '' !== (string) $context['otp_code'] ) {
				$fb_res = $client->send_votp( $local, (string) $context['otp_code'] );
				if ( $fb_res['ok'] ) {
					$result = $fb_res;
					$used   = 'ippanel_votp';
					$mode   = 'votp';
				}
			} elseif ( 'webhook' === $fallback && 'otp_login' !== $event && '' !== trim( (string) ( $gw['webhook_url'] ?? '' ) ) ) {
				$fb_res = self::send_webhook( (string) $gw['webhook_url'], $local, $event, $code, $rendered_text, $resolved_params );
				if ( $fb_res['ok'] ) {
					$result = $fb_res;
					$used   = 'webhook';
				}
			}
		}

		$status = $result['ok'] ? ( '' !== $send_time_utc ? 'queued' : 'sent' ) : 'failed';
		$log_id = self::write_log(
			$log_id,
			$local,
			$event,
			$mode,
			$code,
			$used,
			$result['outbox_id'],
			$status,
			$result['status_code'],
			$result['ok'] ? '' : $result['message'],
			$msg_parts,
			$ref_type,
			$ref_id,
			1,
			'' !== $send_time_utc ? (int) strtotime( $send_time_utc . ' UTC' ) : 0
		);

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
		array $context,
		IpPanelEdgeClient $client,
		string $send_time_utc = ''
	): array {
		if ( 'webhook' === $provider ) {
			$url = (string) ( Settings::section( 'gateway' )['webhook_url'] ?? '' );
			return self::send_webhook( $url, $local, $mode, $code, $rendered_text, $params );
		}
		if ( 'votp' === $mode ) {
			$otp = isset( $context['otp_code'] ) ? (string) $context['otp_code'] : $rendered_text;
			return $client->send_votp( $local, $otp );
		}
		if ( 'webservice' === $mode ) {
			return $client->send_webservice( $from, array( $local ), $rendered_text, $send_time_utc );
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
		$resp    = wp_safe_remote_post(
			$clean,
			array(
				'timeout'            => $timeout,
				'redirection'        => 0,
				'reject_unsafe_urls' => true,
				'headers'            => array( 'Content-Type' => 'application/json' ),
				'body'               => (string) wp_json_encode(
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

	/** Insert or update a delivery record in jaam_sms_logs without creating duplicates for queued retries. */
	private static function write_log(
		int $existing_id,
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
		$now = time();
		if ( $existing_id > 0 ) {
			$wpdb->update(
				$wpdb->prefix . 'jaam_sms_logs',
				array(
					'channel'       => sanitize_key( $channel ),
					'pattern_code'  => mb_substr( sanitize_text_field( $pattern_code ), 0, 64 ),
					'gateway'       => sanitize_key( $gateway ),
					'outbox_id'     => mb_substr( sanitize_text_field( $outbox_id ), 0, 64 ),
					'status'        => sanitize_key( $status ),
					'status_code'   => mb_substr( sanitize_text_field( $status_code ), 0, 24 ),
					'error_message' => mb_substr( sanitize_text_field( $error_message ), 0, 500 ),
					'msg_parts'     => max( 1, min( 20, $msg_parts ) ),
					'attempts'      => $attempts,
					'updated_at'    => $now,
				),
				array( 'id' => $existing_id ),
				array( '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d' ),
				array( '%d' )
			);
			return $existing_id;
		}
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

	/** Poll IPPanel Edge recipient report API for oldest-checked pending delivery rows. */
	public static function poll_dlr( int $limit = 20 ): int {
		if ( ! Settings::gateway_ready() || 'ippanel_edge' !== ( Settings::section( 'gateway' )['provider'] ?? 'ippanel_edge' ) ) {
			return 0;
		}
		global $wpdb;
		$now  = time();
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, outbox_id FROM {$wpdb->prefix}jaam_sms_logs WHERE status = 'sent' AND outbox_id <> '' AND created_at > %d AND updated_at < %d ORDER BY updated_at ASC LIMIT %d",
				$now - ( 2 * DAY_IN_SECONDS ),
				$now - 60,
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
			$row_id    = (int) ( $row['id'] ?? 0 );
			if ( '' === $outbox_id || $row_id <= 0 ) {
				continue;
			}
			$res = $client->recipients_report( $outbox_id, 1, 5 );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) || ! is_array( $res['data'][0] ?? null ) ) {
				$wpdb->update( $wpdb->prefix . 'jaam_sms_logs', array( 'updated_at' => $now ), array( 'id' => $row_id ), array( '%d' ), array( '%d' ) );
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
						'updated_at'  => $now,
					),
					array( 'id' => $row_id ),
					array( '%s', '%s', '%d' ),
					array( '%d' )
				);
				++$updated;
			} else {
				$wpdb->update( $wpdb->prefix . 'jaam_sms_logs', array( 'updated_at' => $now ), array( 'id' => $row_id ), array( '%d' ), array( '%d' ) );
			}
		}
		return $updated;
	}

	/** Scheduled daily credit check that refreshes cached balance and triggers low-credit email alerts. */
	public static function check_credit(): void {
		if ( ! Settings::gateway_ready() || 'ippanel_edge' !== ( Settings::section( 'gateway' )['provider'] ?? 'ippanel_edge' ) ) {
			return;
		}
		$res = IpPanelEdgeClient::from_settings()->my_credit();
		if ( ! $res['ok'] || ! is_array( $res['data'] ) || ! isset( $res['data']['credit'] ) || ! is_numeric( $res['data']['credit'] ) ) {
			return;
		}
		$credit = (float) $res['data']['credit'];
		update_option(
			'jaam_sms_cached_credit',
			array(
				'credit'     => $credit,
				'gift'       => isset( $res['data']['gift'] ) && is_numeric( $res['data']['gift'] ) ? (float) $res['data']['gift'] : 0.0,
				'updated_at' => time(),
			),
			false
		);
		self::maybe_alert_low_credit( $credit );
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
