<?php
declare(strict_types=1);
namespace JaamStore\Staff;

/** Reference-only queue. No network calls on the checkout request. */
final class Bale {
	public static function register(): void {
		add_action( 'jaam_staff_tick', array( self::class, 'tick' ) );
		add_action( 'jaam_staff_send', array( self::class, 'flush' ) );
		add_action(
			'switch_theme',
			static function () {
				wp_clear_scheduled_hook( 'jaam_staff_tick' );
				wp_clear_scheduled_hook( 'jaam_staff_send' );
			}
		);
		foreach ( array( 'payment_complete', 'order_status_processing', 'order_status_completed', 'order_status_on-hold', 'order_status_jaam-call' ) as $hook ) {
			add_action(
				'woocommerce_' . $hook,
				static function ( $id ) use ( $hook ) {
					$oid = absint( $id );
					if ( function_exists( 'wc_get_order' ) && \JaamStore\Wallet\TopUp::is_topup_order( wc_get_order( $oid ) ) ) {
						return;
					}
					$pending = in_array( $hook, array( 'order_status_on-hold', 'order_status_jaam-call' ), true );
					self::queue( ( $pending ? 'pending:' : 'purchase:' ) . $oid );
				}
			);
		}
	}

	/** @return array{daily:bool,purchase:bool,pending:bool,ids:array<int,string>,hour:int,days:int} */
	public static function settings(): array {
		$stored   = get_option( 'jaam_staff_settings', array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$raw      = is_array( $stored['ids'] ?? null ) ? $stored['ids'] : array();
		$ids      = array_map( static fn( $id ): string => is_int( $id ) || is_string( $id ) ? (string) $id : '', $raw );
		$ids      = array_values(
			array_unique(
				array_filter(
					$ids,
					static fn( string $id ): bool => 1 === preg_match( '/^-?[1-9][0-9]{0,19}$/D', $id ),
				)
			)
		);
		$hour_raw = $stored['hour'] ?? 8;
		$days_raw = $stored['days'] ?? 90;
		$hour     = ( is_int( $hour_raw ) || is_string( $hour_raw ) ) && preg_match( '/^\\d{1,2}$/D', (string) $hour_raw ) ? min( 23, (int) $hour_raw ) : 8;
		$days     = ( is_int( $days_raw ) || is_string( $days_raw ) ) && preg_match( '/^\\d{1,3}$/D', (string) $days_raw ) ? (int) $days_raw : 90;
		return array(
			'daily'    => in_array( $stored['daily'] ?? false, array( true, 1, '1' ), true ),
			'purchase' => in_array( $stored['purchase'] ?? false, array( true, 1, '1' ), true ),
			'pending'  => in_array( $stored['pending'] ?? false, array( true, 1, '1' ), true ),
			'ids'      => array_slice( $ids, 0, 20 ),
			'hour'     => $hour,
			'days'     => in_array( $days, array( 30, 90, 180, 365 ), true ) ? $days : 90,
		);
	}

	public static function token(): string {
		$token = defined( 'JAAM_BALE_TOKEN' ) ? constant( 'JAAM_BALE_TOKEN' ) : get_option( 'jaam_bale_secret', '' );
		// Keep malformed non-string values visible to the fail-closed guards without coercion warnings.
		return is_string( $token ) ? $token : '!invalid!';
	}

	public static function send( string $chat, string $text ): bool {
		$token = self::token();
		if ( ! preg_match( '/^[A-Za-z0-9:_-]{10,200}$/D', $token ) || ! preg_match( '/^-?[0-9]{1,20}$/D', $chat ) ) {
			return false;
		}
		$response = wp_safe_remote_post(
			'https://tapi.bale.ai/bot' . $token . '/sendMessage',
			array(
				'timeout'     => 8,
				'redirection' => 0,
				'headers'     => array( 'Content-Type' => 'application/json' ),
				'body'        => wp_json_encode(
					array(
						'chat_id' => $chat,
						'text'    => wp_html_excerpt( get_bloginfo( 'name' ) . "\n" . $text, 3300, '…' ),
					)
				),
			)
		);
		$data     = json_decode( wp_remote_retrieve_body( $response ), true );
		return 200 === wp_remote_retrieve_response_code( $response ) && true === ( $data['ok'] ?? false );
	}

	public static function queue( string $ref ): void {
		global $wpdb;
		$settings = self::settings();
		$kind     = explode( ':', $ref )[0];
		$allowed  = 'wallet' === $kind
			? ( str_starts_with( $ref, 'wallet:anomaly:' ) || ( function_exists( 'jaam_settings' ) && ! empty( jaam_settings( 'wallet' )['bale_notify'] ) ) )
			: ! empty( $settings[ $kind ] );
		if ( ! $allowed || ! self::token() || ! $settings['ids'] ) {
			return;
		}
		foreach ( $settings['ids'] as $chat ) {
			$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->prefix}jaam_delivery (ref,recipient,due) VALUES (%s,%s,%d)", $ref, $chat, time() ) );
		}
		$next = wp_next_scheduled( 'jaam_staff_send' );
		if ( $next && $next > time() + 10 ) {
			wp_unschedule_event( $next, 'jaam_staff_send' );
		}
		if ( ! wp_next_scheduled( 'jaam_staff_send' ) ) {
			wp_schedule_single_event( time() + 2, 'jaam_staff_send' );
		}
	}

