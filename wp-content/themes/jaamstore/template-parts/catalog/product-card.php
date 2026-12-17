<?php
use JaamStore\Catalog\{Storefront as Shop,ProductAdapter,Normalizer};
use JaamStore\UI\Icons;
$p=wc_get_product($args['id']);
if(!$p || !$p->is_visible()) return;
$d=ProductAdapter::card($p);
$terms=get_the_terms($p->get_id(),'product_cat');
$caption=$d['caption'] ?: (is_array($terms)?$terms[0]->name:'');
$url=esc_url($d['url']);
$buy=$d['canOrder'] && $p->is_type('simple');
?>
<article class="product-card">
<div class="card-visual">
<div class="card-actions"><?php Shop::actions($d); ?></div>
<a class="product-image" href="<?php echo $url; ?>"><img width="300" height="300" loading="lazy" data-jaam-fallback="<?php echo esc_url(JaamStore\Catalog\ProductImages::fallback($d['id'])); ?>" src="<?php echo esc_url($d['image']); ?>" alt="<?php echo esc_attr($d['title']); ?>"></a>
<div class="swatches"><?php foreach(array_slice($d['colors'],0,4) as $color): ?>
<span title="<?php echo esc_attr($color['title']); ?>" style="background:<?php echo esc_attr(sanitize_hex_color($color['color'])); ?>"></span>
<?php endforeach; if(count($d['colors'])>4) echo '+',Normalizer::fa((string)(count($d['colors'])-4)); ?></div></div>
<a class="card-data" href="<?php echo $url; ?>"><h3><?php echo esc_html($d['title']); ?></h3><p><?php echo esc_html($caption); ?></p></a>
<div class="product-bottom"><div><?php Shop::money($d); ?></div>
<a data-cart-api="<?php echo esc_url(WC_AJAX::get_endpoint("add_to_cart")); ?>" class="<?php echo $buy?'add-button ajax_add_to_cart add_to_cart_button product_type_simple':'go-detail'; ?>" data-product_id="<?php echo (int)$p->get_id(); ?>" data-quantity="1" href="<?php echo $buy?esc_url($p->add_to_cart_url()):$url; ?>" aria-label="<?php echo $buy?esc_html__( 'افزودن به سبد خرید', 'jaamstore' ):esc_html__( 'مشاهده محصول', 'jaamstore' ); ?>"><?php echo Icons::get($buy?'shopping-cart':'arrow-left'); ?></a></div></article>
