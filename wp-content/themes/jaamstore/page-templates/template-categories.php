<?php
/* Template Name: همه دسته‌بندی‌ها */
use JaamStore\Catalog\{Categories,Normalizer};
get_header();
$terms = get_terms(['taxonomy'=>'product_cat','hide_empty'=>false,'pad_counts'=>true,'hierarchical'=>true]);
$tree=[];
if (!is_wp_error($terms)) foreach ($terms as $term) {
    if (!$term->count && (int)get_option('default_product_cat')===$term->term_id) continue;
    $tree[$term->parent][]=$term;
}
?>
<main class="wrap inner-page">
<?php get_template_part('template-parts/ui/crumbs'); get_template_part('template-parts/ui/page-head');
if (empty($tree[0])) get_template_part('template-parts/ui/empty-state',null,['title'=>'هنوز دسته‌ای ثبت نشده است']); ?>
<div class="family-cards">
<?php foreach ($tree[0] ?? [] as $root): $family=Categories::read($root); ?>
<section class="family-card"><a class="family-heading" href="<?php echo esc_url($family['url']); ?>"><div><h2><?php echo esc_html($root->name); ?></h2><span>مشاهده <?php echo esc_html(Normalizer::fa($root->count)); ?> محصول</span></div>
<?php if ($family['image']): ?><img loading="lazy" src="<?php echo esc_url($family['image']); ?>" alt=""><?php endif; ?></a>
<div class="family-links"><?php $pending=$tree[$root->term_id] ?? []; while ($pending): $child=array_shift($pending); $pending=array_merge($tree[$child->term_id] ?? [],$pending); $url=get_term_link($child); if (is_wp_error($url)) continue; ?>
<a href="<?php echo esc_url($url); ?>"><?php echo esc_html($child->name); ?><small><?php echo $child->count ? esc_html(Normalizer::fa($child->count)).' محصول' : 'بدون محصول'; ?></small></a>
<?php endwhile; ?></div></section>
<?php endforeach; ?></div></main><?php get_footer(); ?>
