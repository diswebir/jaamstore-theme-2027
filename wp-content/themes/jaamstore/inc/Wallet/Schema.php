<?php
declare(strict_types=1);
namespace JaamStore\Wallet;

/** Manage database tables, capabilities, private storage, and cron jobs for the wallet subsystem. */
final class Schema {

	public const SCHEMA_OPTION  = 'jaam_wallet_schema';
	public const SCHEMA_VERSION = '1';
	public const REWRITE_OPTION = 'jaam_wallet_rewrite';
	public const SECRET_OPTION  = 'jaam_wallet_secret';
	public const ALERTS_OPTION  = 'jaam_wallet_integrity_alerts';

	public const CAP_VIEW   = 'jaam_wallet_view';
	public const CAP_REVIEW = 'jaam_wallet_review';
	public const CAP_MANAGE = 'jaam_wallet_manage';

	/**
	 * Install or verify wallet database tables, capabilities, receipt storage, and scheduled jobs.
	 */
	public static function install( bool $verify = true ): void {
		global $wpdb;
		$wallets   = $wpdb->prefix . 'jaam_wallets';
		$tx        = $wpdb->prefix . 'jaam_wallet_tx';
		$transfers = $wpdb->prefix . 'jaam_wallet_transfers';
		$missing   = false;
		if ( get_option( self::SCHEMA_OPTION ) !== self::SCHEMA_VERSION ) {
			$missing = true;
		} elseif ( $verify ) {
			foreach ( array( $wallets, $tx, $transfers ) as $table ) {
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
				"CREATE TABLE $wallets (
					user_id bigint unsigned NOT NULL,
					balance bigint unsigned NOT NULL DEFAULT 0,
					status varchar(10) NOT NULL DEFAULT 'active',
					last_hash char(64) NOT NULL DEFAULT '',
					updated_at bigint unsigned NOT NULL,
					PRIMARY KEY  (user_id)
				) ENGINE=InnoDB $charset;"
			);
			dbDelta(
				"CREATE TABLE $tx (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					user_id bigint unsigned NOT NULL,
					direction varchar(6) NOT NULL,
					amount bigint unsigned NOT NULL,
					balance_after bigint unsigned NOT NULL,
					kind varchar(24) NOT NULL,
					ref_type varchar(16) NOT NULL DEFAULT '',
					ref_id bigint unsigned NOT NULL DEFAULT 0,
					idem_key varchar(100) NOT NULL,
					note varchar(500) NOT NULL DEFAULT '',
					actor_id bigint unsigned NOT NULL DEFAULT 0,
					ip varchar(45) NOT NULL DEFAULT '',
					created_at bigint unsigned NOT NULL,
					hash char(64) NOT NULL,
					PRIMARY KEY  (id),
					UNIQUE KEY idem_key (idem_key),
					KEY user_tx (user_id,id),
					KEY kind_time (kind,created_at)
				) ENGINE=InnoDB $charset;"
			);
			dbDelta(
				"CREATE TABLE $transfers (
					id bigint unsigned NOT NULL AUTO_INCREMENT,
					user_id bigint unsigned NOT NULL,
					amount bigint unsigned NOT NULL,
					approved_amount bigint unsigned NOT NULL DEFAULT 0,
					dest_snapshot varchar(500) NOT NULL,
					sender_card_last4 char(4) NOT NULL DEFAULT '',
					reference_no varchar(40) NOT NULL,
					paid_at bigint unsigned NOT NULL,
					receipt_file varchar(190) NOT NULL,
					receipt_sha256 char(64) NOT NULL,
					status varchar(12) NOT NULL DEFAULT 'pending',
					pending_lock bigint unsigned NULL,
					reviewer_id bigint unsigned NOT NULL DEFAULT 0,
					review_note varchar(500) NOT NULL DEFAULT '',
					reviewed_at bigint unsigned NOT NULL DEFAULT 0,
					tx_id bigint unsigned NOT NULL DEFAULT 0,
					created_at bigint unsigned NOT NULL,
					PRIMARY KEY  (id),
					UNIQUE KEY pending_lock (pending_lock),
					KEY status_time (status,created_at),
					KEY user_time (user_id,created_at),
					KEY reference_no (reference_no),
					KEY receipt_sha256 (receipt_sha256)
				) ENGINE=InnoDB $charset;"
			);
			$all_ok = true;
			foreach ( array( $wallets, $tx, $transfers ) as $table ) {
				if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
					$all_ok = false;
					break;
				}
			}
			if ( $all_ok ) {
				update_option( self::SCHEMA_OPTION, self::SCHEMA_VERSION );
			}
		}
		self::grant_caps();
		Receipts::ensure_dir();
		if ( ! wp_next_scheduled( 'jaam_wallet_reconcile' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'jaam_wallet_reconcile' );
		}
		if ( ! wp_next_scheduled( 'jaam_wallet_cleanup' ) ) {
			wp_schedule_event( time() + 1800, 'hourly', 'jaam_wallet_cleanup' );
		}
	}

	/** Grant wallet capabilities idempotently to administrator and shop_manager roles. */
	public static function grant_caps(): void {
		$admin = get_role( 'administrator' );
		if ( $admin instanceof \WP_Role ) {
			foreach ( array( self::CAP_VIEW, self::CAP_REVIEW, self::CAP_MANAGE ) as $cap ) {
				if ( ! $admin->has_cap( $cap ) ) {
					$admin->add_cap( $cap );
				}
			}
		}
		$manager = get_role( 'shop_manager' );
		if ( $manager instanceof \WP_Role ) {
			foreach ( array( self::CAP_VIEW, self::CAP_REVIEW ) as $cap ) {
				if ( ! $manager->has_cap( $cap ) ) {
					$manager->add_cap( $cap );
				}
			}
		}
	}

	/** Clear scheduled wallet cron jobs when switching away from the theme. */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( 'jaam_wallet_reconcile' );
		wp_clear_scheduled_hook( 'jaam_wallet_cleanup' );
	}
}
