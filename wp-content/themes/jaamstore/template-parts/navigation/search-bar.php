<?php
use JaamStore\Navigation\MegaMenuResolver;
use JaamStore\UI\Icons;
$shop = MegaMenuResolver::route( 'shop' );
?>
<div class="header-search" data-api="<?php echo esc_url( rest_url( 'jaamstore/v1/catalog' ) ); ?>">
<form class="search-field" role="search" action="<?php echo esc_url( $shop ); ?>">
<button class="search-submit" aria-label="<?php esc_attr_e( 'جستجو', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'search' ), \JaamStore\UI\Icons::allowed() ); ?></button>
<input role="combobox" aria-haspopup="dialog" aria-autocomplete="list" name="q" maxlength="160" autocomplete="off" aria-label="<?php esc_attr_e( 'جستجو', 'jaamstore' ); ?>" aria-controls="search-results" aria-expanded="false" placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>">
<kbd>/</kbd><button type="button" class="icon-button" hidden aria-label="<?php esc_attr_e( 'پاک کردن و بستن', 'jaamstore' ); ?>"><?php echo wp_kses( Icons::get( 'x' ), \JaamStore\UI\Icons::allowed() ); ?></button>
</form>
<div class="search-panel" id="search-results" role="dialog" aria-label="<?php esc_attr_e( 'نتایج جستجو', 'jaamstore' ); ?>" hidden>
<div class="suggestions"><h3>
<?php
echo wp_kses( Icons::get( 'trending-up' ), \JaamStore\UI\Icons::allowed() );
esc_html_e( 'جستجوهای پیشنهادی', 'jaamstore' );
?>
</h3>
<div class="search-pills">
<?php foreach ( $args['suggestions'] as $row ) : ?>
<a href="<?php echo esc_url( \JaamStore\Meta::populated( $row['url'] ) ?? add_query_arg( 'q', rawurlencode( $row['query'] ), $shop ) ); ?>"><?php echo esc_html( $row['title'] ); ?></a>
<?php endforeach; ?></div>
<a class="search-all" href="<?php echo esc_url( $shop ); ?>"><?php esc_html_e( 'همه محصولات فروشگاه', 'jaamstore' ); ?><?php echo wp_kses( Icons::get( 'arrow-left' ), \JaamStore\UI\Icons::allowed() ); ?></a></div>
<div class="results" aria-live="polite"></div></div></div>
