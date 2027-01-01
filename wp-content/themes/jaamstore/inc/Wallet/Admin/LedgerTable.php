<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\{Ledger, Wallet};

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** Admin table displaying immutable wallet ledger entries. */
final class LedgerTable extends \WP_List_Table {

	/** Configure table labels. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'wallet_tx',
				'plural'   => 'wallet_txs',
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
			'id'            => __( 'شناسه', 'jaamstore' ),
			'user'          => __( 'کاربر', 'jaamstore' ),
			'kind'          => __( 'نوع', 'jaamstore' ),
			'amount'        => __( 'مبلغ', 'jaamstore' ),
			'balance_after' => __( 'مانده پس از تراکنش', 'jaamstore' ),
			'note'          => __( 'توضیح', 'jaamstore' ),
			'created_at'    => __( 'تاریخ (شمسی)', 'jaamstore' ),
		);
	}

	/**
	 * Read sanitized ledger filters from query string (shared with CSV export).
	 *
	 * @return array{kind:string,user_id:int,from:string,to:string}
	 */
	public static function read_filters(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$kind = isset( $_GET['kind'] ) && is_string( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$uid = isset( $_GET['user_id'] ) ? absint( wp_unslash( $_GET['user_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$from = isset( $_GET['from'] ) && is_string( $_GET['from'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['from'] ) ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filters.
		$to = isset( $_GET['to'] ) && is_string( $_GET['to'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['to'] ) ) ) : '';
		return array(
			'kind'    => in_array( $kind, Ledger::KINDS, true ) ? $kind : '',
			'user_id' => $uid,
			'from'    => $from,
			'to'      => $to,
		);
	}

	/**
	 * Return active filter parameters for building CSV export links.
	 *
	 * @return array<string,string|int>
	 */
	public function active_filters(): array {
		$f   = self::read_filters();
		$out = array();
		if ( '' !== $f['kind'] ) {
			$out['kind'] = $f['kind'];
		}
		if ( $f['user_id'] > 0 ) {
			$out['user_id'] = $f['user_id'];
		}
		if ( '' !== $f['from'] ) {
			$out['from'] = $f['from'];
		}
		if ( '' !== $f['to'] ) {
			$out['to'] = $f['to'];
		}
		return $out;
	}

	/**
	 * Build allow-listed WHERE clause and bound params from sanitized ledger filters.
	 *
	 * @param array{kind:string,user_id:int,from:string,to:string} $filters
	 * @return array{sql:string,params:list<int|string>}
	 */
	public static function build_where( array $filters ): array {
		$where  = array( '1=1' );
		$params = array();
		if ( '' !== $filters['kind'] && in_array( $filters['kind'], Ledger::KINDS, true ) ) {
			$where[]  = 't.kind = %s';
			$params[] = $filters['kind'];
		}
		if ( $filters['user_id'] > 0 ) {
			$where[]  = 't.user_id = %d';
			$params[] = $filters['user_id'];
		}
		$tz = wp_timezone();
		if ( '' !== $filters['from'] ) {
			$greg = PersianDate::parse_jalali_to_gregorian( $filters['from'] );
			$dt   = '' !== $greg ? \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $greg . ' 00:00:00', $tz ) : false;
			if ( $dt instanceof \DateTimeImmutable ) {
				$where[]  = 't.created_at >= %d';
				$params[] = $dt->getTimestamp();
			} else {
				$where[] = '1=0';
			}
		}
		if ( '' !== $filters['to'] ) {
			$greg = PersianDate::parse_jalali_to_gregorian( $filters['to'] );
			$dt   = '' !== $greg ? \DateTimeImmutable::createFromFormat( 'Y-m-d H:i:s', $greg . ' 23:59:59', $tz ) : false;
			if ( $dt instanceof \DateTimeImmutable ) {
				$where[]  = 't.created_at <= %d';
				$params[] = $dt->getTimestamp();
			} else {
				$where[] = '1=0';
			}
		}
		return array(
			'sql'    => implode( ' AND ', $where ),
			'params' => $params,
		);
	}

	/** Filter dropdowns for transaction kind, user ID, and Jalali date range. */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		$f = self::read_filters();
		?>
		<div class="alignleft actions">
			<select name="kind">
				<option value=""><?php esc_html_e( 'همه انواع تراکنش', 'jaamstore' ); ?></option>
				<?php foreach ( Ledger::KINDS as $k ) : ?>
					<option value="<?php echo esc_attr( $k ); ?>"<?php selected( $f['kind'], $k ); ?>><?php echo esc_html( Ledger::kind_label( $k ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<input type="number" name="user_id" min="0" placeholder="<?php esc_attr_e( 'شناسه کاربر', 'jaamstore' ); ?>" value="<?php echo $f['user_id'] > 0 ? (int) $f['user_id'] : ''; ?>" style="width:110px">
			<input type="text" name="from" dir="ltr" placeholder="از: 1405/01/01" value="<?php echo esc_attr( $f['from'] ); ?>" style="width:125px">
			<input type="text" name="to" dir="ltr" placeholder="تا: 1405/12/29" value="<?php echo esc_attr( $f['to'] ); ?>" style="width:125px">
			<?php submit_button( __( 'فیلتر', 'jaamstore' ), 'button', 'filter_action', false ); ?>
		</div>
		<?php
	}

	/** Query and paginate ledger rows. */
	public function prepare_items(): void {
		global $wpdb;
		$per_page = 25;
		$page     = max( 1, $this->get_pagenum() );
		$offset   = ( $page - 1 ) * $per_page;
		$built    = self::build_where( self::read_filters() );
		$where    = $built['sql'];
		$params   = $built['params'];

		$total       = $params
			? (int) $wpdb->get_var(
				$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_tx t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE {$where}", $params ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic allow-listed predicates with matching params.
			)
			: (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}jaam_wallet_tx t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE 1=1" );
		$rows_params = array_merge( $params, array( $per_page, $offset ) );
		$rows        = $wpdb->get_results(
			$wpdb->prepare( "SELECT t.*, u.display_name, u.user_email FROM {$wpdb->prefix}jaam_wallet_tx t LEFT JOIN {$wpdb->users} u ON u.ID = t.user_id WHERE {$where} ORDER BY t.id DESC LIMIT %d OFFSET %d", $rows_params ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Dynamic allow-listed predicates with matching params.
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
	 * Render ledger table cells.
	 *
	 * @param array<string,mixed> $item
	 * @param string              $column_name
	 */
	public function column_default( $item, $column_name ): string {
		$dir = (string) ( $item['direction'] ?? '' );
		if ( 'id' === $column_name ) {
			return '#' . esc_html( (string) (int) ( $item['id'] ?? 0 ) );
		}
		if ( 'user' === $column_name ) {
			$uid  = (int) ( $item['user_id'] ?? 0 );
			$name = (string) ( $item['display_name'] ?? '' );
			return '<a href="' . esc_url( get_edit_user_link( $uid ) ) . '">' . esc_html( '' !== $name ? $name : '#' . $uid ) . '</a>';
		}
		if ( 'kind' === $column_name ) {
			return esc_html( Ledger::kind_label( (string) ( $item['kind'] ?? '' ) ) );
		}
		if ( 'amount' === $column_name ) {
			return '<strong class="' . ( 'credit' === $dir ? 'is-credit' : 'is-debit' ) . '">' . esc_html( ( 'credit' === $dir ? '+' : '−' ) . Wallet::format_toman( (int) ( $item['amount'] ?? 0 ) ) ) . '</strong>';
		}
		if ( 'balance_after' === $column_name ) {
			return esc_html( Wallet::format_toman( (int) ( $item['balance_after'] ?? 0 ) ) );
		}
		if ( 'note' === $column_name ) {
			return esc_html( (string) ( $item['note'] ?? '' ) );
		}
		if ( 'created_at' === $column_name ) {
			return esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', (int) ( $item['created_at'] ?? 0 ) ) );
		}
		return '';
	}
}
