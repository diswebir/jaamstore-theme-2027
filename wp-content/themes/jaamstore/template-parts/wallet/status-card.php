<?php
declare(strict_types=1);
use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$pending = is_array( $args['pending'] ?? null ) ? $args['pending'] : null;
?>
<div class="jw-lock-card" data-jw-transfer-locked<?php echo null === $pending ? ' hidden' : ''; ?>>
	<div class="jw-lock-head">
		<h2 data-jw-lk-title>
			<?php echo esc_html( null !== $pending ? __( 'درخواست حواله شماره #', 'jaamstore' ) . (string) $pending['code'] : '' ); ?>
		</h2>
		<span class="jw-lock-badge">
			<?php echo wp_kses( Icons::get( 'clock3', 14 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'در حال بررسی توسط تیم مالی', 'jaamstore' ); ?>
		</span>
	</div>

	<div class="jw-timeline" aria-label="<?php esc_attr_e( 'مراحل بررسی حواله', 'jaamstore' ); ?>">
		<div class="jw-tl-step is-done">
			<span class="jw-tl-num">✓</span>
			<span><?php esc_html_e( '۱. ثبت درخواست و رسید', 'jaamstore' ); ?></span>
		</div>
		<div class="jw-tl-step is-current">
			<span class="jw-tl-num">۲</span>
			<span><?php esc_html_e( '۲. بررسی توسط ادمین', 'jaamstore' ); ?></span>
		</div>
		<div class="jw-tl-step">
			<span class="jw-tl-num">۳</span>
			<span><?php esc_html_e( '۳. شارژ خودکار کیف پول', 'jaamstore' ); ?></span>
		</div>
	</div>

	<div class="jw-lock-details">
		<dl class="jw-dl-grid tnum">
			<div><dt><?php esc_html_e( 'مبلغ اعلام‌شده', 'jaamstore' ); ?></dt><dd data-jw-lk-amount><?php echo esc_html( (string) ( $pending['amount_formatted'] ?? '' ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'شماره پیگیری بانکی', 'jaamstore' ); ?></dt><dd data-jw-lk-ref><?php echo esc_html( Normalizer::fa( (string) ( $pending['reference_no'] ?? '' ) ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'کارت مقصد', 'jaamstore' ); ?></dt><dd data-jw-lk-dest><?php echo esc_html( (string) ( $pending['dest_label'] ?? '' ) ); ?></dd></div>
			<div><dt><?php esc_html_e( 'زمان واریز (شمسی)', 'jaamstore' ); ?></dt><dd data-jw-lk-date><?php echo esc_html( (string) ( $pending['paid_at_jalali'] ?? '' ) ); ?></dd></div>
		</dl>
		<div class="jw-lock-receipt">
			<?php if ( null !== $pending && '' !== (string) $pending['receipt_url'] ) : ?>
				<a href="<?php echo esc_url( (string) $pending['receipt_url'] ); ?>" target="_blank" rel="noopener" data-jw-lk-receipt-link>
					<img src="<?php echo esc_url( (string) $pending['receipt_url'] ); ?>" alt="<?php esc_attr_e( 'رسید ارسالی', 'jaamstore' ); ?>" data-jw-lk-receipt-img>
				</a>
			<?php else : ?>
				<a href="#receipt" target="_blank" rel="noopener" data-jw-lk-receipt-link hidden>
					<img alt="<?php esc_attr_e( 'رسید ارسالی', 'jaamstore' ); ?>" data-jw-lk-receipt-img>
				</a>
			<?php endif; ?>
			<span><?php esc_html_e( 'رسید خصوصی', 'jaamstore' ); ?></span>
		</div>
	</div>

	<div class="jw-lock-notice">
		<?php echo wp_kses( Icons::get( 'shield-check', 17 ), Icons::allowed() ); ?>
		<span><strong><?php esc_html_e( 'قفل ضدتکرار فعال است:', 'jaamstore' ); ?></strong> <?php esc_html_e( 'تا زمانی که این حواله در حال بررسی باشد، امکان ثبت درخواست حواله جدید وجود ندارد.', 'jaamstore' ); ?></span>
	</div>

	<div class="jw-lock-foot">
		<span class="jw-hint"><?php esc_html_e( 'اشتباه ثبت کردید؟ پیش از بررسی ادمین می‌توانید لغو کنید.', 'jaamstore' ); ?></span>
		<button class="jw-btn jw-btn-danger-soft" type="button" data-jw-cancel-transfer data-id="<?php echo (int) ( $pending['id'] ?? 0 ); ?>">
			<?php echo wp_kses( Icons::get( 'x', 15 ), Icons::allowed() ); ?>
			<?php esc_html_e( 'لغو درخواست حواله', 'jaamstore' ); ?>
		</button>
	</div>
</div>
