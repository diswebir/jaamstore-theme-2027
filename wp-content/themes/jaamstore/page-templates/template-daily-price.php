<?php
/* Template Name: لیست قیمت موبایل */
use JaamStore\{Bootstrap,Catalog\Storefront,Catalog\CollectionQuery,Catalog\ProductAdapter};
get_header();
$settings=Bootstrap::settings('shop');
$params=Storefront::params(true);
$base=get_permalink();
$page=max(1,absint($_GET['price_page'] ?? 1));
$scope=['min'=>1,'available'=>1,'category'=>$settings['category'] ?? 0];
$result=CollectionQuery::run($scope+$params,$page,(int)$settings['limit'],false);
$brands=CollectionQuery::run($scope,1,1)['facets']['brand'];
?>
<main class="wrap inner-page">
<?php get_template_part('template-parts/ui/crumbs'); get_template_part('template-parts/ui/page-head',null,['actions'=>static function(){ if ($phone=Storefront::phone()) echo '<a class="button outline" href="tel:',esc_attr($phone),'">استعلام تلفنی</a>'; }]); ?>
<div class="listing-layout daily"><div class="listing-main">
<?php if ($settings['banner']!==''): ?><div class="daily-banner"><p><?php echo esc_html($settings['banner']); ?></p></div><?php endif; ?>
<form class="daily-search" method="get"><?php Storefront::hidden($base,array_intersect_key($params,['sort'=>1])); ?>
<input class="input-search" type="search" name="q" placeholder="جستجوی مدل" aria-label="جستجوی مدل" value="<?php echo esc_attr($params['q'] ?? ''); ?>"><select class="daily-brand" name="brand" aria-label="برند"><option value="">همه برندها</option><?php foreach ($brands as $brand): ?><option <?php selected($params['brand'] ?? '', $brand); ?>><?php echo esc_html($brand); ?></option><?php endforeach; ?></select><button class="button yellow">جستجو</button></form>
<div class="results-toolbar"><?php get_template_part('template-parts/catalog/sort',null,compact('base','params')); ?></div>
<?php if ($result['ids']): _prime_post_caches($result['ids'],true,true); ?>
<div class="daily-list"><div class="daily-line daily-key"><b>مدل</b><b>حافظه و رم</b><b>قیمت ثبت‌شده</b><b>مقایسه</b></div>
<?php foreach ($result['ids'] as $id): $item=wc_get_product($id); if (!$item) continue; $d=ProductAdapter::read($item); if (!$d['canOrder']) continue; ?>
<div class="daily-line"><a href="<?php echo esc_url($d['url']); ?>"><img loading="lazy" alt="" src="<?php echo esc_url($d['image']); ?>"><?php echo esc_html($d['name']); ?></a><span><?php echo esc_html(ProductAdapter::automaticCaption($d) ?: $d['caption']); ?></span>
<?php get_template_part('template-parts/catalog/price',null,['data'=>$d,'item'=>$item]); get_template_part('template-parts/catalog/actions',null,['id'=>$id,'only'=>'compare']); ?></div>
<?php endforeach; ?></div>
<?php Storefront::pages($base,$params,$page,$result['pages'],'price_page'); else: get_template_part('template-parts/ui/empty-state',null,['url'=>$base,'label'=>'نمایش همه']); endif; ?>
</div></div></main><?php get_footer(); ?>
