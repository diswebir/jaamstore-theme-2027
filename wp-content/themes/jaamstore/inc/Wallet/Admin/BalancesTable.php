<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\{Schema, Wallet};

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** Admin table displaying user wallet balances, statuses, and quick adjust actions. */
final class BalancesTable extends \WP_List_Table {

	/** Configure table labels. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'wallet_balance',
				'plural'   => 'wallet_balances',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Define table columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		return array(
			'user'       => __( 'کاربر', 'jaamstore' ),
			'email'      => __( 'ایمیل', 'jaamstore' ),
			'balance'    => __( 'موجودی', 'jaamstore' ),
			'status'     => __( 'وضعیت', 'jaamstore' ),
			'updated_at' => __( 'آخرین تغییر (شمسی)', 'jaamstore' ),
			'controls'   => __( 'عملیات', 'jaamstore' ),
		);
	}

	/**
	 * Define sortable columns.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns(): array {
		return array(
			'balance'    => array( 'balance', true ),
			'updated_at' => array( 'updated_at', true ),
		);
	}

	/** Query and paginate wallet balances. */
	public function prepare_items(): void {
		global $wpdb;
		$per_page = 25;
		$page     = max( 1, $this->get_pagenum() );
		$offset   = ( $page - 1 ) * $per_page;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only user search.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only allow-listed sort column.
		$orderby_raw = isset( $_GET['orderby'] ) && is_string( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : 'balance';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only allow-listed sort direction.
		$order_raw = isset( $_GET['order'] ) && is_string( $_GET['order'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['order'] ) ) ) : 'DESC';
		$order_dir = 'ASC' === $order_raw ? 'ASC' : 'DESC';
		$order_col = 'updated_at' === $orderby_raw ? 'updated_at' : 'balance';

		if ( '' !== $search ) {
			$like      = '%' . $wpdb->esc_like( $search ) . '%';
			$total     = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->users} u WHERE u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s",
					$like,
					$like,
					$like
				)
			);
			$order_sql = 'updated_at' === $order_col ? "COALESCE(w.updated_at, 0) {$order_dir}, u.ID DESC" : "COALESCE(w.balance, 0) {$order_dir}, u.ID DESC";
			$rows      = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT u.ID AS user_id, u.display_name, u.user_email, COALESCE(w.balance, 0) AS balance, COALESCE(w.status, 'active') AS status, COALESCE(w.updated_at, 0) AS updated_at FROM {$wpdb->users} u LEFT JOIN {$wpdb->prefix}jaam_wallets w ON w.user_id = u.ID WHERE u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s ORDER BY {$order_sql} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Allow-listed literal ORDER BY expression.
					$like,
					$like,
					$like,
					$per_page,
					$offset
				),
				ARRAY_A
			);
		} else {
			$total     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallets" );
			$order_sql = 'updated_at' === $order_col ? "w.updated_at {$order_dir}, w.balance DESC" : "w.balance {$order_dir}, w.updated_at DESC";
			$rows      = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT w.user_id, w.balance, w.status, w.updated_at, u.display_name, u.user_email FROM {$wpdb->prefix}jaam_wallets w LEFT JOIN {$wpdb->users} u ON u.ID = w.user_id ORDER BY {$order_sql} LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Allow-listed literal ORDER BY expression.
					$per_page,
					$offset
				),
				ARRAY_A
			);
		}
		$this->items           = is_array( $rows ) ? $rows : array();
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Render user balance cells.
	 *
	 * @param array<string,mixed> $item
	 * @param string              $column_name
	 */
	public function column_default( $item, $column_name ): string {
		$uid    = (int) ( $item['user_id'] ?? 0 );
		$name   = (string) ( $item['display_name'] ?? '' );
		$status = (string) ( $item['status'] ?? 'active' );
		if ( 'user' === $column_name ) {
			return '<a href="' . esc_url( get_edit_user_link( $uid ) ) . '"><strong>' . esc_html( '' !== $name ? $name : '#' . $uid ) . '</strong></a>';
		}
		if ( 'email' === $column_name ) {
			return esc_html( (string) ( $item['user_email'] ?? '' ) );
		}
		if ( 'balance' === $column_name ) {
			return '<strong>' . esc_html( Wallet::format_toman( (int) ( $item['balance'] ?? 0 ) ) ) . '</strong>';
		}
		if ( 'status' === $column_name ) {
			return 'frozen' === $status
				? '<span class="jaam-wa-pill is-rejected">' . esc_html__( 'مسدود', 'jaamstore' ) . '</span>'
				: '<span class="jaam-wa-pill is-approved">' . esc_html__( 'فعال', 'jaamstore' ) . '</span>';
		}
		if ( 'updated_at' === $column_name ) {
			$ts = (int) ( $item['updated_at'] ?? 0 );
			return $ts > 0 ? esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', $ts ) ) : '—';
		}
		if ( 'controls' === $column_name ) {
			$links = '<a class="button button-small" href="' . esc_url( admin_url( 'admin.php?page=jaam-wallet-ledger&user_id=' . $uid ) ) . '">' . esc_html__( 'تراکنش‌ها', 'jaamstore' ) . '</a>';
			if ( current_user_can( Schema::CAP_MANAGE ) ) {
				$is_froz = 'frozen' === $status;
				$links  .= ' <button type="button" class="button button-primary button-small" data-wa-adjust="' . $uid . '" data-user-label="' . esc_attr( '' !== $name ? $name : '#' . $uid ) . '">' . esc_html__( 'شارژ / کسر', 'jaamstore' ) . '</button>';
				$links  .= ' <button type="button" class="button button-small" data-wa-profile-freeze data-url="' . esc_url( admin_url( 'admin-post.php' ) ) . '" data-uid="' . $uid . '" data-freeze="' . ( $is_froz ? '0' : '1' ) . '" data-redirect="' . esc_url( admin_url( 'admin.php?page=jaam-wallet-balances' ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'jaam_wallet_freeze' ) ) . '">' . esc_html( $is_froz ? __( 'رفع مسدودی', 'jaamstore' ) : __( 'مسدودسازی', 'jaamstore' ) ) . '</button>';
			}
			return $links;
		}
		return '';
	}
}
