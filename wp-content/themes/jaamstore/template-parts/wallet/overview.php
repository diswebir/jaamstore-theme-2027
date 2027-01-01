<?php
declare(strict_types=1);
use JaamStore\Catalog\Normalizer;
use JaamStore\Commerce\PersianDate;
use JaamStore\UI\Icons;
use JaamStore\Wallet\{Ledger, Rest, Transfers, Wallet};

$wallet         = is_array( $args['wallet'] ?? null ) ? $args['wallet'] : array();
$stats          = is_array( $args['stats'] ?? null ) ? $args['stats'] : array();
$pending        = is_array( $args['pending'] ?? null ) ? $args['pending'] : null;
$pending_topups = is_array( $args['pending_topups'] ?? null ) ? $args['pending_topups'] : array();
$history        = is_array( $args['history'] ?? null ) ? $args['history'] : array();
$items          = is_array( $history['items'] ?? null ) ? $history['items'] : array();

$balance        = (int) ( $wallet['balance'] ?? 0 );
$is_frozen      = 'frozen' === (string) ( $wallet['status'] ?? 'active' );
$online_enabled = Wallet::online_topup_enabled();
$trf_enabled    = Wallet::transfer_enabled();
$pending_data   = null !== $pending ? Transfers::present( $pending ) : null;
$config         = array(
	'minTopup'        => Wallet::min_topup(),
	'maxTopup'        => Wallet::max_topup(),
	'dailyLimit'      => Wallet::daily_limit(),
	'maxReceiptMb'    => Wallet::max_receipt_mb(),
	'onlineEnabled'   => $online_enabled,
	'transferEnabled' => $trf_enabled,
	'hasPending'      => null !== $pending_data,
);
?>
<div class="jw-wrap" data-jaam-wallet data-config="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
	<!-- Design A: Executive Charcoal Bank Card -->
	<section class="jw-hero" aria-label="<?php esc_attr_e( 'کیف پول جم استور', 'jaamstore' ); ?>">
		<svg class="jw-hero-pattern" viewBox="0 0 240 240" fill="none" stroke="#ffda20" stroke-width="1" aria-hidden="true">
			<circle cx="120" cy="120" r="40"></circle>
			<circle cx="120" cy="120" r="65"></circle>
			<circle cx="120" cy="120" r="90"></circle>
			<circle cx="120" cy="120" r="115"></circle>
			<path d="M0 120h240M120 0v240M35 35l170 170M205 35L35 205"></path>
		</svg>
		<div class="jw-hero-top">
			<div>
				<div class="jw-chip-row">
					<span class="jw-chip" aria-hidden="true"><?php echo wp_kses( Icons::get( 'wallet-cards', 17 ), Icons::allowed() ); ?></span>
					<span class="jw-hero-label"><?php esc_html_e( 'کیف پول جم استور', 'jaamstore' ); ?></span>
				</div>
				<div class="jw-bal-wrap">
					<strong class="jw-bal tnum" data-jw-balance><?php echo esc_html( Normalizer::fa( number_format( $balance, 0, '', '٬' ) ) ); ?></strong>
					<span class="jw-unit"><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
				</div>
				<div class="jw-hero-sub tnum">
					<span><?php echo esc_html( __( 'کل شارژ:', 'jaamstore' ) . ' ' . Wallet::format_toman( (int) ( $stats['total_credit'] ?? 0 ) ) ); ?></span>
					<span><?php echo esc_html( __( 'مجموع پرداخت:', 'jaamstore' ) . ' ' . Wallet::format_toman( (int) ( $stats['total_debit'] ?? 0 ) ) ); ?></span>
				</div>
			</div>
			<span class="jw-status<?php echo $is_frozen ? ' is-frozen' : ''; ?>">
				<?php echo $is_frozen ? esc_html__( 'مسدود', 'jaamstore' ) : esc_html__( 'فعال و امن', 'jaamstore' ); ?>
			</span>
		</div>
		<div class="jw-hero-bottom">
			<div class="jw-hero-actions">
				<?php if ( $online_enabled && ! $is_frozen ) : ?>
					<button class="jw-btn jw-btn-yellow" type="button" data-jw-go="topup">
						<?php echo wp_kses( Icons::get( 'plus', 16 ), Icons::allowed() ); ?>
						<?php esc_html_e( 'شارژ آنلاین با درگاه', 'jaamstore' ); ?>
					</button>
				<?php endif; ?>
				<?php if ( ( $trf_enabled || null !== $pending_data ) && ! $is_frozen ) : ?>
					<button class="jw-btn jw-btn-ghost" type="button" data-jw-go="transfer">
						<?php echo wp_kses( Icons::get( 'wallet-cards', 16 ), Icons::allowed() ); ?>
						<?php esc_html_e( 'شارژ با حواله کارت‌به‌کارت', 'jaamstore' ); ?>
					</button>
				<?php endif; ?>
			</div>
			<span class="jw-hero-meta">
				<?php echo wp_kses( Icons::get( 'shield-check', 14 ), Icons::allowed() ); ?>
				<?php esc_html_e( 'دفتر کل ضدتکرار و رمزنگاری‌شده', 'jaamstore' ); ?>
			</span>
		</div>
	</section>

	<?php if ( $is_frozen ) : ?>
		<div class="jw-frozen-banner" role="alert">
			<?php echo wp_kses( Icons::get( 'info', 18 ), Icons::allowed() ); ?>
			<span><?php esc_html_e( 'کیف پول شما در حال حاضر مسدود است و امکان شارژ یا پرداخت با آن وجود ندارد. لطفاً با پشتیبانی تماس بگیرید.', 'jaamstore' ); ?></span>
		</div>
	<?php endif; ?>

	<?php if ( $pending_topups ) : ?>
		<div class="jw-pending-banner" role="status">
			<div class="jw-pending-banner-main">
				<?php echo wp_kses( Icons::get( 'clock3', 18 ), Icons::allowed() ); ?>
				<div>
					<strong>
						<?php
						/* translators: %s: pending online top-up count */
						printf( esc_html__( '%s شارژ آنلاین در انتظار تأیید مدیر دارید:', 'jaamstore' ), esc_html( Normalizer::fa( (string) count( $pending_topups ) ) ) );
						?>
					</strong>
					<span class="tnum">
						<?php
						$first_topup = $pending_topups[0];
						echo esc_html( (string) ( $first_topup['amount_formatted'] ?? '' ) . ' • ' . __( 'سفارش #', 'jaamstore' ) . Normalizer::fa( (string) ( $first_topup['id'] ?? '' ) ) );
						?>
					</span>
				</div>
			</div>
			<button class="jw-pending-link" type="button" data-jw-go="topup"><?php esc_html_e( 'مشاهده جزئیات', 'jaamstore' ); ?></button>
		</div>
	<?php endif; ?>

	<div class="jw-pending-banner" data-jw-pending-banner<?php echo null === $pending_data ? ' hidden' : ''; ?>>
		<div class="jw-pending-banner-main">
			<?php echo wp_kses( Icons::get( 'clock3', 18 ), Icons::allowed() ); ?>
			<div>
				<strong><?php esc_html_e( 'حواله در حال بررسی دارید:', 'jaamstore' ); ?></strong>
				<span class="tnum" data-jw-banner-text>
					<?php
					if ( null !== $pending_data ) {
						echo esc_html( (string) $pending_data['amount_formatted'] . ' • ' . __( 'کد پیگیری', 'jaamstore' ) . ' ' . Normalizer::fa( (string) $pending_data['reference_no'] ) );
					}
					?>
				</span>
			</div>
		</div>
		<button class="jw-pending-link" type="button" data-jw-go="transfer"><?php esc_html_e( 'مشاهده وضعیت', 'jaamstore' ); ?></button>
	</div>

	<div class="jw-tabs" role="tablist" aria-label="<?php esc_attr_e( 'بخش‌های کیف پول', 'jaamstore' ); ?>">
		<button class="jw-tab" type="button" role="tab" id="jw-tab-overview" aria-controls="jw-pane-overview" data-jw-tab="overview" aria-selected="true">
			<?php echo wp_kses( Icons::get( 'layout-grid', 15 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'نمای کلی', 'jaamstore' ); ?>
		</button>
		<button class="jw-tab" type="button" role="tab" id="jw-tab-topup" aria-controls="jw-pane-topup" data-jw-tab="topup" aria-selected="false">
			<?php echo wp_kses( Icons::get( 'plus', 15 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'شارژ آنلاین', 'jaamstore' ); ?>
		</button>
		<button class="jw-tab" type="button" role="tab" id="jw-tab-transfer" aria-controls="jw-pane-transfer" data-jw-tab="transfer" aria-selected="false">
			<?php echo wp_kses( Icons::get( 'wallet-cards', 15 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'حواله کارت‌به‌کارت', 'jaamstore' ); ?>
			<span class="jw-tab-dot" data-jw-lock-dot<?php echo null === $pending_data ? ' hidden' : ''; ?>></span>
		</button>
		<button class="jw-tab" type="button" role="tab" id="jw-tab-history" aria-controls="jw-pane-history" data-jw-tab="history" aria-selected="false">
			<?php echo wp_kses( Icons::get( 'clock3', 15 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'تاریخچه تراکنش‌ها', 'jaamstore' ); ?>
		</button>
	</div>

	<!-- TAB 1: OVERVIEW -->
	<div class="jw-panel" role="tabpanel" id="jw-pane-overview" aria-labelledby="jw-tab-overview" data-jw-pane="overview">
		<div class="jw-panel-head">
			<h2>
				<?php echo wp_kses( Icons::get( 'list', 17 ), Icons::allowed() ); ?>
				<?php esc_html_e( 'آخرین تراکنش‌ها', 'jaamstore' ); ?>
			</h2>
			<button class="jw-link-more" type="button" data-jw-go="history">
				<?php esc_html_e( 'مشاهده همه', 'jaamstore' ); ?>
				<?php echo wp_kses( Icons::get( 'chevron-left', 15 ), Icons::allowed() ); ?>
			</button>
		</div>
		<?php if ( $items ) : ?>
			<div class="jw-tx-list">
				<?php
				foreach ( array_slice( $items, 0, 5 ) as $raw_tx ) :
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
			</div>
		<?php else : ?>
			<p class="jw-empty"><?php esc_html_e( 'هنوز تراکنشی در کیف پول شما ثبت نشده است.', 'jaamstore' ); ?></p>
		<?php endif; ?>
	</div>

	<?php
	get_template_part(
		'template-parts/wallet/topup',
		null,
		array(
			'is_frozen'      => $is_frozen,
			'pending_topups' => $pending_topups,
		)
	);
	get_template_part(
		'template-parts/wallet/transfer',
		null,
		array(
			'is_frozen' => $is_frozen,
			'pending'   => $pending_data,
		)
	);
	get_template_part(
		'template-parts/wallet/history',
		null,
		array(
			'history' => $history,
			'items'   => $items,
		)
	);
	?>
</div>
