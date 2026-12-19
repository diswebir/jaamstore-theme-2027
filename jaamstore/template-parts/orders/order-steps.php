<?php
/**
 * نوار مراحل سفارش (OrderSteps رفرنس — orders.tsx).
 *
 * $args:
 *  - step: مرحله جاری ۰=سبد خرید، ۱=مشخصات تحویل، ۲=ثبت درخواست
 *
 * `assets/js/orders.js` در صفحات سبد/تسویه این نوار را با state واقعی
 * بازرندر می‌کند؛ رندر سرور فقط حالت اولیه است.
 *
 * @package JaamStore
 */

use JaamStore\Catalog\Normalizer;
use JaamStore\UI\Icons;

$step   = isset( $args['step'] ) ? max( 0, min( 2, (int) $args['step'] ) ) : 0;
$labels = array(
	__( 'سبد خرید', 'jaamstore' ),
	__( 'مشخصات تحویل', 'jaamstore' ),
	__( 'ثبت درخواست', 'jaamstore' ),
);
?>
<ol class="order-steps" data-jaam-order-steps data-step="<?php echo esc_attr( $step ); ?>">
	<?php foreach ( $labels as $index => $label ) : ?>
		<li
			class="<?php echo $index <= $step ? 'complete' : ''; ?>"
			<?php echo $index === $step ? 'aria-current="step"' : ''; ?>
		>
			<span>
				<?php if ( $index < $step ) : ?>
					<?php echo Icons::get( 'check', 17 ); // phpcs:ignore WordPress.Security.EscapeOutput -- SVG داخلی قالب. ?>
				<?php else : ?>
					<?php echo esc_html( Normalizer::fa( (string) ( $index + 1 ) ) ); ?>
				<?php endif; ?>
			</span>
			<?php echo esc_html( $label ); ?>
		</li>
	<?php endforeach; ?>
</ol>
