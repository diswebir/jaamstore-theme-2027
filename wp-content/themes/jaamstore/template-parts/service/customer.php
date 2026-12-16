<?php
use JaamStore\Commerce\Orders;
use JaamStore\Navigation\MegaMenuResolver as Nav;
use JaamStore\UI\Icons;
$page=$args['page'];
$config=jaam_settings('orders');
get_header(); ?>
<main class="wrap inner-page order-page" id="main">
<?php get_template_part('template-parts/ui/crumbs'); ?>
<h1><?php the_title(); ?></h1>
<?php if(!function_exists('WC')): ?>
<p>فروشگاه در دسترس نیست.</p>
<?php elseif($page==='account'): ?>
<section class="account-area"><div class="account-cards">
<?php foreach(['wishlist'=>['heart','علاقه‌مندی‌ها'],'compare'=>['arrow-right-left','مقایسه'],'cart'=>['shopping-cart','سبد خرید'],'tracing'=>['package-check','پیگیری سفارش']] as $key=>[$icon,$title]): ?>
<a href="<?php echo esc_url(Nav::route($key)); ?>"><?php echo Icons::get($icon); ?><strong><?php echo esc_html($title); ?></strong><i hidden data-count="<?php echo esc_attr($key); ?>"></i></a>
<?php endforeach; ?></div>
<?php if(is_user_logged_in()&&!is_wc_endpoint_url()): ?>
<h2>سفارش‌های من</h2>
<?php $history=wc_get_orders(['customer_id'=>get_current_user_id(),'limit'=>20,'page'=>max(1,(int)JaamStore\Catalog\Storefront::input('history')),'paginate'=>true]);
foreach($history->orders as $order): $summary=Orders::summary($order); ?>
<a class="cost-line" href="<?php echo esc_url($order->get_view_order_url()); ?>"><bdi dir="ltr"><?php echo esc_html($summary['code']); ?></bdi><span><?php echo esc_html($summary['status']); ?></span></a>
<?php endforeach; JaamStore\Catalog\Storefront::pagination(max(1,(int)JaamStore\Catalog\Storefront::input('history')),$history->max_num_pages,'history'); endif; ?>
<?php echo do_shortcode('[woocommerce_my_account]'); ?></section>
<?php elseif($page==='tracing'): ?>
<section class="tracking-area"><p><?php echo esc_html($config['tracking']); ?></p>
<form class="form-panel" id="tracking"><label>کد پیگیری یا شماره سفارش<input required name="code" dir="ltr" maxlength="32"></label>
<label>موبایل<input required name="mobile" type="tel" dir="ltr" maxlength="13"></label><button class="button yellow">پیگیری سفارش</button></form>
<div class="tracking-result" aria-live="polite"></div></section>
<?php else: ?>
<ol class="order-steps"><?php foreach(['سبد خرید','مشخصات تحویل','ثبت درخواست'] as $i=>$label): ?><li <?php if($i===($page==='cart'?0:1))echo 'aria-current="step"'; ?>><span><?php echo JaamStore\Catalog\Normalizer::fa((string)($i+1)); ?></span><?php echo esc_html($label); ?></li><?php endforeach; ?></ol>
<?php if($page==='checkout'&&($config['mode']==='online'||is_wc_endpoint_url())): ?>
<?php echo do_shortcode('[woocommerce_checkout]'); ?>
<?php else: woocommerce_output_all_notices(); ?>
<?php if($page==='cart'): ?>
<div data-empty-cart hidden role="status">
    <?php get_template_part('template-parts/ui/empty-state',null,[
        'icon'=>'shopping-cart','title'=>'سبد خرید خالی است','description'=>'برای افزودن کالا به فروشگاه بروید.',
        'label'=>'مشاهده فروشگاه','url'=>Nav::route('shop'),
    ]); ?>
</div>
<?php endif; ?>
<div class="order-layout" data-order-page="<?php echo esc_attr($page); ?>">
<?php if($page==='cart'): ?><section class="cart-items" aria-live="polite"></section>
<?php else: ?>
<form id="inquiry" class="form-panel"><h2>مشخصات تحویل</h2>
<label>نام و نام خانوادگی<input required autocomplete="name" minlength="3" maxlength="100" name="name"></label>
<label>شماره موبایل<input required type="tel" autocomplete="tel" dir="ltr" name="mobile" maxlength="13"></label>
<label>نشانی کامل<textarea required autocomplete="street-address" name="address" minlength="10" maxlength="500"></textarea></label>
<button class="button yellow" disabled>ثبت درخواست سفارش</button></form>
<?php endif; ?>
<aside class="summary-wrap"><div class="summary-box"><h2>خلاصه سفارش</h2><div data-total></div><p><?php echo esc_html($config['shipping']); ?></p><p><?php echo esc_html($config['guide']); ?></p>
<?php if($page==='cart'): ?><a hidden class="button yellow" data-next href="<?php echo esc_url(Nav::route('checkout')); ?>">ادامه خرید و تسویه</a>
<?php else: ?><a class="back-cart" href="<?php echo esc_url(Nav::route('cart')); ?>">بازگشت به سبد خرید</a><?php endif; ?></div></aside></div>
<div class="success-box" hidden><h2><?php echo esc_html($config['success']); ?></h2><div class="code-box"><bdi dir="ltr"></bdi><button>کپی کد پیگیری</button></div><a href="<?php echo esc_url(Nav::route('tracing')); ?>">پیگیری سفارش</a></div>
<?php endif; endif; ?></main><?php get_footer(); ?>
