<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\{Receipts, Schema, Transfers, Wallet};

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** Admin review queue table for card-to-card wallet transfer requests. */
final class TransfersTable extends \WP_List_Table {

	/** Configure WP_List_Table identifiers. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'wallet_transfer',
				'plural'   => 'wallet_transfers',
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
			'id'       => __( 'شناسه', 'jaamstore' ),
			'user'     => __( 'کاربر', 'jaamstore' ),
			'amount'   => __( 'مبلغ', 'jaamstore' ),
			'ref'      => __( 'شماره پیگیری', 'jaamstore' ),
			'receipt'  => __( 'رسید', 'jaamstore' ),
			'paid_at'  => __( 'زمان واریز (شمسی)', 'jaamstore' ),
			'status'   => __( 'وضعیت', 'jaamstore' ),
			'controls' => __( 'عملیات', 'jaamstore' ),
		);
	}

	/**
	 * Render status filter tabs above the table.
	 *
	 * @return array<string,string>
	 */
	protected function get_views(): array {
		global $wpdb;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter tab.
		$current = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$counts  = array(
			'all'       => 0,
			'pending'   => 0,
			'approved'  => 0,
			'rejected'  => 0,
			'cancelled' => 0,
		);
		$rows    = $wpdb->get_results( "SELECT status, COUNT(*) AS cnt FROM {$wpdb->prefix}jaam_wallet_transfers GROUP BY status", ARRAY_A );
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$st = (string) $r['status'];
				if ( isset( $counts[ $st ] ) ) {
					$counts[ $st ]  = (int) $r['cnt'];
					$counts['all'] += (int) $r['cnt'];
				}
			}
		}
		$labels = array(
			'all'       => __( 'همه', 'jaamstore' ),
			'pending'   => __( 'در حال بررسی', 'jaamstore' ),
			'approved'  => __( 'تأییدشده', 'jaamstore' ),
			'rejected'  => __( 'ردشده', 'jaamstore' ),
			'cancelled' => __( 'لغوشده', 'jaamstore' ),
		);
		$views  = array();
		foreach ( $labels as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page'   => 'jaam-wallet-transfers',
					'status' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current"' : '',
				esc_html( $label ),
				esc_html( Normalizer::fa( (string) $counts[ $key ] ) )
			);
		}
		return $views;
	}

	/** Query and paginate transfer requests. */
	public function prepare_items(): void {
		global $wpdb;
		$per_page = 20;
		$page     = max( 1, $this->get_pagenum() );
		$offset   = ( $page - 1 ) * $per_page;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table filters.
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table search.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';

		$where  = array( '1=1' );
		$params = array();
		if ( in_array( $status, array( 'pending', 'approved', 'rejected', 'cancelled' ), true ) ) {
			$where[]  = 't.status = %s';
			$params[] = $status;
		}
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( Normalizer::latin( $search ) ) . '%';
			$where[]  = "(t.reference_no LIKE %s OR u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s OR EXISTS (SELECT 1 FROM {$wpdb->usermeta} um WHERE um.user_id = t.user_id AND um.meta_key = 'billing_phone' AND um.meta_value LIKE %s))";
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}
		$where_sql   = implode( ' AND ', $where );
		$total       = $params
			? (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_transfers t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE {$where_sql}", $params ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic allow-listed predicates with matching params.
			)
			: (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_transfers t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE 1=1" );
		$list_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results(
			$wpdb->prepare( "SELECT t.*, u.display_name, u.user_email FROM {$wpdb->prefix}jaam_wallet_transfers t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE {$where_sql} ORDER BY t.id DESC LIMIT %d OFFSET %d", $list_params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic allow-listed predicates with matching params.
			ARRAY_A
		);
		$this->items = is_array( $rows ) ? $rows : array();

		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Render individual table cells with escaping and duplicate warnings.
	 *
	 * @param array<string,mixed> $item
	 * @param string              $column_name
	 */
	public function column_default( $item, $column_name ): string {
		$id     = (int) ( $item['id'] ?? 0 );
		$status = (string) ( $item['status'] ?? '' );
		if ( 'id' === $column_name ) {
			return '<strong>#TRF-' . esc_html( (string) $id ) . '</strong>';
		}
		if ( 'user' === $column_name ) {
			$uid  = (int) ( $item['user_id'] ?? 0 );
			$name = (string) ( $item['display_name'] ?? '' );
			$link = get_edit_user_link( $uid );
			return '<a href="' . esc_url( $link ) . '">' . esc_html( '' !== $name ? $name : '#' . $uid ) . '</a><br><small>' . esc_html( (string) ( $item['user_email'] ?? '' ) ) . '</small>';
		}
		if ( 'amount' === $column_name ) {
			$out      = '<strong>' . esc_html( Wallet::format_toman( (int) ( $item['amount'] ?? 0 ) ) ) . '</strong>';
			$approved = (int) ( $item['approved_amount'] ?? 0 );
			if ( 'approved' === $status && $approved > 0 && (int) ( $item['amount'] ?? 0 ) !== $approved ) {
				$out .= '<br><small>' . esc_html( __( 'تأییدشده:', 'jaamstore' ) . ' ' . Wallet::format_toman( $approved ) ) . '</small>';
			}
			return $out;
		}
		if ( 'ref' === $column_name ) {
			$ref   = (string) ( $item['reference_no'] ?? '' );
			$sha   = (string) ( $item['receipt_sha256'] ?? '' );
			$flags = Transfers::duplicate_flags( $id, $ref, $sha );
			$out   = '<code dir="ltr">' . esc_html( $ref ) . '</code>';
			if ( '' !== (string) ( $item['sender_card_last4'] ?? '' ) ) {
				$out .= '<br><small>' . esc_html( __( 'کارت مبدأ:', 'jaamstore' ) . ' ••••' . (string) $item['sender_card_last4'] ) . '</small>';
			}
			if ( $flags['ref_dup'] ) {
				$out .= '<br><span class="jaam-wa-dup">' . esc_html__( 'پیگیری تکراری', 'jaamstore' ) . '</span>';
			}
			if ( $flags['receipt_dup'] ) {
				$out .= '<br><span class="jaam-wa-dup">' . esc_html__( 'رسید تکراری', 'jaamstore' ) . '</span>';
			}
			return $out;
		}
		if ( 'receipt' === $column_name ) {
			$url = Receipts::url( $id );
			return '<button type="button" class="jaam-wa-thumb" data-wa-receipt="' . esc_url( $url ) . '"><img src="' . esc_url( $url ) . '" alt="' . esc_attr__( 'رسید', 'jaamstore' ) . '"></button>';
		}
		if ( 'paid_at' === $column_name ) {
			return esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', (int) ( $item['paid_at'] ?? 0 ) ) );
		}
		if ( 'status' === $column_name ) {
			$out = '<span class="jaam-wa-pill is-' . esc_attr( $status ) . '">' . esc_html( Transfers::status_label( $status ) ) . '</span>';
			if ( '' !== (string) ( $item['review_note'] ?? '' ) ) {
				$out .= '<br><small>' . esc_html( (string) $item['review_note'] ) . '</small>';
			}
			return $out;
		}
		if ( 'controls' === $column_name ) {
			if ( 'pending' === $status && current_user_can( Schema::CAP_REVIEW ) ) {
				return sprintf(
					'<button type="button" class="button button-primary button-small" data-wa-approve="%d" data-amount="%d">%s</button> <button type="button" class="button button-small" data-wa-reject="%d">%s</button>',
					$id,
					(int) ( $item['amount'] ?? 0 ),
					esc_html__( 'تأیید', 'jaamstore' ),
					$id,
					esc_html__( 'رد', 'jaamstore' )
				);
			}
			return '—';
		}
		return '';
	}

	/** Render page header, filter tabs, search form, and table. */
	public function render_views_and_form(): void {
		?>
		<div class="wrap jaam-wa-wrap">
			<h1><?php esc_html_e( 'درخواست‌های حواله کارت‌به‌کارت', 'jaamstore' ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code.
			$notice = isset( $_GET['jaam_notice'] ) && is_string( $_GET['jaam_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_notice'] ) ) : '';
			if ( 'approved' === $notice ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'حواله تأیید و مبلغ به کیف پول کاربر واریز شد.', 'jaamstore' ) . '</p></div>';
			} elseif ( 'rejected' === $notice ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'حواله رد شد و قفل ثبت حواله جدید برای کاربر آزاد گردید.', 'jaamstore' ) . '</p></div>';
			} elseif ( 'invalid' === $notice || 'error' === $notice ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'عملیات انجام نشد. ورودی‌ها و دلیل رد را بررسی کنید.', 'jaamstore' ) . '</p></div>';
			}
			$this->views();
			?>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status tab preserved across search.
			$current_status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
			?>
			<form method="get">
				<input type="hidden" name="page" value="jaam-wallet-transfers">
				<input type="hidden" name="status" value="<?php echo esc_attr( $current_status ); ?>">
				<?php $this->search_box( __( 'جستجو (کاربر / موبایل / پیگیری)', 'jaamstore' ), 'jaam-wallet-trf' ); ?>
				<?php $this->display(); ?>
			</form>
		</div>
		<?php
	}
}
