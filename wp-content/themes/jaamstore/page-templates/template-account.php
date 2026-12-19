<?php
/* Template Name: حساب کاربری */
use JaamStore\Catalog\Normalizer;
use JaamStore\Store\Orders;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
use JaamStore\UI\Jalali;
use JaamStore\UI\Money;
get_header();
$state = Session::read();
$counts = [
    'favorites' => count($state['favorites']),
    'compare' => count($state['compare']),
    'cart' => 0,
];
foreach ($state['cart'] as $entry) {
    $counts['cart'] += max(1, min(20, (int) ($entry['quantity'] ?? 1)));
}
$cards = [
    ['title' => 'علاقه‌مندی‌ها', 'url' => jaam_page_url('wishlist'), 'icon' => 'heart', 'detail' => Normalizer::fa((string) $counts['favorites']) . ' محصول', 'key' => 'favorites'],
    ['title' => 'لیست مقایسه', 'url' => jaam_page_url('compare'), 'icon' => 'chevrons-left-right', 'detail' => Normalizer::fa((string) $counts['compare']) . ' محصول', 'key' => 'compare'],
    ['title' => 'سبد خرید', 'url' => jaam_page_url('cart'), 'icon' => 'shopping-cart', 'detail' => Normalizer::fa((string) $counts['cart']) . ' کالا', 'key' => 'cart'],
    ['title' => 'پیگیری سفارش', 'url' => jaam_page_url('tracing'), 'icon' => 'package-check', 'detail' => 'با کد پیگیری', 'key' => ''],
];
$history = [];
if (is_user_logged_in() && function_exists('wc_get_orders')) {
    $ids = wc_get_orders([
        'customer_id' => get_current_user_id(),
        'limit' => 10,
        'return' => 'ids',
        'orderby' => 'date',
        'order' => 'DESC',
    ]);
    foreach ((array) $ids as $id) {
        $order = wc_get_order((int) $id);
        if ($order && $order->get_status() !== 'trash') {
            $history[] = Orders::present($order);
        }
    }
}
?>
<main class="wrap inner-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => ['حساب کاربری']]); ?>
    <div class="account-area">
        <div class="account-intro">
            <span><?php echo Icons::get('user-round', 30); ?></span>
            <div>
                <h1>حساب کاربری</h1>
                <p>انتخاب‌ها و درخواست‌های شما در این مرورگر</p>
            </div>
        </div>
        <div class="account-cards">
            <?php foreach ($cards as $card): ?>
                <a href="<?php echo esc_url($card['url']); ?>">
                    <?php echo Icons::get($card['icon']); ?>
                    <div>
                        <h2><?php echo esc_html($card['title']); ?></h2>
                        <p<?php echo $card['key'] !== '' ? ' data-detail="' . esc_attr($card['key']) . '"' : ''; ?>><?php echo esc_html($card['detail']); ?></p>
                    </div>
                    <?php echo Icons::get('chevron-left', 20); ?>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($history): ?>
            <div class="account-orders" data-order-history>
                <h2>آخرین سفارش‌ها</h2>
                <?php foreach ($history as $row): ?>
                    <div class="order-row">
                        <b class="order-code" dir="ltr"><?php echo esc_html($row['code']); ?></b>
                        <span class="order-date"><?php echo esc_html($row['created'] ? Jalali::date($row['created']) : '—'); ?></span>
                        <span class="money"><b><?php echo Money::html($row['total_toman'], 'toman'); ?></b></span>
                        <span class="order-status"><?php echo esc_html($row['label']); ?></span>
                        <a class="text-action" href="<?php echo esc_url(jaam_page_url('tracing') . '?code=' . rawurlencode($row['code'])); ?>">
                            پیگیری <?php echo Icons::get('arrow-left', 16); ?>
                        </a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <?php if (is_user_logged_in()): ?>
            <a class="account-external" href="<?php echo esc_url(wp_logout_url(jaam_page_url('my_account'))); ?>">
                خروج از حساب <?php echo Icons::get('arrow-left', 17); ?>
            </a>
        <?php else: ?>
            <a class="account-external" href="<?php echo esc_url(wp_login_url(jaam_page_url('my_account'))); ?>">
                ورود یا ثبت‌نام در حساب فروشگاه <?php echo Icons::get('external-link', 17); ?>
            </a>
        <?php endif; ?>
        <?php get_template_part('template-parts/orders/support'); ?>
    </div>
</main>
<?php get_footer(); ?>
