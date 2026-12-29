<?php
declare(strict_types=1);
use JaamStore\Commerce\PersianDate;
use JaamStore\UI\Icons;
use JaamStore\Wallet\Wallet;

$is_frozen    = ! empty( $args['is_frozen'] );
$pending_data = is_array( $args['pending'] ?? null ) ? $args['pending'] : null;
$cards        = Wallet::destination_cards( true );
$guide        = trim( (string) ( Wallet::settings()['transfer_guide'] ?? '' ) );
$max_mb       = Wallet::max_receipt_mb();
$default_date = PersianDate::format_timestamp( 'Y/m/d — H:i', time() );
?>
<div class="jw-panel" role="tabpanel" id="jw-pane-transfer" aria-labelledby="jw-tab-transfer" data-jw-pane="transfer" hidden>
	<div data-jw-transfer-unlocked<?php echo null !== $pending_data ? ' hidden' : ''; ?>>
		<div class="jw-panel-head">
			<h2>
				<?php echo wp_kses( Icons::get( 'wallet-cards', 17 ), Icons::allowed() ); ?>
				<?php esc_html_e( 'ثبت درخواست حواله کارت‌به‌کارت', 'jaamstore' ); ?>
			</h2>
			<span class="jw-hint"><?php esc_html_e( 'بررسی و تأیید دستی توسط تیم مالی', 'jaamstore' ); ?></span>
		</div>

		<?php if ( $is_frozen ) : ?>
			<div class="jw-info-box is-alert">
				<?php echo wp_kses( Icons::get( 'info', 18 ), Icons::allowed() ); ?>
				<span><?php esc_html_e( 'کیف پول مسدود است و امکان ثبت حواله وجود ندارد.', 'jaamstore' ); ?></span>
			</div>
		<?php elseif ( ! Wallet::transfer_enabled() || ! $cards ) : ?>
			<div class="jw-info-box">
				<?php echo wp_kses( Icons::get( 'info', 18 ), Icons::allowed() ); ?>
				<span><?php esc_html_e( 'روش شارژ کارت‌به‌کارت در حال حاضر فعال نیست.', 'jaamstore' ); ?></span>
			</div>
		<?php else : ?>
			<?php if ( '' !== $guide ) : ?>
				<p class="jw-guide"><?php echo esc_html( $guide ); ?></p>
			<?php endif; ?>

			<span class="jw-sublabel"><?php esc_html_e( '۱. کارت مقصد را انتخاب و مبلغ را واریز کنید', 'jaamstore' ); ?></span>
			<div class="jw-bank-grid" data-jw-bank-grid role="radiogroup" aria-label="<?php esc_attr_e( 'کارت مقصد', 'jaamstore' ); ?>">
				<?php foreach ( $cards as $pos => $card ) : ?>
					<div class="jw-bank-card<?php echo 0 === $pos ? ' is-selected' : ''; ?>" data-jw-dest="<?php echo (int) $card['index']; ?>" tabindex="0" role="radio" aria-checked="<?php echo 0 === $pos ? 'true' : 'false'; ?>">
						<div class="jw-bank-top">
							<span class="jw-bank-name"><?php echo esc_html( '' !== $card['bank'] ? $card['bank'] : __( 'کارت بانکی', 'jaamstore' ) ); ?></span>
							<span class="jw-bank-radio" aria-hidden="true"></span>
						</div>
						<div class="jw-bank-num-row">
							<bdi class="jw-bank-num tnum" dir="ltr"><?php echo esc_html( $card['card_formatted'] ); ?></bdi>
							<button type="button" class="jw-copy-btn" data-copy="<?php echo esc_attr( $card['card'] ); ?>"><?php esc_html_e( 'کپی', 'jaamstore' ); ?></button>
						</div>
						<?php if ( '' !== $card['iban'] ) : ?>
							<div class="jw-bank-iban-row">
								<bdi class="jw-bank-iban tnum" dir="ltr"><?php echo esc_html( $card['iban_formatted'] ); ?></bdi>
								<button type="button" class="jw-copy-btn" data-copy="<?php echo esc_attr( $card['iban'] ); ?>"><?php esc_html_e( 'کپی شبا', 'jaamstore' ); ?></button>
							</div>
						<?php endif; ?>
						<div class="jw-bank-holder"><?php echo esc_html( __( 'صاحب حساب:', 'jaamstore' ) . ' ' . $card['holder'] ); ?></div>
					</div>
				<?php endforeach; ?>
			</div>

			<form class="jw-form-grid" data-jw-transfer-form novalidate enctype="multipart/form-data">
				<input type="hidden" name="dest_index" value="<?php echo (int) ( $cards[0]['index'] ?? 0 ); ?>" data-jw-dest-input>
				<div class="jw-field jw-span-2">
					<label for="jw-trf-amount"><?php esc_html_e( '۲. مبلغ واریزی', 'jaamstore' ); ?></label>
					<div class="jw-input-wrap">
						<input id="jw-trf-amount" name="amount" class="jw-input is-amount" type="text" inputmode="numeric" autocomplete="off" placeholder="<?php esc_attr_e( 'مبلغ را به تومان وارد کنید', 'jaamstore' ); ?>">
						<span class="jw-suffix"><?php esc_html_e( 'تومان', 'jaamstore' ); ?></span>
					</div>
					<div class="jw-words" data-jw-trf-words aria-live="polite"></div>
				</div>

				<div class="jw-field">
					<label for="jw-trf-ref"><?php esc_html_e( 'شماره پیگیری / ارجاع بانکی', 'jaamstore' ); ?></label>
					<input id="jw-trf-ref" name="reference_no" class="jw-input tnum" type="text" maxlength="40" autocomplete="off" placeholder="<?php esc_attr_e( 'مثلاً 482901734', 'jaamstore' ); ?>" required>
				</div>

				<div class="jw-field">
					<label for="jw-trf-date"><?php esc_html_e( 'تاریخ و ساعت واریز (شمسی)', 'jaamstore' ); ?></label>
					<input id="jw-trf-date" name="paid_at" class="jw-input tnum" type="text" value="<?php echo esc_attr( $default_date ); ?>" placeholder="۱۴۰۵/۱۰/۰۹ — ۱۸:۳۰" required>
				</div>

				<div class="jw-field jw-span-2">
					<label for="jw-trf-last4">
						<span><?php esc_html_e( '۴ رقم آخر کارت مبدأ', 'jaamstore' ); ?></span>
						<span class="jw-hint"><?php esc_html_e( '(اختیاری — سرعت بیشتر در تطبیق)', 'jaamstore' ); ?></span>
					</label>
					<input id="jw-trf-last4" name="sender_card_last4" class="jw-input tnum" type="text" maxlength="4" inputmode="numeric" placeholder="<?php esc_attr_e( 'مثلاً ۵۲۱۸', 'jaamstore' ); ?>">
				</div>

				<div class="jw-field jw-span-2">
					<label for="jw-receipt-input">
						<span><?php esc_html_e( '۳. تصویر رسید واریز', 'jaamstore' ); ?></span>
						<span class="jw-hint">
							<?php
							/* translators: %d: max megabytes */
							printf( esc_html__( 'JPG / PNG / WEBP — حداکثر %d مگابایت', 'jaamstore' ), (int) $max_mb );
							?>
						</span>
					</label>
					<div class="jw-dropzone" data-jw-dropzone>
						<input id="jw-receipt-input" name="receipt" type="file" accept="image/jpeg,image/png,image/webp" required>
						<div class="jw-dropzone-empty" data-jw-dz-empty>
							<span class="jw-dropzone-ico" aria-hidden="true"><?php echo wp_kses( Icons::get( 'expand', 18 ), Icons::allowed() ); ?></span>
							<strong><?php esc_html_e( 'تصویر رسید را اینجا رها کنید یا کلیک کنید', 'jaamstore' ); ?></strong>
							<small><?php esc_html_e( 'ذخیره در فضای خصوصی با حذف متادیتای تصویر (EXIF)', 'jaamstore' ); ?></small>
						</div>
						<div class="jw-receipt-preview" data-jw-dz-preview hidden>
							<img data-jw-dz-img alt="<?php esc_attr_e( 'پیش‌نمایش رسید', 'jaamstore' ); ?>">
							<div class="jw-receipt-meta">
								<strong data-jw-dz-name></strong>
								<small data-jw-dz-size></small>
							</div>
							<button type="button" class="jw-btn jw-btn-danger-soft" data-jw-dz-remove><?php esc_html_e( 'حذف', 'jaamstore' ); ?></button>
						</div>
					</div>
				</div>

				<p class="jw-form-err jw-span-2" data-jw-trf-error role="alert" hidden></p>

				<div class="jw-span-2">
					<button class="jw-btn jw-btn-ink jw-btn-block" type="submit">
						<?php esc_html_e( 'ارسال درخواست حواله برای بررسی ادمین', 'jaamstore' ); ?>
						<?php echo wp_kses( Icons::get( 'arrow-left', 17 ), Icons::allowed() ); ?>
					</button>
				</div>
			</form>
		<?php endif; ?>
	</div>

	<?php get_template_part( 'template-parts/wallet/status-card', null, array( 'pending' => $pending_data ) ); ?>
</div>
