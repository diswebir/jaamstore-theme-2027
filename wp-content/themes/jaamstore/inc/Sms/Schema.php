<?php
declare(strict_types=1);
namespace JaamStore\Sms;

/** Manage database tables, HMAC secret storage, and scheduled maintenance jobs for SMS. */
final class Schema {

	public const SCHEMA_OPTION  = 'jaam_sms_schema';
	public const SCHEMA_VERSION = '1';
	public const SECRET_OPTION  = 'jaam_sms_secret';

	/** Install or verify SMS log, OTP, and audit tables plus cron jobs. */
	public static function install( bool $verify = true ): void {
		global $wpdb;
		$logs  = $wpdb->prefix . 'jaam_sms_logs';
		$otps  = $wpdb->prefix . 'jaam_sms_otps';
		$audit = $wpdb->prefix . 'jaam_sms_audit';

		$missing = false;
		if ( get_option( self::SCHEMA_OPTION ) !== self::SCHEMA_VERSION ) {
			$missing = true;
		} elseif ( $verify ) {
			foreach ( array( $logs, $otps, $audit ) as $table ) {
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
					$missing = true;
					break;
				}
			}
		}

		if ( $missing ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
			$charset = $wpdb->get_charset_collate();
			dbDelta(
				"CREATE TABLE $logs (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					recipient_masked varchar(32) NOT NULL DEFAULT '',
					recipient_hash char(64) NOT NULL DEFAULT '',
					event varchar(48) NOT NULL DEFAULT '',
					channel varchar(16) NOT NULL DEFAULT 'pattern',
					pattern_code varchar(64) NOT NULL DEFAULT '',
					gateway varchar(24) NOT NULL DEFAULT 'ippanel_edge',
					outbox_id varchar(64) NOT NULL DEFAULT '',
					status varchar(16) NOT NULL DEFAULT 'queued',
					status_code varchar(24) NOT NULL DEFAULT '',
					error_message varchar(500) NOT NULL DEFAULT '',
					msg_parts tinyint unsigned NOT NULL DEFAULT 1,
					ref_type varchar(24) NOT NULL DEFAULT '',
					ref_id bigint unsigned NOT NULL DEFAULT 0,
					attempts tinyint unsigned NOT NULL DEFAULT 0,
					scheduled_for bigint unsigned NOT NULL DEFAULT 0,
					created_at bigint unsigned NOT NULL,
					updated_at bigint unsigned NOT NULL,
					PRIMARY KEY  (id),
					KEY status_time (status,created_at),
					KEY event_time (event,created_at),
					KEY outbox_id (outbox_id),
					KEY recipient_time (recipient_hash,created_at)
				) ENGINE=InnoDB $charset;"
			);
			dbDelta(
				"CREATE TABLE $otps (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					phone_hash char(64) NOT NULL,
					ip_hash char(64) NOT NULL,
					code_hash char(64) NOT NULL,
					purpose varchar(16) NOT NULL DEFAULT 'login',
					attempts tinyint unsigned NOT NULL DEFAULT 0,
					expires_at bigint unsigned NOT NULL,
					created_at bigint unsigned NOT NULL,
					consumed_at bigint unsigned NOT NULL DEFAULT 0,
					PRIMARY KEY  (id),
					KEY phone_time (phone_hash,created_at),
					KEY ip_time (ip_hash,created_at),
					KEY expires_at (expires_at)
				) ENGINE=InnoDB $charset;"
			);
			dbDelta(
				"CREATE TABLE $audit (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					actor_id bigint unsigned NOT NULL DEFAULT 0,
					actor_name varchar(120) NOT NULL DEFAULT '',
					action varchar(48) NOT NULL DEFAULT '',
					summary varchar(500) NOT NULL DEFAULT '',
					created_at bigint unsigned NOT NULL,
					PRIMARY KEY  (id),
					KEY created_at (created_at)
				) ENGINE=InnoDB $charset;"
			);
			$all_ok = true;
			foreach ( array( $logs, $otps, $audit ) as $table ) {
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
					$all_ok = false;
					break;
				}
			}
			if ( $all_ok ) {
				update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
			}
		}

		if ( ! wp_next_scheduled( 'jaam_sms_poll_dlr' ) ) {
			wp_schedule_event( time() + 600, 'hourly', 'jaam_sms_poll_dlr' );
		}
		if ( ! wp_next_scheduled( 'jaam_sms_check_credit' ) ) {
			wp_schedule_event( time() + 1200, 'daily', 'jaam_sms_check_credit' );
		}
		if ( ! wp_next_scheduled( 'jaam_sms_cleanup' ) ) {
			wp_schedule_event( time() + 1800, 'daily', 'jaam_sms_cleanup' );
		}
	}

	/** Unschedule SMS cron tasks when switching themes. */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'jaam_sms_poll_dlr' );
		wp_clear_scheduled_hook( 'jaam_sms_check_credit' );
		wp_clear_scheduled_hook( 'jaam_sms_cleanup' );
	}

	/**
	 * Read secrets array (API token, DLR webhook secret, HMAC pepper).
	 *
	 * @return array{api_key:string,dlr_secret:string,hmac_key:string}
	 */
	public static function secrets(): array {
		$raw = get_option( self::SECRET_OPTION, array() );
		$arr = is_array( $raw ) ? $raw : array();
		if ( empty( $arr['hmac_key'] ) || ! is_string( $arr['hmac_key'] ) ) {
			$arr['hmac_key'] = wp_generate_password( 48, true, true );
			if ( empty( $arr['dlr_secret'] ) || ! is_string( $arr['dlr_secret'] ) ) {
				$arr['dlr_secret'] = wp_generate_password( 32, false, false );
			}
			update_option( self::SECRET_OPTION, $arr, false );
		} elseif ( empty( $arr['dlr_secret'] ) || ! is_string( $arr['dlr_secret'] ) ) {
			$arr['dlr_secret'] = wp_generate_password( 32, false, false );
			update_option( self::SECRET_OPTION, $arr, false );
		}
		$env_key = defined( 'JAAM_SMS_API_KEY' ) && is_string( JAAM_SMS_API_KEY ) ? trim( JAAM_SMS_API_KEY ) : '';
		return array(
			'api_key'    => '' !== $env_key ? $env_key : ( isset( $arr['api_key'] ) && is_string( $arr['api_key'] ) ? $arr['api_key'] : '' ),
			'dlr_secret' => $arr['dlr_secret'],
			'hmac_key'   => $arr['hmac_key'],
		);
	}

	/** Persist an updated API key without clearing HMAC or DLR secrets. */
	public static function set_api_key( string $token ): void {
		$current            = self::secrets();
		$current['api_key'] = trim( $token );
		update_option( self::SECRET_OPTION, $current, false );
	}

	/** Regenerate the DLR webhook secret token. */
	public static function rotate_dlr_secret(): string {
		$current               = self::secrets();
		$current['dlr_secret'] = wp_generate_password( 32, false, false );
		update_option( self::SECRET_OPTION, $current, false );
		return $current['dlr_secret'];
	}

	/** Hash sensitive identifiers (OTP, phone, IP) using the dedicated HMAC key. */
	public static function hmac( string $value ): string {
		$key = self::secrets()['hmac_key'];
		return hash_hmac( 'sha256', $value, $key );
	}

	/** Record an admin action inside the SMS audit log. */
	public static function log_audit( string $action, string $summary ): void {
		global $wpdb;
		$user = wp_get_current_user();
		$name = $user->ID > 0 ? ( '' !== $user->display_name ? $user->display_name : $user->user_login ) : 'system';
		$wpdb->insert(
			$wpdb->prefix . 'jaam_sms_audit',
			array(
				'actor_id'   => (int) $user->ID,
				'actor_name' => mb_substr( $name, 0, 120 ),
				'action'     => sanitize_key( $action ),
				'summary'    => mb_substr( $summary, 0, 500 ),
				'created_at' => time(),
			),
			array( '%d', '%s', '%s', '%s', '%d' )
		);
	}

	/** Prune expired OTP records and old delivery/audit logs (90-day retention). */
	public static function cleanup(): void {
		global $wpdb;
		$now        = time();
		$otp_cutoff = $now - DAY_IN_SECONDS;
		$log_cutoff = $now - ( 90 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_sms_otps WHERE expires_at < %d", $otp_cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_sms_logs WHERE created_at < %d", $log_cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}jaam_sms_audit WHERE created_at < %d", $log_cutoff ) );
	}
}
