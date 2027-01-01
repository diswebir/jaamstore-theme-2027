<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/**
 * IPPanel Edge REST API v1 client.
 *
 * Matches https://ippanelcom.github.io/Edge-Document/docs/ verbatim:
 * - Base URL: https://edge.ippanel.com/v1
 * - Header:   Authorization: {api_key_or_token}
 * - Envelope: { "data": ..., "meta": { "status": bool, "message": string, "message_code": string, "errors": object } }
 */
final class IpPanelEdgeClient {

	public const BASE_URL_DEFAULT = 'https://edge.ippanel.com/v1';

	private string $base_url;
	private string $token;
	private int $timeout;
	private int $retries;

	/** Normalize an IPPanel Edge base URL (strips trailing /api, ensures /v1 on edge.ippanel.com). */
	public static function normalize_base_url( string $raw ): string {
		$clean = rtrim( trim( $raw ), '/' );
		if ( '' === $clean ) {
			return self::BASE_URL_DEFAULT;
		}
		if ( str_ends_with( $clean, '/api' ) ) {
			$clean = rtrim( substr( $clean, 0, -4 ), '/' );
		}
		$parts = function_exists( 'wp_parse_url' ) ? wp_parse_url( $clean ) : parse_url( $clean ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Fallback for standalone unit tests without WP loaded.
		if ( is_array( $parts ) && strtolower( (string) ( $parts['host'] ?? '' ) ) === 'edge.ippanel.com' ) {
			$path = rtrim( (string) ( $parts['path'] ?? '' ), '/' );
			if ( '' === $path ) {
				return self::BASE_URL_DEFAULT;
			}
		}
		return function_exists( 'esc_url_raw' ) ? ( '' !== esc_url_raw( $clean ) ? rtrim( esc_url_raw( $clean ), '/' ) : self::BASE_URL_DEFAULT ) : $clean;
	}

	/** Construct an IPPanel Edge API client instance. */
	public function __construct( string $base_url = self::BASE_URL_DEFAULT, string $token = '', int $timeout = 8, int $retries = 2 ) {
		$this->base_url = self::normalize_base_url( $base_url );
		$this->token    = trim( (string) preg_replace( '/[\r\n]+/', '', $token ) );
		$this->timeout  = max( 3, min( 30, $timeout ) );
		$this->retries  = max( 0, min( 5, $retries ) );
	}

	/** Build a client configured from saved SMS settings and secret token. */
	public static function from_settings(): self {
		$gw    = Settings::section( 'gateway' );
		$token = Schema::secrets()['api_key'];
		return new self(
			(string) ( $gw['base_url'] ?? self::BASE_URL_DEFAULT ),
			$token,
			(int) ( $gw['timeout'] ?? 8 ),
			(int) ( $gw['retry_count'] ?? 2 )
		);
	}

	/**
	 * Build a pattern send payload matching POST {base_url}/api/send with sending_type="pattern".
	 *
	 * @param array<string,scalar> $params Template placeholder values without % delimiters.
	 * @return array<string,mixed>
	 */
	public static function build_pattern_payload( string $from_number, string $pattern_code, string $recipient, array $params ): array {
		$clean_params = array();
		foreach ( $params as $key => $val ) {
			$clean_key = trim( (string) $key, "% \t\n\r\0\x0B" );
			if ( '' !== $clean_key ) {
				$clean_params[ $clean_key ] = (string) $val;
			}
		}
		return array(
			'sending_type' => 'pattern',
			'from_number'  => Phone::sender_to_e164( $from_number ),
			'code'         => trim( $pattern_code ),
			'recipients'   => array( Phone::to_e164( $recipient ) ),
			'params'       => (object) $clean_params,
		);
	}

	/**
	 * Build a webservice send payload matching POST {base_url}/api/send with sending_type="webservice".
	 *
	 * @param list<string> $recipients Recipient phone numbers (normalized to E.164).
	 * @return array<string,mixed>
	 */
	public static function build_webservice_payload( string $from_number, array $recipients, string $message, string $send_time_utc = '' ): array {
		$normalized = array();
		foreach ( $recipients as $phone ) {
			$e164 = Phone::to_e164( $phone );
			if ( '' !== $e164 && ! in_array( $e164, $normalized, true ) ) {
				$normalized[] = $e164;
			}
		}
		$payload = array(
			'sending_type' => 'webservice',
			'from_number'  => Phone::sender_to_e164( $from_number ),
			'message'      => $message,
			'params'       => array(
				'recipients' => $normalized,
			),
		);
		if ( '' !== trim( $send_time_utc ) ) {
			$payload['send_time'] = trim( $send_time_utc );
		}
		return $payload;
	}

	/**
	 * Build a Voice OTP (VOTP) payload matching POST {base_url}/api/send with sending_type="votp".
	 *
	 * @return array<string,mixed>
	 */
	public static function build_votp_payload( string $recipient, string $code ): array {
		return array(
			'sending_type' => 'votp',
			'message'      => trim( $code ),
			'params'       => array(
				'recipients' => array( Phone::to_e164( $recipient ) ),
			),
		);
	}

	/**
	 * Send a pattern SMS (strictly one recipient per IPPanel Edge specification).
	 *
	 * @param array<string,scalar> $params Variable key/value map without % delimiters.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function send_pattern( string $from_number, string $pattern_code, string $recipient, array $params ): array {
		$payload = self::build_pattern_payload( $from_number, $pattern_code, $recipient, $params );
		if ( '' === $payload['from_number'] ) {
			return self::local_error( __( 'شماره خط ارسال‌کننده نامعتبر است.', 'jaamstore' ) );
		}
		if ( '' === $payload['code'] ) {
			return self::local_error( __( 'کد پترن تنظیم نشده است.', 'jaamstore' ) );
		}
		if ( '' === ( $payload['recipients'][0] ?? '' ) ) {
			return self::local_error( __( 'شماره گیرنده معتبر نیست.', 'jaamstore' ) );
		}
		return $this->request( 'POST', '/api/send', $payload );
	}

	/**
	 * Send a plain webservice SMS with optional UTC scheduled send_time (YYYY-MM-DD HH:MM:SS).
	 *
	 * @param list<string> $recipients Recipient phone numbers.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function send_webservice( string $from_number, array $recipients, string $message, string $send_time_utc = '' ): array {
		$payload = self::build_webservice_payload( $from_number, $recipients, $message, $send_time_utc );
		if ( '' === $payload['from_number'] ) {
			return self::local_error( __( 'شماره خط ارسال‌کننده نامعتبر است.', 'jaamstore' ) );
		}
		if ( array() === $payload['params']['recipients'] ) {
			return self::local_error( __( 'هیچ شماره گیرنده معتبری یافت نشد.', 'jaamstore' ) );
		}
		if ( '' === trim( $message ) ) {
			return self::local_error( __( 'متن پیامک خالی است.', 'jaamstore' ) );
		}
		return $this->request( 'POST', '/api/send', $payload );
	}

	/**
	 * Send a Voice OTP (VOTP) call to a single recipient.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function send_votp( string $recipient, string $code ): array {
		$payload = self::build_votp_payload( $recipient, $code );
		if ( '' === ( $payload['params']['recipients'][0] ?? '' ) ) {
			return self::local_error( __( 'شماره گیرنده معتبر نیست.', 'jaamstore' ) );
		}
		return $this->request( 'POST', '/api/send', $payload );
	}

	/**
	 * Obtain an auth token via POST {base_url}/api/acl/auth/login.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function login( string $username, string $password ): array {
		return $this->request(
			'POST',
			'/api/acl/auth/login',
			array(
				'username' => trim( $username ),
				'password' => $password,
			),
			false
		);
	}

	/**
	 * Validate the active token via POST {base_url}/api/acl/auth/check_token.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function check_token(): array {
		return $this->request( 'POST', '/api/acl/auth/check_token' );
	}

	/**
	 * Fetch current credit balance via GET {base_url}/api/payment/credit/mine.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function my_credit(): array {
		return $this->request( 'GET', '/api/payment/credit/mine' );
	}

	/**
	 * List sender numbers assigned to the account via GET {base_url}/api/number/numbers.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function list_numbers( int $page = 1, int $per_page = 50 ): array {
		$path = add_query_arg(
			array(
				'page'     => max( 1, $page ),
				'per_page' => max( 1, min( 100, $per_page ) ),
			),
			'/api/number/numbers'
		);
		return $this->request( 'GET', $path );
	}

	/**
	 * List patterns via GET {base_url}/api/patterns, omitting empty/null filters strictly per Edge docs.
	 *
	 * @param array<string,string|bool> $filters Optional filter[code|title|is_share|state|type] values.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function list_patterns( int $page = 1, int $per_page = 50, array $filters = array() ): array {
		$query = array(
			'page'     => max( 1, $page ),
			'per_page' => max( 1, min( 100, $per_page ) ),
		);
		foreach ( array( 'code', 'title', 'is_share', 'state', 'type' ) as $key ) {
			if ( ! array_key_exists( $key, $filters ) ) {
				continue;
			}
			$val = $filters[ $key ];
			if ( is_bool( $val ) ) {
				$query[ "filter[$key]" ] = $val ? 'true' : 'false';
			} elseif ( '' !== trim( (string) $val ) ) {
				$query[ "filter[$key]" ] = trim( (string) $val );
			}
		}
		return $this->request( 'GET', add_query_arg( $query, '/api/patterns' ) );
	}

	/**
	 * Fetch all patterns across multiple pages (capped at $max_pages x 100 items).
	 *
	 * @return array{ok:bool,message:string,patterns:list<array<string,mixed>>}
	 */
	public function list_all_patterns( int $max_pages = 5 ): array {
		$all      = array();
		$page     = 1;
		$last     = 1;
		$max_page = max( 1, min( 10, $max_pages ) );
		do {
			$res = $this->list_patterns( $page, 100 );
			if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
				return array(
					'ok'       => 1 < $page,
					'message'  => $res['message'],
					'patterns' => $all,
				);
			}
			foreach ( $res['data'] as $item ) {
				if ( is_array( $item ) && ! empty( $item['pattern_code'] ) && is_string( $item['pattern_code'] ) ) {
					$all[] = $item;
				}
			}
			$meta = is_array( $res['raw'] ?? null ) && is_array( $res['raw']['meta'] ?? null ) ? $res['raw']['meta'] : array();
			$last = isset( $meta['last_page'] ) && is_numeric( $meta['last_page'] ) ? (int) $meta['last_page'] : 1;
			++$page;
		} while ( $page <= $last && $page <= $max_page );

		return array(
			'ok'       => true,
			'message'  => '',
			'patterns' => $all,
		);
	}

