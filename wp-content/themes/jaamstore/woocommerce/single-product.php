<?php
defined('ABSPATH') || exit;
use JaamStore\{Bootstrap,Catalog\ProductAdapter,Catalog\Storefront,Catalog\Normalizer,UI\Icons};
get_header();
while (have_posts()): the_post();
global $product;
if (post_password_required()) { echo get_the_password_form(); continue; }
if (!$product instanceof WC_Product) continue;
do_action('woocommerce_before_single_product');
$d=ProductAdapter::read($product);
$id=$d['id'];
$phone=Storefront::phone();
$identity=Bootstrap::settings('identity');
?>
<main class="wrap inner-page product-page">
<?php get_template_part('template-parts/ui/crumbs'); ?>
<div id="product-<?php echo (int)$id; ?>" <?php wc_product_class('detail-layout',$product); ?>>
<?php get_template_part('template-parts/catalog/gallery',null,['data'=>$d,'featured'=>$product->get_image_id()]); ?>
<div class="detail-main">
<div class="detail-brand">
<?php if ($d['brand']): ?><a href="<?php echo esc_url(Storefront::url(wc_get_page_permalink('shop'),['brand'=>$d['brand']])); ?>"><?php echo esc_html($d['brand']); ?></a><i></i><?php endif; ?>
کد کالا: <bdi><?php echo esc_html($product->get_sku()!==''?$product->get_sku():Normalizer::fa($id)); ?></bdi></div>
<h1><?php the_title(); ?></h1>
<?php if (!$product->is_type('variable') && $d['colors']): ?><div class="color-options"><b>رنگ</b><?php foreach ($d['colors'] as $name=>$hex): ?><span><i style="background:<?php echo esc_attr(sanitize_hex_color($hex)); ?>"></i><?php echo esc_html($name); ?></span><?php endforeach; ?></div><?php endif; ?>
<?php get_template_part('template-parts/catalog/features',null,$d); ?>
<a class="text-action" href="#specs" data-spec-link>مشاهده مشخصات کامل <?php echo Icons::get('chevron-down'); ?></a>
</div>
<aside class="buy-box summary">
<h2><?php echo Icons::get('badge-check'),esc_html($identity['name'] ?: get_bloginfo('name')); ?></h2>
<div class="seller-line"><?php echo Icons::get('shield-check'); ?>ضمانت اصالت کالا</div>
<div class="seller-line"><?php echo Icons::get('truck'); ?>ارسال به سراسر ایران</div>
<?php if ($phone): ?><a class="seller-line" href="tel:<?php echo esc_attr($phone); ?>"><?php echo Icons::get('headset'); ?>مشاوره خرید <bdi><?php echo esc_html(Normalizer::fa($phone)); ?></bdi></a><?php endif; ?>
<p class="detail-price price"><?php get_template_part('template-parts/catalog/price',null,['item'=>$product,'data'=>$d]); ?></p>
<?php
// Keep Woo's forms, hooks, structured data and variation validation; only replace duplicated presentation.
foreach (['title'=>5,'rating'=>10,'price'=>10,'excerpt'=>20,'meta'=>40,'sharing'=>50] as $part=>$priority) {
    remove_action('woocommerce_single_product_summary','woocommerce_template_single_'.$part,$priority);
}
do_action('woocommerce_single_product_summary');
get_template_part('template-parts/catalog/actions',null,['id'=>$id,'only'=>'compare','wide'=>true]); ?>
</aside></div>
<?php
$groups=$d['groups'];
if ($product->has_weight()) $groups['سایر مشخصات']['وزن']=wc_format_weight($product->get_weight());
if ($product->has_dimensions()) $groups['سایر مشخصات']['ابعاد']=wc_format_dimensions($product->get_dimensions(false));
get_template_part('template-parts/catalog/specs',null,['name'=>$d['name'],'groups'=>$groups,'about'=>$d]);
$cats=wp_get_post_terms($id,'product_cat',['fields'=>'slugs']);
if (!is_wp_error($cats) && $cats) {
    $items=wc_get_products(['status'=>'publish','stock_status'=>'instock','visibility'=>'catalog','category'=>$cats,'exclude'=>[$id],'limit'=>8,'orderby'=>'date']);
    get_template_part('template-parts/catalog/product-rail',null,['items'=>$items,'settings'=>['title'=>'محصولات مشابه','icon'=>'layers']]);
}
?>
</main>
<?php do_action('woocommerce_after_single_product'); endwhile; get_footer(); ?>
