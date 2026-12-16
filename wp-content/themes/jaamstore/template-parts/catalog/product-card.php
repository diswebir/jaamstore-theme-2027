<?php
use JaamStore\{Catalog\ProductAdapter,UI\Icons};
$item = $args['item'];
if (!$item || $item->get_status()!=='publish' || post_password_required($item->get_id())) return;
$d = ProductAdapter::read($item);
?>
<article class="product-card">
    <div class="card-visual">
        <div class="card-actions"><?php get_template_part('template-parts/catalog/actions',null,['id'=>$d['id']]); ?></div>
        <a class="product-image" href="<?php echo esc_url($d['url']); ?>"><img width="300" height="300" loading="lazy" src="<?php echo esc_url($d['image']); ?>" data-jaam-fallback="<?php echo esc_url($d['fallback']); ?>" alt="<?php echo esc_attr($d['name']); ?>"></a>
        <?php get_template_part('template-parts/ui/swatches',null,['colors'=>$d['colors']]); ?>
    </div>
    <a class="card-data" href="<?php echo esc_url($d['url']); ?>"><h3><?php echo esc_html($d['name']); ?></h3><p><?php echo esc_html($d['caption'] ?: ($d['categories'][0] ?? '')); ?></p></a>
    <div class="product-bottom">
        <?php get_template_part('template-parts/catalog/price',null,['item'=>$item,'data'=>$d]); ?>
        <?php if ($d['canOrder'] && $item->is_type('simple') && $item->is_purchasable()): ?>
            <a class="add-button add_to_cart_button ajax_add_to_cart product_type_simple" rel="nofollow" href="<?php echo esc_url($item->add_to_cart_url()); ?>" data-quantity="1" data-product_id="<?php echo (int)$d['id']; ?>" aria-label="افزودن به سبد خرید"><?php echo Icons::get('shopping-cart'); ?></a>
        <?php else: ?><a class="add-button go-detail" href="<?php echo esc_url($d['url']); ?>" aria-label="مشاهده جزئیات و انتخاب مدل"><?php echo Icons::get('arrow-left'); ?></a><?php endif; ?>
    </div>
</article>