	/**
	 * Fetch a single pattern definition via GET {base_url}/api/patterns/{pattern_code}.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function get_pattern( string $pattern_code ): array {
		return $this->request( 'GET', '/api/patterns/' . rawurlencode( trim( $pattern_code ) ) );
	}

	/**
	 * Fetch summary delivery report via GET {base_url}/api/report/by_bulk.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function outbox_by_bulk( string $outbox_id ): array {
		return $this->request( 'GET', add_query_arg( 'messages_outbox_id', rawurlencode( trim( $outbox_id ) ), '/api/report/by_bulk' ) );
	}

	/**
	 * Fetch per-recipient delivery status (0..4) via GET {base_url}/api/report/recipients.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public function recipients_report( string $bulk_id, int $page = 1, int $per_page = 10 ): array {
		$path = add_query_arg(
			array(
				'page'     => max( 1, $page ),
				'per_page' => max( 1, min( 100, $per_page ) ),
				'bulk_id'  => trim( $bulk_id ),
			),
			'/api/report/recipients'
		);
		return $this->request( 'GET', $path );
	}

	/**
	 * Parse an IPPanel Edge JSON envelope into a normalized result shape.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	public static function parse_response( int $http_code, string $body ): array {
		$decoded   = json_decode( $body, true );
		$arr       = is_array( $decoded ) ? $decoded : array();
		$meta      = is_array( $arr['meta'] ?? null ) ? $arr['meta'] : array();
		$data      = $arr['data'] ?? null;
		$meta_ok   = isset( $meta['status'] ) ? (bool) $meta['status'] : ( $http_code >= 200 && $http_code < 300 );
		$ok        = $http_code >= 200 && $http_code < 300 && $meta_ok;
		$msg_code  = isset( $meta['message_code'] ) && is_scalar( $meta['message_code'] ) ? (string) $meta['message_code'] : (string) $http_code;
		$message   = isset( $meta['message'] ) && is_string( $meta['message'] ) ? $meta['message'] : '';
		$outbox_id = '';
		if ( is_array( $data ) && is_array( $data['message_outbox_ids'] ?? null ) && isset( $data['message_outbox_ids'][0] ) && is_scalar( $data['message_outbox_ids'][0] ) ) {
			$outbox_id = (string) $data['message_outbox_ids'][0];
		}
		if ( ! $ok && '' === $message ) {
			$errors = $arr['errors'] ?? ( $meta['errors'] ?? array() );
			if ( is_array( $errors ) && array() !== $errors ) {
				$first = reset( $errors );
				if ( is_array( $first ) && isset( $first[0] ) && is_string( $first[0] ) ) {
					$message = $first[0];
				}
			}
			if ( '' === $message ) {
				$message = sprintf( 'HTTP %d', $http_code );
			}
		}
		return array(
			'ok'          => $ok,
			'http'        => $http_code,
			'status_code' => $msg_code,
			'message'     => $message,
			'outbox_id'   => $outbox_id,
			'data'        => $data,
			'raw'         => $arr,
		);
	}

	/**
	 * Execute a validated HTTP request against IPPanel Edge with transient retry on 5xx/network failure.
	 *
	 * @param array<string,mixed>|null $body Request JSON body for POST calls.
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	private function request( string $method, string $path, ?array $body = null, bool $require_auth = true ): array {
		if ( $require_auth && '' === $this->token ) {
			return self::local_error( __( 'کلید API یا توکن IPPanel Edge تنظیم نشده است.', 'jaamstore' ) );
		}
		$url = $this->base_url . $path;
		if ( ! str_starts_with( $url, 'https://' ) && ! apply_filters( 'jaam_sms_allow_insecure_http', false, $url ) ) {
			return self::local_error( __( 'آدرس پایه درگاه باید با HTTPS شروع شود.', 'jaamstore' ) );
		}
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( $require_auth ) {
			$headers['Authorization'] = $this->token;
		}
		$args = array(
			'method'             => $method,
			'timeout'            => $this->timeout,
			'redirection'        => 0,
			'reject_unsafe_urls' => true,
			'headers'            => $headers,
		);
		if ( null !== $body ) {
			$encoded      = wp_json_encode( $body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			$args['body'] = is_string( $encoded ) ? $encoded : '{}';
		}

		$attempts = 0;
		$max      = ( 'POST' === $method && '/api/send' === $path ) ? 1 : ( $this->retries + 1 );
		$last     = self::local_error( __( 'پاسخی از سرور پیامک دریافت نشد.', 'jaamstore' ) );

		while ( $attempts < $max ) {
			++$attempts;
			$response = wp_safe_remote_request( $url, $args );
			if ( is_wp_error( $response ) ) {
				$last = self::local_error( $response->get_error_message(), 'wp_error' );
				continue;
			}
			$http_code = (int) wp_remote_retrieve_response_code( $response );
			$raw_body  = (string) wp_remote_retrieve_body( $response );
			$last      = self::parse_response( $http_code, $raw_body );
			if ( $last['ok'] || $http_code < 500 ) {
				return $last;
			}
		}
		return $last;
	}

	/**
	 * Build a normalized local validation/transport error result.
	 *
	 * @return array{ok:bool,http:int,status_code:string,message:string,outbox_id:string,data:mixed,raw:mixed}
	 */
	private static function local_error( string $message, string $code = 'local' ): array {
		return array(
			'ok'          => false,
			'http'        => 0,
			'status_code' => $code,
			'message'     => $message,
			'outbox_id'   => '',
			'data'        => null,
			'raw'         => null,
		);
	}
}
