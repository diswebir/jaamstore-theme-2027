<?php
/* Template Name: مقایسه پیشرفته محصولات */
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part('template-parts/ui/crumbs'); ?><h1><?php the_title(); ?></h1>
<div id="comparison"></div>
<dialog class="modal compare-picker" id="picker" aria-label="انتخاب محصول"><div class="modal-inside"><div class="modal-title"><h2>انتخاب محصول</h2><button data-modal-close>بستن</button></div>
<div class="picker-form"><input aria-label="جستجوی محصول" data-initial-focus placeholder="جستجوی محصول" maxlength="120"><select aria-label="دسته"><option value="">همه دسته‌ها</option>
<?php $terms=get_terms(['taxonomy'=>'product_cat','parent'=>0,'hide_empty'=>false]); if(is_array($terms))foreach($terms as $term): ?><option value="<?php echo (int)$term->term_id; ?>"><?php echo esc_html($term->name); ?></option><?php endforeach; ?></select></div>
<div class="picker-items" aria-live="polite"></div><div class="picker-end"></div></div></dialog>
<div data-suggestions><?php get_template_part('template-parts/catalog/product-rail',null,['title'=>'پیشنهادهای مقایسه','category'=>0,'source'=>'latest','count'=>8]); ?></div></main><?php get_footer(); ?>
