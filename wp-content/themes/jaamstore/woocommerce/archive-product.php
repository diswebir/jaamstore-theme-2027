<?php
defined('ABSPATH') || exit;
use JaamStore\Catalog\{Storefront,Categories,Normalizer,CollectionQuery};
use JaamStore\UI\Icons;
global $wp_query;
get_header();
$term=get_queried_object();
$category=$term instanceof WP_Term && $term->taxonomy==='product_cat' ? $term->term_id : 0;
$base=$term instanceof WP_Term ? get_term_link($term) : wc_get_page_permalink('shop');
if (is_wp_error($base)) $base=wc_get_page_permalink('shop');
$params=Storefront::params();
$title=isset($params['q']) ? 'نتایج جستجو برای «'.$params['q'].'»' : ($term instanceof WP_Term ? $term->name : 'همه محصولات');
$strip=Categories::children($category);
if (!$strip && $category) $strip=Categories::children((int)$term->parent);
$scope=array_intersect_key($params,array_flip(['q','category']));
if ($category) $scope['category']=$category;
$facets=CollectionQuery::run($scope,1,1,true,true)['facets'];
$choices=[];
$labels=Storefront::FILTERS;
foreach (array_intersect_key($facets,$labels) as $key=>$values) foreach ($values as $value) {
    $choices[$key][$value]=$key==='brand' ? $value : Normalizer::fa($value).' گیگابایت';
}
foreach (Storefront::attributes() as $key=>$taxonomy) {
    if (empty($facets[$key])) continue;
    $labels[$key]=wc_attribute_label($taxonomy);
    $terms=get_terms(['taxonomy'=>$taxonomy,'include'=>$facets[$key],'hide_empty'=>false]);
    if (!is_wp_error($terms)) foreach ($terms as $option) $choices[$key][$option->term_id]=$option->name;
}
$filterArgs=compact('base','params','choices','labels');
$list=($params['view'] ?? '')==='list';
?>
<main class="wrap inner-page">
<?php wc_print_notices(); get_template_part('template-parts/ui/crumbs',null,compact('title'));
get_template_part('template-parts/ui/page-head',null,['title'=>$title,'description'=>Normalizer::fa($wp_query->found_posts).' محصول']); ?>
<nav class="category-strip"><?php foreach ($strip as $link): ?><a href="<?php echo esc_url($link['url']); ?>" <?php if ($category===$link['id']) echo 'aria-current="page"'; ?>><?php echo esc_html($link['title']); ?></a><?php endforeach; ?></nav>
<div class="listing-layout">
<aside class="filter-side"><?php get_template_part('template-parts/catalog/filters',null,$filterArgs); ?></aside>
<dialog class="modal filter-sheet" id="shop-filter" aria-label="فیلترها"><div class="modal-inside"><div class="modal-title"><h2>فیلترها</h2><button data-close class="icon-button" aria-label="بستن"><?php echo Icons::get('x'); ?></button></div><?php get_template_part('template-parts/catalog/filters',null,$filterArgs); ?></div></dialog>
<div class="listing-main">
<div class="results-toolbar"><button class="filter-toggle" data-dialog="shop-filter"><?php echo Icons::get('sliders-horizontal'); ?>فیلترها</button>
<?php get_template_part('template-parts/catalog/sort',null,$filterArgs); ?>
<div class="view-modes"><?php foreach (['grid'=>'layout-grid','list'=>'list'] as $mode=>$icon): ?><a aria-label="<?php echo $mode==='grid'?'شبکه‌ای':'فهرستی'; ?>" aria-pressed="<?php echo $list===($mode==='list')?'true':'false'; ?>" href="<?php echo esc_url(Storefront::url($base,['view'=>$mode]+$params)); ?>"><?php echo Icons::get($icon); ?></a><?php endforeach; ?></div></div>
<?php $active=array_diff_key($params,['sort'=>1,'view'=>1]); if ($active): ?>
<div class="applied-filters"><?php foreach ($active as $key=>$value): $label=$labels[$key] ?? (['q'=>'جستجو','available'=>'موجود','min'=>'از','max'=>'تا','category'=>'دسته'][$key] ?? ''); ?>
<a class="button outline" href="<?php echo esc_url(Storefront::url($base,array_diff_key($params,[$key=>1]))); ?>"><?php echo esc_html($label.' '.($choices[$key][$value] ?? Normalizer::fa($value))),Icons::get('x',14); ?></a><?php endforeach; ?><a href="<?php echo esc_url($base); ?>">حذف همه</a></div>
<?php endif; if (have_posts()): ?>
<div class="product-grid shop-product-grid<?php if ($list) echo ' as-list'; ?>">
<?php while (have_posts()) { the_post(); get_template_part('template-parts/catalog/product-card',null,['item'=>wc_get_product(get_the_ID())]); } ?>
</div>
<?php Storefront::pages($base,$params,max(1,(int)get_query_var('paged')),(int)$wp_query->max_num_pages);
else: get_template_part('template-parts/ui/empty-state',null,['url'=>$base,'label'=>'حذف فیلترها']); endif; ?>
<?php if ($category && $term->description): ?><section class="jaam-rich"><?php echo wp_kses_post(term_description($category)); ?></section><?php endif; ?>
</div></div></main><?php get_footer(); ?>
