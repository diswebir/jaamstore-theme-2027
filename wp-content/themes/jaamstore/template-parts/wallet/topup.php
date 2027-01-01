<?php
declare(strict_types=1);
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;
use JaamStore\Wallet\{TopUp, Wallet};

$is_frozen      = ! empty( $args['is_frozen'] );
$pending_topups = is_array( $args['pending_topups'] ?? null ) ? $args['pending_topups'] : array();
$online_enabled = Wallet::online_topup_enabled();
$min            = Wallet::min_topup();
$max            = Wallet::max_topup();
$daily          = Wallet::daily_limit();
$presets        = Wallet::presets();
$default_amt    = $presets[0] ?? $min;
$gateways       = TopUp::eligible_gateways();
?>
<div class="jw-panel" role="tabpanel" id="jw-pane-topup" aria-labelledby="jw-tab-topup" data-jw-pane="topup" hidden>
	<div class="jw-panel-head">
		<h2>
			<?php echo wp_kses( Icons::get( 'plus', 17 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'شارژ آنلاین کیف پول با درگاه بانکی', 'jaamstore' ); ?>
		</h2>
		<span class="jw-hint tnum">
			<?php
			/* translators: 1: min amount, 2: max amount */
			printf( esc_html__( 'حداقل %1$s تا %2$s', 'jaamstore' ), esc_html( Wallet::format_toman( $min ) ), esc_html( Wallet::format_toman( $max ) ) );
			?>
		</span>
	</div>

	<?php if ( ! $online_enabled ) : ?>
		<div class="jw-info-box">
			<?php echo wp_kses( Icons::get( 'info', 18 ), Icons::allowed() ); ?>
			<span><?php esc_html_e( 'شارژ آنلاین با درگاه در حال حاضر غیرفعال است (یا فروشگاه در حالت استعلام تلفنی قرار دارد).', 'jaamstore' ); ?></span>
		</div>
	<?php elseif ( $is_frozen ) : ?>
		<div class="jw-info-box is-alert">
			<?php echo wp_kses( Icons::get( 'info', 18 ), Icons::allowed() ); ?>
			<span><?php esc_html_e( 'کیف پول مسدود است و امکان شارژ آنلاین وجود ندارد.', 'jaamstore' ); ?></span>
		</div>
	<?php else : ?>
		<form class="jw-form-grid" data-jw-topup-form novalidate>
			<div class="jw-field jw-span-2">
				<label for="jw-topup-amount">
					<span><?php esc_html_e( 'مبلغ دلخواه شارژ', 'jaamstore' ); ?></span>
					<?php if ( $daily > 0 ) : ?>
						<span class="jw-hint tnum">
							<?php
							/* translators: %s: daily top-up limit */
							printf( esc_html__( 'سقف روزانه: %s', 'jaamstore' ), esc_html( Wallet::format_toman( $daily ) ) );
							?>
						</span>
					<?php endif; ?>
				</label>
				<div class="jw-input-wrap">
					<input id="jw-topup-amount" name="amount" class="jw-input is-amount" type="text" inputmode="numeric" autocomplete="off" value="<?php echo esc_attr( Normalizer::fa( number_format( $default_amt, 0, '', '٬' ) ) ); ?>" placeholder="<?php esc_attr_e( 'مثلاً ۱٬۰۰۰٬۰۰۰', 'jaamstore' ); ?>">
					<span class="jw-suffix"><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
				</div>
				<div class="jw-words" data-jw-topup-words aria-live="polite"></div>
			</div>

			<?php if ( $presets ) : ?>
				<div class="jw-field jw-span-2">
					<span class="jw-sublabel"><?php esc_html_e( 'انتخاب سریع مبلغ', 'jaamstore' ); ?></span>
					<div class="jw-chips" data-jw-chips>
						<?php foreach ( $presets as $preset ) : ?>
							<button type="button" class="jw-chip-btn<?php echo $preset === $default_amt ? ' is-active' : ''; ?>" data-jw-preset="<?php echo (int) $preset; ?>">
								<?php echo esc_html( Normalizer::fa( number_format( $preset, 0, '', '٬' ) ) ); ?>
							</button>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="jw-span-2 jw-gw-note">
				<?php echo wp_kses( Icons::get( 'shield-check', 19 ), Icons::allowed() ); ?>
				<div>
					<strong><?php esc_html_e( 'پرداخت امن از طریق درگاه‌های بانکی ووکامرس', 'jaamstore' ); ?></strong>
					<p><?php esc_html_e( 'پس از پرداخت موفق در درگاه بانکی، درخواست شارژ برای تأیید نهایی به مدیر ارسال می‌شود و پس از تأیید، مبلغ به موجودی کیف پول افزوده خواهد شد.', 'jaamstore' ); ?></p>
					<?php if ( $gateways ) : ?>
						<div class="jw-gw-tags">
							<?php foreach ( $gateways as $gw ) : ?>
								<span><?php echo esc_html( $gw->get_title() ); ?></span>
							<?php endforeach; ?>
						</div>
					<?php else : ?>
						<p class="jw-gw-warn"><?php esc_html_e( 'در حال حاضر هیچ درگاه پرداخت آنلاین فعالی برای شارژ تنظیم نشده است.', 'jaamstore' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<p class="jw-form-err jw-span-2" data-jw-topup-error role="alert" hidden></p>

			<div class="jw-span-2">
				<button class="jw-btn jw-btn-yellow jw-btn-block" type="submit"<?php echo empty( $gateways ) ? ' disabled' : ''; ?>>
					<?php esc_html_e( 'ادامه و انتقال به درگاه پرداخت', 'jaamstore' ); ?>
					<?php echo wp_kses( Icons::get( 'arrow-left', 17 ), Icons::allowed() ); ?>
				</button>
			</div>
		</form>
	<?php endif; ?>

	<?php if ( $pending_topups ) : ?>
		<div class="jw-pending-online" aria-live="polite">
			<h3><?php esc_html_e( 'شارژهای آنلاین در انتظار تأیید مدیر', 'jaamstore' ); ?></h3>
			<div class="jw-pending-online-list">
				<?php foreach ( $pending_topups as $item ) : ?>
					<div class="jw-pending-online-row">
						<div>
							<strong class="tnum"><?php echo esc_html( (string) ( $item['amount_formatted'] ?? '' ) ); ?></strong>
							<small class="tnum">
								<?php
								echo esc_html( __( 'سفارش #', 'jaamstore' ) . Normalizer::fa( (string) ( $item['id'] ?? '' ) ) );
								if ( '' !== (string) ( $item['paid_at_jalali'] ?? '' ) ) {
									echo ' • ' . esc_html( (string) $item['paid_at_jalali'] );
								}
								?>
							</small>
						</div>
						<span class="jw-pending-online-badge"><?php echo esc_html( (string) ( $item['status_label'] ?? __( 'در انتظار تأیید مدیر', 'jaamstore' ) ) ); ?></span>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	<?php endif; ?>
</div>
