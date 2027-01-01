<?php
if ( ! is_numeric( $args['amount'] ?? null ) ) {
	return;
}
$currency     = (string) ( $args['currency'] ?? ( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'IRT' ) );
$amount       = (float) \JaamStore\Wallet\Wallet::toman_from_wc( (float) $args['amount'], $currency );
$digits       = array_combine( range( 0, 9 ), preg_split( '//u', '۰۱۲۳۴۵۶۷۸۹', -1, PREG_SPLIT_NO_EMPTY ) );
$digit_count  = strlen( (string) (int) round( abs( $amount ) ) );
$length_class = $digit_count >= 10 ? ' money-len-10' : ( $digit_count >= 9 ? ' money-len-9' : ( $digit_count >= 8 ? ' money-len-8' : '' ) );
?>
<span class="money<?php echo esc_attr( $length_class ); ?>"><?php echo esc_html( strtr( number_format( $amount, 0, '', '٬' ), $digits ) ); ?> <small><?php esc_html_e( 'تومان', 'jaamstore' ); ?></small></span>