	public static function tick(): void {
		global $wpdb;
		$s   = self::settings();
		$now = current_datetime();
		if ( (int) $now->format( 'G' ) >= $s['hour'] ) {
			self::queue( 'daily:' . $now->modify( '-1 day' )->format( 'Y-m-d' ) );
		}
		$cut = time() - DAY_IN_SECONDS * $s['days'];
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_staff WHERE stamp < %d LIMIT 5000", $cut ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_delivery WHERE due < %d LIMIT 5000", $cut ) );
		self::flush();
	}

	private static function message( string $ref ): string {
		[$kind, $value] = explode( ':', $ref, 2 );
		if ( 'daily' === $kind ) {
			return Audit::digest( $value );
		}
		if ( 'wallet' === $kind ) {
			return \JaamStore\Wallet\Notifications::bale_message( $value );
		}
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $value ) : false;
		if ( ! $order instanceof \WC_Order || ( 'pending' === $kind && ! $order->has_status( array( 'on-hold', 'jaam-call' ) ) ) || ( 'purchase' === $kind && ! $order->is_paid() ) ) {
			return '';
		}
		$text = ( 'pending' === $kind ? 'سفارش در انتظار تأیید' : 'خرید مشتری' ) . ' #' . $order->get_id() . "\n" . wc_get_order_status_name( $order->get_status() ) . ' | ' . $order->get_total() . ' ' . $order->get_currency();
		foreach ( $order->get_items() as $item ) {
			if ( $item instanceof \WC_Order_Item_Product ) {
				$text .= "\n" . $item->get_name() . ' × ' . $item->get_quantity() . ' (#' . ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ) . ')';
			}
		}
		return $text;
	}

	public static function flush(): void {
		global $wpdb;
		$jobs = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}jaam_delivery WHERE sent=0 AND tries<5 AND due<=%d ORDER BY due,id LIMIT 3", time() ) );
		$jobs = is_array( $jobs ) ? $jobs : array();
		foreach ( $jobs as $job ) {
			$claimed = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}jaam_delivery SET tries=tries+1,due=%d WHERE id=%d AND sent=0 AND tries=%d AND due<=%d", time() + 120 * ( 2 ** (int) $job->tries ), $job->id, $job->tries, time() ) );
			if ( 1 !== $claimed ) {
				continue;
			}
			$s       = self::settings();
			$kind    = explode( ':', $job->ref )[0];
			$allowed = 'wallet' === $kind
				? ( str_starts_with( $job->ref, 'wallet:anomaly:' ) || ( function_exists( 'jaam_settings' ) && ! empty( jaam_settings( 'wallet' )['bale_notify'] ) ) )
				: ! empty( $s[ $kind ] );
			$text    = $allowed && in_array( $job->recipient, $s['ids'], true ) ? self::message( $job->ref ) : '';
			if ( ! $text ) {
				$wpdb->delete( $wpdb->prefix . 'jaam_delivery', array( 'id' => $job->id ) );
			} elseif ( self::send( $job->recipient, $text ) ) {
				$wpdb->update( $wpdb->prefix . 'jaam_delivery', array( 'sent' => time() ), array( 'id' => $job->id ) );
			}
		}
		$due = $wpdb->get_var( "SELECT MIN(due) FROM {$wpdb->prefix}jaam_delivery WHERE sent=0 AND tries<5" );
		if ( $due && ! wp_next_scheduled( 'jaam_staff_send' ) ) {
			wp_schedule_single_event( max( time() + 2, (int) $due ), 'jaam_staff_send' );
		}
	}
}
