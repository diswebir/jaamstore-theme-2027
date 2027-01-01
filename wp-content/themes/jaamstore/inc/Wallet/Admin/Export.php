<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Commerce\PersianDate;
use JaamStore\Staff\Audit;
use JaamStore\Wallet\{Ledger, Schema};

/** Stream CSV exports of the wallet ledger with formula-injection neutralization and Jalali dates. */
final class Export {

	/** Register the admin-post CSV export endpoint. */
	public static function register(): void {
		add_action( 'admin_post_jaam_wallet_export_csv', array( self::class, 'stream' ) );
	}

	/**
	 * Build nonce-signed CSV download URL preserving active ledger filters.
	 *
	 * @param array<string,string|int> $filters
	 */
	public static function url( array $filters = array() ): string {
		$args = array_merge(
			array(
				'action'   => 'jaam_wallet_export_csv',
				'_wpnonce' => wp_create_nonce( 'jaam_wallet_export_csv' ),
			),
			$filters
		);
		return add_query_arg( $args, admin_url( 'admin-post.php' ) );
	}

	/** Prefix cells starting with spreadsheet formula characters to block CSV injection. */
	public static function safe_cell( string $value ): string {
		if ( '' !== $value && ( 1 === preg_match( '/^[\s\x00-\x1f]*[=+\-@]/', $value ) || in_array( $value[0], array( "\t", "\r", "\n" ), true ) ) ) {
			return "'" . $value;
		}
		return $value;
	}

	/** Output UTF-8 BOM CSV stream of up to 10,000 filtered ledger rows. */
	public static function stream(): void {
		if ( ! current_user_can( Schema::CAP_MANAGE ) ) {
			wp_die( esc_html__( 'دسترسی مجاز نیست.', 'jaamstore' ), 403 );
		}
		check_admin_referer( 'jaam_wallet_export_csv' );
		global $wpdb;
		$filters = LedgerTable::read_filters();
		$built   = LedgerTable::build_where( $filters );
		$where   = $built['sql'];
		$params  = array_merge( $built['params'], array( 10000 ) );
		$rows    = $wpdb->get_results(
			$wpdb->prepare( "SELECT t.id, t.user_id, t.direction, t.amount, t.balance_after, t.kind, t.ref_type, t.ref_id, t.idem_key, t.note, t.actor_id, t.created_at FROM {$wpdb->prefix}jaam_wallet_tx t WHERE {$where} ORDER BY t.id DESC LIMIT %d", $params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic allow-listed predicates with matching params.
			ARRAY_A
		);
		$rows    = is_array( $rows ) ? $rows : array();
		Audit::log(
			'خروجی CSV دفتر تراکنش‌های کیف پول',
			'wallet',
			0,
			count( $rows ) . ' ردیف | فیلتر: ' . (string) wp_json_encode( $filters, JSON_UNESCAPED_UNICODE )
		);
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="jaamstore-wallet-ledger-' . gmdate( 'Ymd-His' ) . '.csv"' );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming directly to php://output.
		$out = fopen( 'php://output', 'wb' );
		if ( false === $out ) {
			exit;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- UTF-8 BOM for Persian Excel support.
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv(
			$out,
			array( 'ID', 'User ID', 'Direction', 'Amount (Toman)', 'Balance After', 'Kind', 'Ref Type', 'Ref ID', 'Idem Key', 'Note', 'Actor ID', 'Date (Jalali)' ),
			',',
			'"',
			''
		);
		foreach ( $rows as $row ) {
			fputcsv(
				$out,
				array(
					(int) $row['id'],
					(int) $row['user_id'],
					self::safe_cell( (string) $row['direction'] ),
					(int) $row['amount'],
					(int) $row['balance_after'],
					self::safe_cell( Ledger::kind_label( (string) $row['kind'] ) ),
					self::safe_cell( (string) $row['ref_type'] ),
					(int) $row['ref_id'],
					self::safe_cell( (string) $row['idem_key'] ),
					self::safe_cell( (string) $row['note'] ),
					(int) $row['actor_id'],
					self::safe_cell( PersianDate::format_timestamp( 'Y/m/d H:i', (int) $row['created_at'], false ) ),
				),
				',',
				'"',
				''
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing output stream.
		fclose( $out );
		exit;
	}
}
