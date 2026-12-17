<?php
/* Template Name: همه دسته‌بندی‌ها */
use JaamStore\Catalog\{Normalizer,Storefront};
get_header(); ?>
<main class="wrap inner-page" id="main"><?php get_template_part('template-parts/ui/crumbs'); ?><h1><?php the_title(); ?></h1>
<div class="family-cards">
<?php
$terms=JaamStore\Navigation\MegaMenuResolver::categories();
$tree=[];
if(is_array($terms))foreach($terms as $term)$tree[$term->parent][]=$term;
foreach($tree[0]??[] as $root):
if(!$root->count && $root->term_id===(int)get_option('default_product_cat'))continue;
$image=Storefront::art($root->term_id); ?>
<section class="family-card"><a class="family-heading" href="<?php echo esc_url(get_term_link($root)); ?>"><div><h2><?php echo esc_html($root->name); ?></h2><span><?php esc_html_e( 'مشاهده', 'jaamstore' ); ?> <?php echo Normalizer::fa((string)$root->count); ?> <?php esc_html_e( 'محصول', 'jaamstore' ); ?></span></div><?php if($image): ?><img src="<?php echo esc_url($image); ?>" alt=""><?php endif; ?></a>
<div class="family-links"><?php foreach($tree[$root->term_id]??[] as $child): ?><a href="<?php echo esc_url(get_term_link($child)); ?>"><?php echo esc_html($child->name); ?><small><?php echo $child->count?Normalizer::fa((string)$child->count):esc_html__( 'بدون محصول', 'jaamstore' ); ?></small></a><?php endforeach; ?></div></section>
<?php endforeach; ?></div></main><?php get_footer(); ?>
