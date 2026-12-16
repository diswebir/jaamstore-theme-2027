<?php
/**
 * jaamstore — نمایش قیمت فارسی (Money)
 *
 * قالب‌بندی عدد قیمت با جداکننده سه‌رقمی فارسی و واحد «تومان».
 * پشتیبانی خودکار: اگر واحد ووکامرس را روی «ریال» (IRR) گذاشته باشید،
 * مبلغ به صورت خودکار به «تومان» تبدیل می‌شود.
 *
 * استفاده:
 *   get_template_part( 'template-parts/ui/money', null, array( 'amount' => 12900000 ) );
 *   get_template_part( 'template-parts/ui/money', null, array(
 *       'amount'   => $price,
 *       'currency' => 'IRR',   // اختیاری: واحد دلخواه
 *       'unit'     => 'تومان', // اختیاری: واحد نمایشی دلخواه
 *   ) );
 *
 * @package JaamStore
 *
 * @var array $args {
 *     @type float  $amount   مبلغ خام (بر اساس واحد ثبت‌شده در ووکامرس).
 *     @type string $currency واحد ووکامرس (پیش‌فرض: خوانده‌شده از تنظیمات).
 *     @type string $unit     واحد نمایشی (پیش‌فرض: تومان).
 *     @type bool   $raw      در صورت true فقط عدد خام فارسی بدون واحد.
 *     @type string $note     یادداشت اختیاری کنار قیمت (مثلاً «قیمت اقساط»).
 * }
 */

use JaamStore\Catalog\Normalizer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$amount   = isset( $args['amount'] ) ? (float) $args['amount'] : 0.0;
$note     = isset( $args['note'] ) ? trim( (string) $args['note'] ) : '';
$currency = isset( $args['currency'] ) && $args['currency']
	? (string) $args['currency']
	: ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRR' );
$unit = isset( $args['unit'] ) ? (string) $args['unit'] : 'تومان';
$raw  = ! empty( $args['raw'] );

// تبدیل خودکار ریال ← تومان.
if ( in_array( strtoupper( $currency ), array( 'IRR', 'RIAL' ), true ) ) {
	$amount = $amount / 10;
}

$amount = apply_filters( 'jaamstore_price_amount', $amount, $currency );
$formatted = Normalizer::fa( number_format( $amount, 0, '.', '٬' ) );

if ( $raw ) {
	echo esc_html( $formatted );
	return;
}
?>
<span class="money" data-amount="<?php echo esc_attr( (string) (int) $amount ); ?>"><b><?php echo esc_html( $formatted ); ?></b> <small><?php echo esc_html( $unit ); ?></small></span><?php if ( '' !== $note ) : ?> <small class="money-note"><?php echo esc_html( $note ); ?></small><?php endif; ?>
