<?php
if ( ! is_numeric( $args['amount'] ?? null ) ) {
	return;
}
$currency = $args['currency'] ?? ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT' );
$amount   = $args['amount'] / ( 'IRR' === $currency ? 10 : 1 );
$digits   = array_combine( range( 0, 9 ), preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ) );
?>
<span class="money"><?php echo esc_html( strtr( number_format( $amount, 0, '', '٬' ), $digits ) ); ?> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
