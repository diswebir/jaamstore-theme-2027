<?php
use JaamStore\Navigation\{MegaMenuResolver as Nav,Shell};
use JaamStore\UI\Icons;
?>
<dialog class="modal phone-drawer" id="phone-menu" aria-labelledby="phone-title"><div class="modal-inside">
<div class="modal-title"><h2 id="phone-title">منوی <?php echo esc_html(jaam_settings('brand')['name'] ?: get_bloginfo('name')); ?></h2><button data-modal-close aria-label="بستن"><?php echo Icons::get('x'); ?></button></div>
<div class="drawer-body"><div class="drawer-shortcuts"><?php Shell::menu('mobile_shortcuts'); ?></div>
<?php foreach ($args['groups'] as $group): ?>
<div class="drawer-group"><button aria-expanded="false"><?php echo Icons::get($group['icon']),esc_html($group['title']),Icons::get('chevron-down'); ?></button>
<div class="drawer-child" hidden><a href="<?php echo esc_url($group['url']); ?>">مشاهده همه <?php echo esc_html($group['title']); ?></a>
<?php get_template_part('template-parts/navigation/columns',null,$group); ?></div></div>
<?php endforeach; ?>
<h3>خدمات مشتریان</h3><div class="drawer-services"><?php Shell::menu('footer_service',[],true); ?></div>
<?php Shell::support(true); ?></div></div></dialog>
<nav class="mobile-bottom">
<?php foreach (['home'=>['home','خانه'],'categories'=>['layout-grid','دسته‌بندی'],'compare'=>['arrow-right-left','مقایسه'],'cart'=>['shopping-cart','سبد خرید'],'my_account'=>['user-round','حساب من']] as $key=>[$icon,$title]):
$active=match($key){'home'=>is_front_page(),'categories'=>is_tax('product_cat') || is_post_type_archive('product'),default=>false};
$url=$key==='home'?home_url('/'):Nav::route($key);
$active=$active || ($key!=='home' && is_page() && get_permalink(get_queried_object_id())===$url);
$button=$key==='categories';
echo $button?'<button data-modal-open="phone-menu"':'<a href="'.esc_url($url).'"';
echo $active?' aria-current="page">':'>'; ?>
<span><?php echo Icons::get($icon); if (in_array($key,['compare','cart'],true)) echo Shell::badge($key); ?></span><?php echo esc_html($title),$button?'</button>':'</a>'; endforeach; ?>
</nav>
