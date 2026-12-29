<?php
declare(strict_types=1);
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
use JaamStore\Wallet\{Rest, Wallet};

$history = is_array( $args['history'] ?? null ) ? $args['history'] : array();
$items   = is_array( $args['items'] ?? null ) ? $args['items'] : array();
$total   = (int) ( $history['total'] ?? count( $items ) );
$page    = (int) ( $history['page'] ?? 1 );
$pages   = (int) ( $history['pages'] ?? 1 );
?>
<div class="jw-panel" role="tabpanel" id="jw-pane-history" aria-labelledby="jw-tab-history" data-jw-pane="history" hidden>
	<div class="jw-panel-head">
		<h2>
			<?php echo wp_kses( Icons::get( 'clock3', 17 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'تاریخچه کامل تراکنش‌ها', 'jaamstore' ); ?>
		</h2>
		<span class="jw-hint tnum" data-jw-history-count><?php echo esc_html( Normalizer::fa( (string) $total ) . ' ' . __( 'تراکنش', 'jaamstore' ) ); ?></span>
	</div>

	<div class="jw-filters" role="group" aria-label="<?php esc_attr_e( 'فیلتر نوع تراکنش', 'jaamstore' ); ?>" data-jw-filters>
		<?php
		foreach (
			array(
				'all'    => __( 'همه', 'jaamstore' ),
				'topup'  => __( 'واریز و شارژ', 'jaamstore' ),
				'order'  => __( 'پرداخت سفارش', 'jaamstore' ),
				'refund' => __( 'بازگشت وجه', 'jaamstore' ),
				'admin'  => __( 'تنظیم ادمین', 'jaamstore' ),
			) as $fkey => $flabel
		) :
			?>
			<button class="jw-f-pill" type="button" data-jw-filter="<?php echo esc_attr( $fkey ); ?>" aria-pressed="<?php echo 'all' === $fkey ? 'true' : 'false'; ?>"><?php echo esc_html( $flabel ); ?></button>
		<?php endforeach; ?>
	</div>

	<div class="jw-tx-list" data-jw-history-list>
		<?php if ( $items ) : ?>
			<?php
			foreach ( $items as $raw_tx ) :
				$tx        = Rest::present_tx( $raw_tx );
				$is_credit = 'credit' === $tx['direction'];
				?>
				<div class="jw-tx-row">
					<div class="jw-tx-ico <?php echo $is_credit ? 'is-credit' : 'is-debit'; ?>" aria-hidden="true">
						<?php echo wp_kses( Icons::get( $is_credit ? 'plus' : 'minus', 16 ), Icons::allowed() ); ?>
					</div>
					<div class="jw-tx-title">
						<strong><?php echo esc_html( '' !== $tx['note'] ? $tx['note'] : $tx['kind_label'] ); ?></strong>
						<small>
							<span class="jw-tx-tag"><?php echo esc_html( $tx['kind_label'] ); ?></span>
							<?php if ( '' !== $tx['order_url'] ) : ?>
								<a class="jw-order-link tnum" href="<?php echo esc_url( $tx['order_url'] ); ?>"><?php echo esc_html( __( 'سفارش #', 'jaamstore' ) . Normalizer::fa( (string) $tx['ref_id'] ) ); ?></a>
							<?php endif; ?>
						</small>
					</div>
					<div class="jw-tx-date tnum"><?php echo esc_html( $tx['created_jalali'] ); ?></div>
					<div class="jw-tx-after tnum"><?php esc_html_e( 'مانده:', 'jaamstore' ); ?> <b><?php echo esc_html( Normalizer::fa( number_format( $tx['balance_after'], 0, '', '٬' ) ) ); ?></b></div>
					<div class="jw-tx-amount <?php echo $is_credit ? 'is-credit' : 'is-debit'; ?> tnum"><?php echo esc_html( ( $is_credit ? '+' : '−' ) . Wallet::format_toman( $tx['amount'] ) ); ?></div>
				</div>
			<?php endforeach; ?>
		<?php else : ?>
			<p class="jw-empty"><?php esc_html_e( 'تراکنشی یافت نشد.', 'jaamstore' ); ?></p>
		<?php endif; ?>
	</div>

	<div class="jw-pager" data-jw-pager data-page="<?php echo (int) $page; ?>" data-pages="<?php echo (int) $pages; ?>"<?php echo $pages <= 1 ? ' hidden' : ''; ?>>
		<button type="button" class="jw-btn jw-btn-light" data-jw-page-prev<?php echo $page <= 1 ? ' disabled' : ''; ?>><?php esc_html_e( 'قبلی', 'jaamstore' ); ?></button>
		<span class="tnum" data-jw-page-info><?php echo esc_html( Normalizer::fa( $page . ' از ' . $pages ) ); ?></span>
		<button type="button" class="jw-btn jw-btn-light" data-jw-page-next<?php echo $page >= $pages ? ' disabled' : ''; ?>><?php esc_html_e( 'بعدی', 'jaamstore' ); ?></button>
	</div>
</div>
