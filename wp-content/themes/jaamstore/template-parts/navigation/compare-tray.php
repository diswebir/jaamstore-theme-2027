<?php use JaamStore\Navigation\MegaMenuResolver as Nav;
$template = basename( (string) get_page_template_slug() ); ?>
<div hidden id="jaam-api" data-api="<?php echo esc_url( rest_url( 'jaamstore/v1/' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'wp_rest' ) ); ?>" data-user="<?php echo (int) get_current_user_id(); ?>"></div>
<?php if ( is_front_page() || is_shop() || is_product() || is_search() || is_product_taxonomy() || in_array( $template, array( 'template-wishlist.php', 'template-categories.php', 'template-daily-price.php' ), true ) ) : ?>
<aside class="compare-tray" hidden><div class="wrap tray-inner">
<button class="icon-button" data-collapse aria-label="<?php esc_attr_e( 'کوچک‌سازی', 'jaamstore' ); ?>">⌄</button><strong></strong><div class="tray-products"></div>
<button class="tray-remove" data-clear><?php esc_html_e( 'پاک کردن', 'jaamstore' ); ?></button><a class="button yellow" href="<?php echo esc_url( Nav::route( 'compare' ) ); ?>"><?php esc_html_e( 'مقایسه محصولات', 'jaamstore' ); ?></a>
</div></aside><button class="tray-mini" hidden></button>
<?php endif; ?>
