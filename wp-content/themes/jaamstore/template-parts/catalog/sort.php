<?php use JaamStore\Catalog\Storefront;
$sort = \JaamStore\Meta::populated( Storefront::input( 'sort' ) ) ?? 'default'; ?>
<div class="sort-choices">
<?php
foreach ( array(
	'default'   => esc_html__( 'پیشنهادی', 'jaamstore' ),
	'new'       => esc_html__( 'جدیدترین', 'jaamstore' ),
	'cheap'     => esc_html__( 'ارزان‌ترین', 'jaamstore' ),
	'expensive' => esc_html__( 'گران‌ترین', 'jaamstore' ),
) as $key => $label ) :
	?>
<button name="sort" value="<?php echo esc_attr( $key ); ?>" aria-pressed="<?php echo $key === $sort ? 'true' : 'false'; ?>"><?php echo esc_html( $label ); ?></button>
<?php endforeach; ?></div>
