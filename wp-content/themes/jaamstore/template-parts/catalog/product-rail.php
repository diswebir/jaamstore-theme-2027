<?php
use JaamStore\UI\Icons;
$items = array_filter($args['items'],static fn($item)=>$item && $item->get_status()==='publish' && !post_password_required($item->get_id()));
if (!$items) return;
$heading = $args['settings'];
if (count($items)>5) $heading['controls'] = static function (): void { ?>
    <div class="rail-arrows"><button data-rail-step="-1" aria-label="محصولات قبلی"><?php echo Icons::get('chevron-right'); ?></button><button data-rail-step="1" aria-label="محصولات بعدی"><?php echo Icons::get('chevron-left'); ?></button></div>
<?php }; ?>
<section class="rail-section">
<?php get_template_part('template-parts/ui/section-title',null,$heading); ?>
<div class="product-rail" tabindex="0"><?php foreach ($items as $item) get_template_part('template-parts/catalog/product-card',null,compact('item')); ?></div>
</section>
