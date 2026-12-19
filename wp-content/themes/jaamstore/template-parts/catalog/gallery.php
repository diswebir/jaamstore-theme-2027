<?php
use JaamStore\UI\Icons;
$d=$args['data'];
$images=[];
foreach (array_unique(array_filter(array_merge([$args['featured']],$d['gallery']))) as $imageId) {
    $full=wp_get_attachment_image_url($imageId,'full');
    if ($full) $images[$full]=wp_get_attachment_image_url($imageId,'thumbnail') ?: $full;
}
if (!$images) $images[$d['image']]=$d['image'];
$first=array_key_first($images);
$thumbs=static function () use ($images,$first) {
    if (count($images)<2) return;
    echo '<div class="product-thumbs">';
    foreach ($images as $full=>$thumb) { ?>
        <button type="button" data-thumb="<?php echo esc_url($full); ?>" aria-pressed="<?php echo $full===$first?'true':'false'; ?>"><img alt="نمایش تصویر" src="<?php echo esc_url($thumb); ?>" loading="lazy"></button>
    <?php }
    echo '</div>';
}; ?>
<div class="detail-visual">
<div class="detail-controls"><?php get_template_part('template-parts/catalog/actions',null,['id'=>$d['id']]); ?></div>
<button class="detail-zoom" data-dialog="gallery-view" aria-label="بزرگ‌نمایی"><img data-hero-image src="<?php echo esc_url($first); ?>" data-jaam-fallback="<?php echo esc_url($d['fallback']); ?>" alt="<?php echo esc_attr($d['name']); ?>"><span><?php echo Icons::get('expand'); ?></span></button>
<?php $thumbs(); if (!empty($d['illustrative']) && empty($d['gallery'])) echo '<small>تصویر نمایشی است</small>'; ?>
<dialog class="modal image-viewer" id="gallery-view" aria-label="گالری محصول"><div class="modal-inside"><div class="modal-title"><h2><?php echo esc_html($d['name']); ?></h2><button data-close class="icon-button" aria-label="بستن"><?php echo Icons::get('x'); ?></button></div>
<img data-hero-image src="<?php echo esc_url($first); ?>" alt="<?php echo esc_attr($d['name']); ?>"><?php $thumbs(); ?></div></dialog>
</div>
