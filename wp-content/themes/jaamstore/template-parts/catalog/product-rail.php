<?php
use JaamStore\Catalog\Storefront;
use JaamStore\UI\Icons;
$items=Storefront::products($args,$args['exclude']??0);
if(!$items)return;
$args['actions']=static function() use ($items){
    if(count($items)>5) echo '<div class="rail-arrows"><button aria-label="' . esc_attr__( 'قبلی', 'jaamstore' ) . '">',Icons::get('chevron-right'),'</button><button aria-label="' . esc_attr__( 'بعدی', 'jaamstore' ) . '">',Icons::get('chevron-left'),'</button></div>';
}; ?>
<section class="rail-section">
<?php get_template_part('template-parts/ui/section-title',null,$args); ?>
<div class="product-rail"><?php foreach($items as $item) get_template_part('template-parts/catalog/product-card',null,['id'=>$item->ID]); ?></div></section>
