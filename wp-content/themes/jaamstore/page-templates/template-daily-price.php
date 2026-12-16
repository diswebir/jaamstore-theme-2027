<?php
/* Template Name: لیست قیمت موبایل */
use JaamStore\Catalog\{CollectionQuery,Storefront as Shop};
use JaamStore\Navigation\Shell;
get_header();
$options=jaam_settings('shop');
$data=CollectionQuery::run(['available'=>'1','category'=>$options['daily_category']?:'','q'=>Shop::input('q'),'sort'=>Shop::input('sort'),'brand'=>Shop::input('brand'),'page'=>Shop::input('pg')],$options['daily_count']); ?>
<main class="wrap inner-page" id="main"><?php get_template_part('template-parts/ui/crumbs'); ?>
<div class="section-heading"><h1><?php the_title(); ?></h1><?php Shell::support(true); ?></div>
<?php if($options['daily_banner']): ?><div class="daily-banner"><p><?php echo esc_html($options['daily_banner']); ?></p></div><?php endif; ?>
<section class="daily"><form class="results-toolbar" action="<?php echo esc_url(get_permalink()); ?>">
<?php if(!get_option('permalink_structure')) echo '<input type="hidden" name="page_id" value="'.get_queried_object_id().'">'; ?>
<input class="input-search" name="q" placeholder="جستجوی مدل" value="<?php echo esc_attr(Shop::input('q')); ?>">
<select class="daily-brand" name="brand" aria-label="برند"><option value="">همه برندها</option><?php foreach($data['brands'] as $brand): ?><option <?php selected(Shop::input('brand'),$brand); ?>><?php echo esc_html($brand); ?></option><?php endforeach; ?></select>
<button class="button yellow" name="sort" value="<?php echo esc_attr(Shop::input('sort')?:'default'); ?>">جستجو</button><?php get_template_part('template-parts/catalog/sort'); ?></form>
<div class="daily-list"><div class="daily-line daily-key"><b>مدل</b><b>حافظه و رم</b><b>قیمت (تومان)</b><b>مقایسه</b></div>
<?php foreach($data['products'] as $row): ?><div class="daily-line"><a href="<?php echo esc_url($row['url']); ?>"><img loading="lazy" src="<?php echo esc_url($row['image']); ?>" alt=""><?php echo esc_html($row['title']); ?></a><span><?php echo esc_html($row['caption']); ?></span><?php Shop::money($row); Shop::actions($row,true); ?></div><?php endforeach; ?></div>
<?php if(!$data['products'])get_template_part('template-parts/ui/empty-state');Shop::pagination($data['page'],$data['pages'],'pg'); ?></section></main><?php get_footer(); ?>
