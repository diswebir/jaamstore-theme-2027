<?php
declare(strict_types=1);
namespace JaamStore\Wallet\Admin;

use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\Wallet\{Schema, TopUp, Wallet};

if ( ! class_exists( '\WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

/** Admin review queue table for paid online gateway wallet top-up orders. */
final class TopUpsTable extends \WP_List_Table {

	/** Configure WP_List_Table identifiers. */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'wallet_topup',
				'plural'   => 'wallet_topups',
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
			'id'       => __( 'شناسه سفارش', 'jaamstore' ),
			'user'     => __( 'کاربر', 'jaamstore' ),
			'amount'   => __( 'مبلغ', 'jaamstore' ),
			'gateway'  => __( 'درگاه / کد تراکنش', 'jaamstore' ),
			'paid_at'  => __( 'زمان پرداخت (شمسی)', 'jaamstore' ),
			'status'   => __( 'وضعیت', 'jaamstore' ),
			'controls' => __( 'عملیات', 'jaamstore' ),
		);
	}

	/**
	 * Build WooCommerce meta query for a given review status tab.
	 *
	 * @return array<int|string,mixed>
	 */
	private function meta_query_for_status( string $status ): array {
		$meta = array(
			'relation' => 'AND',
			array(
				'key'   => TopUp::META_FLAG,
				'value' => '1',
			),
		);
		if ( in_array( $status, array( 'pending', 'approved', 'rejected' ), true ) ) {
			$meta[] = array(
				'key'   => TopUp::META_APPROVAL,
				'value' => $status,
			);
		} else {
			$meta[] = array(
				'key'     => TopUp::META_APPROVAL,
				'value'   => array( 'pending', 'approved', 'rejected' ),
				'compare' => 'IN',
			);
		}
		return $meta;
	}

	/** Count top-up orders for a given review tab. */
	private function count_status( string $status ): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$res = wc_get_orders(
			array(
				'created_via' => 'jaam_wallet',
				'return'      => 'ids',
				'limit'       => -1,
				'meta_query'  => $this->meta_query_for_status( $status ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrow wallet top-up review queue.
			)
		);
		return is_array( $res ) ? count( $res ) : 0;
	}

	/**
	 * Render status filter tabs above the table.
	 *
	 * @return array<string,string>
	 */
	protected function get_views(): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter tab.
		$current = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		$labels  = array(
			'all'      => __( 'همه', 'jaamstore' ),
			'pending'  => __( 'در انتظار تأیید', 'jaamstore' ),
			'approved' => __( 'تأییدشده', 'jaamstore' ),
			'rejected' => __( 'ردشده', 'jaamstore' ),
		);
		$views   = array();
		foreach ( $labels as $key => $label ) {
			$url           = add_query_arg(
				array(
					'page'   => 'jaam-wallet-topups',
					'status' => $key,
				),
				admin_url( 'admin.php' )
			);
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( $url ),
				$current === $key ? ' class="current"' : '',
				esc_html( $label ),
				esc_html( Normalizer::fa( (string) $this->count_status( $key ) ) )
			);
		}
		return $views;
	}

	/** Query and paginate online top-up orders using wc_get_orders (HPOS + CPT safe). */
	public function prepare_items(): void {
		$per_page = 20;
		$page     = max( 1, $this->get_pagenum() );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table filters.
		$status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only table search.
		$search = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( $_GET['s'] ) ) ) : '';

		$args   = array(
			'created_via' => 'jaam_wallet',
			'limit'       => $per_page,
			'page'        => $page,
			'paginate'    => true,
			'orderby'     => 'date',
			'order'       => 'DESC',
			'meta_query'  => $this->meta_query_for_status( $status ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Narrow wallet top-up review queue.
		);
		$orders = array();
		$total  = 0;
		$latin  = '' !== $search ? ltrim( Normalizer::latin( $search ), '#' ) : '';
		if ( '' !== $latin && ctype_digit( $latin ) ) {
			$single = function_exists( 'wc_get_order' ) ? wc_get_order( (int) $latin ) : false;
			if ( $single instanceof \WC_Order && TopUp::is_topup_order( $single ) ) {
				$approval = (string) $single->get_meta( TopUp::META_APPROVAL );
				$matches  = in_array( $status, array( 'pending', 'approved', 'rejected' ), true )
					? ( $approval === $status )
					: in_array( $approval, array( 'pending', 'approved', 'rejected' ), true );
				if ( $matches ) {
					$orders = array( $single );
					$total  = 1;
				}
			}
		} else {
			if ( '' !== $search ) {
				$args['search'] = $search;
			}
			$result = function_exists( 'wc_get_orders' ) ? wc_get_orders( $args ) : null;
			if ( is_object( $result ) && isset( $result->orders ) && is_array( $result->orders ) ) {
				$orders = $result->orders;
				$total  = isset( $result->total ) ? (int) $result->total : count( $orders );
			}
		}
		if ( '' !== $search && ! ctype_digit( ltrim( Normalizer::latin( $search ), '#' ) ) && 0 === $total && function_exists( 'wc_get_orders' ) ) {
			// Fallback: match by customer email/name or bank transaction ID.
			$user_ids = get_users(
				array(
					'search'         => '*' . $search . '*',
					'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
					'fields'         => 'ID',
					'number'         => 20,
				)
			);
			if ( $user_ids ) {
				$fallback          = $args;
				$fallback['limit'] = $per_page;
				unset( $fallback['search'] );
				$fallback['customer_id'] = array_map( 'intval', $user_ids );
				$fb_res                  = wc_get_orders( $fallback );
				if ( is_object( $fb_res ) && isset( $fb_res->orders ) && is_array( $fb_res->orders ) ) {
					$orders = $fb_res->orders;
					$total  = isset( $fb_res->total ) ? (int) $fb_res->total : count( $orders );
				}
			}
		}

		$this->items           = $orders;
		$this->_column_headers = array( $this->get_columns(), array(), array() );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Render individual table cells with proper escaping.
	 *
	 * @param mixed  $item
	 * @param string $column_name
	 */
	public function column_default( $item, $column_name ): string {
		if ( ! ( $item instanceof \WC_Order ) ) {
			return '';
		}
		$id         = $item->get_id();
		$approval   = (string) $item->get_meta( TopUp::META_APPROVAL );
		$wc_toman   = Wallet::toman_from_wc( (float) $item->get_total(), $item->get_currency() );
		$meta_toman = (int) $item->get_meta( TopUp::META_TOMAN );
		$toman      = $meta_toman > 0 ? min( $meta_toman, $wc_toman ) : $wc_toman;

		if ( 'id' === $column_name ) {
			return '<a href="' . esc_url( $item->get_edit_order_url() ) . '"><strong>#' . esc_html( (string) $id ) . '</strong></a>';
		}
		if ( 'user' === $column_name ) {
			$uid  = $item->get_customer_id();
			$user = get_userdata( $uid );
			$name = $user instanceof \WP_User ? $user->display_name : '#' . $uid;
			$mail = $user instanceof \WP_User ? $user->user_email : '';
			return '<a href="' . esc_url( get_edit_user_link( $uid ) ) . '">' . esc_html( $name ) . '</a><br><small>' . esc_html( $mail ) . '</small>';
		}
		if ( 'amount' === $column_name ) {
			$out = '<strong>' . esc_html( Wallet::format_toman( $toman ) ) . '</strong>';
			if ( $meta_toman > 0 && $meta_toman !== $wc_toman ) {
				$out .= '<br><span class="jaam-wa-dup">' . esc_html__( 'مغایرت مبلغ', 'jaamstore' ) . '</span>';
			}
			return $out;
		}
		if ( 'gateway' === $column_name ) {
			$gw    = (string) $item->get_payment_method_title();
			$tx_id = (string) $item->get_transaction_id();
			$out   = esc_html( '' !== $gw ? $gw : __( 'درگاه آنلاین', 'jaamstore' ) );
			if ( '' !== $tx_id ) {
				$out .= '<br><code dir="ltr">' . esc_html( $tx_id ) . '</code>';
			}
			return $out;
		}
		if ( 'paid_at' === $column_name ) {
			$paid_ts = (int) $item->get_meta( TopUp::META_PAID_AT );
			if ( $paid_ts <= 0 ) {
				$dt      = $item->get_date_paid() ?? $item->get_date_created();
				$paid_ts = $dt instanceof \WC_DateTime ? $dt->getTimestamp() : 0;
			}
			return $paid_ts > 0 ? esc_html( PersianDate::format_timestamp( 'Y/m/d H:i', $paid_ts ) ) : '—';
		}
		if ( 'status' === $column_name ) {
			$out  = '<span class="jaam-wa-pill is-' . esc_attr( $approval ) . '">' . esc_html( TopUp::status_label( $approval ) ) . '</span>';
			$note = (string) $item->get_meta( TopUp::META_REVIEW_NOTE );
			if ( '' !== $note ) {
				$out .= '<br><small>' . esc_html( $note ) . '</small>';
			}
			return $out;
		}
		if ( 'controls' === $column_name ) {
			if ( 'pending' === $approval && current_user_can( Schema::CAP_REVIEW ) ) {
				return sprintf(
					'<button type="button" class="button button-primary button-small" data-wa-topup-approve="%d" data-amount-label="%s">%s</button> <button type="button" class="button button-small" data-wa-topup-reject="%d">%s</button>',
					$id,
					esc_attr( Wallet::format_toman( $toman ) ),
					esc_html__( 'تأیید و شارژ', 'jaamstore' ),
					$id,
					esc_html__( 'رد', 'jaamstore' )
				);
			}
			return '—';
		}
		return '';
	}

	/** Render page header, status notices, filter tabs, search box, and table. */
	public function render_views_and_form(): void {
		?>
		<div class="wrap jaam-wa-wrap">
			<h1><?php esc_html_e( 'شارژهای آنلاین کیف پول (در انتظار تأیید مدیر)', 'jaamstore' ); ?></h1>
			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice code.
			$notice = isset( $_GET['jaam_notice'] ) && is_string( $_GET['jaam_notice'] ) ? sanitize_key( wp_unslash( $_GET['jaam_notice'] ) ) : '';
			if ( 'topup_approved' === $notice ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'شارژ آنلاین تأیید و مبلغ به کیف پول کاربر واریز شد.', 'jaamstore' ) . '</p></div>';
			} elseif ( 'topup_rejected' === $notice ) {
				echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'درخواست شارژ آنلاین رد شد و مبلغی به کیف پول واریز نگردید.', 'jaamstore' ) . '</p></div>';
			} elseif ( 'invalid' === $notice || 'error' === $notice ) {
				echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'عملیات انجام نشد. وضعیت سفارش و دلیل رد را بررسی کنید.', 'jaamstore' ) . '</p></div>';
			}
			$this->views();
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status tab preserved across search.
			$current_status = isset( $_GET['status'] ) && is_string( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
			?>
			<form method="get">
				<input type="hidden" name="page" value="jaam-wallet-topups">
				<input type="hidden" name="status" value="<?php echo esc_attr( $current_status ); ?>">
				<?php $this->search_box( __( 'جستجو (شماره سفارش / کاربر / ایمیل)', 'jaamstore' ), 'jaam-wallet-topup' ); ?>
				<?php $this->display(); ?>
			</form>
		</div>
		<?php
	}
}
