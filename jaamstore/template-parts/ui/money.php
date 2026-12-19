<?php
/**
 * نمایش قیمت فارسی (Money رفرنس — product-card.tsx).
 *
 * $args:
 *  - amount: مبلغ (به واحد پول فروشگاه؛ اگر ارز ووکامرس ریال باشد خودکار
 *    به تومان تبدیل می‌شود — پلن فاز ۱ گام ۳)
 *  - amount_in_toman: true اگر مبلغ از قبل تومان است (خروجی ProductAdapter)
 *  - currency: کد ارز صریح (اختیاری؛ پیش‌فرض از get_woocommerce_currency)
 *
 * @package JaamStore
 */

$amount   = isset( $args['amount'] ) ? (float) $args['amount'] : 0.0;
$in_toman = ! empty( $args['amount_in_toman'] );
$currency = isset( $args['currency'] ) ? (string) $args['currency'] : '';
if ( '' === $currency && function_exists( 'get_woocommerce_currency' ) ) {
	$currency = (string) get_woocommerce_currency();
}
if ( ! $in_toman && 'IRR' === strtoupper( $currency ) ) {
	$amount = $amount / 10;
}
?>
<span class="money"><b><?php echo esc_html( \JaamStore\Catalog\Normalizer::format_price( $amount ) ); ?></b> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
