<?php
/* Template Name: سبد خرید */
use JaamStore\Catalog\CollectionQuery;
use JaamStore\Catalog\Normalizer;
use JaamStore\Store\Rest;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
use JaamStore\UI\Money;
get_header();
$state = Session::read();
$lines = [];
foreach ($state['cart'] as $entry) {
    $product = Rest::product((int) ($entry['id'] ?? 0));
    if ($product === null) {
        continue;
    }
    $lines[] = ['product' => $product, 'quantity' => max(1, min(20, (int) ($entry['quantity'] ?? 1)))];
}
$shop = function_exists('wc_get_shop_url') ? wc_get_shop_url() : home_url('/');
$suggestions = CollectionQuery::run([], 1, 8, false);
?>
<main class="wrap inner-page order-page">
    <?php get_template_part('template-parts/ui/crumbs', null, ['items' => ['سبد خرید']]); ?>
    <?php if ($lines): ?>
        <?php get_template_part('template-parts/orders/steps', null, ['step' => 0]); ?>
    <?php endif; ?>
    <?php get_template_part('template-parts/ui/page-head', null, [
        'title' => 'سبد خرید شما',
        'actions' => $lines ? static function () use ($shop): void {
            echo '<a class="text-action" href="', esc_url($shop), '">ادامه خرید ', Icons::get('arrow-left', 17), '</a>';
        } : null,
    ]); ?>
    <?php if ($lines): ?>
        <div class="order-layout">
            <div class="cart-items" data-cart-items>
                <?php foreach ($lines as $line): $p = $line['product']; $quantity = $line['quantity']; ?>
                    <article class="cart-item" data-cart-item="<?php echo (int) $p['id']; ?>">
                        <a class="cart-thumb" href="<?php echo esc_url($p['url']); ?>">
                            <img src="<?php echo esc_url($p['image']); ?>" data-jaam-fallback="<?php echo esc_url($p['fallback']); ?>" alt="" width="120" height="126" loading="lazy">
                        </a>
                        <div class="cart-description">
                            <a href="<?php echo esc_url($p['url']); ?>"><?php echo esc_html($p['name']); ?></a>
                            <p><?php echo esc_html($p['caption']); ?></p>
                        </div>
                        <div class="cart-actions">
                            <button type="button" class="icon-button" data-store="favorites" data-id="<?php echo (int) $p['id']; ?>" aria-pressed="false" aria-label="افزودن به علاقه‌مندی‌ها" title="علاقه‌مندی">
                                <?php echo Icons::get('heart', 19); ?>
                            </button>
                            <button type="button" class="icon-button delete-item" data-cart-remove="<?php echo (int) $p['id']; ?>" title="حذف از سبد" aria-label="حذف از سبد">
                                <?php echo Icons::get('trash-2', 19); ?>
                            </button>
                        </div>
                        <div class="quantity">
                            <button type="button" data-qty="1" aria-label="افزایش تعداد"<?php echo $quantity >= 20 ? ' disabled' : ''; ?>><?php echo Icons::get('plus', 17); ?></button>
                            <b data-qty-value><?php echo esc_html(Normalizer::fa((string) $quantity)); ?></b>
                            <button type="button" data-qty="-1" aria-label="کاهش تعداد"<?php echo $quantity <= 1 ? ' disabled' : ''; ?>><?php echo Icons::get('minus', 17); ?></button>
                        </div>
                        <span class="money"><b><?php echo Money::html($p['price'] * $quantity, 'toman'); ?></b></span>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php get_template_part('template-parts/orders/summary'); ?>
        </div>
    <?php else: ?>
        <?php get_template_part('template-parts/ui/empty-state', null, [
            'icon' => 'shopping-cart',
            'title' => 'سبد خرید شما خالی است',
            'description' => 'برای ثبت درخواست، ابتدا محصولی به سبد اضافه کنید.',
            'url' => $shop,
            'label' => 'مشاهده محصولات',
        ]); ?>
        <?php if ($suggestions['ids']): _prime_post_caches($suggestions['ids'], true, true); ?>
        <?php
        $items = [];
        foreach ($suggestions['ids'] as $id) {
            $item = function_exists('wc_get_product') ? wc_get_product((int) $id) : false;
            if ($item) {
                $items[] = $item;
            }
        }
        if ($items) {
            get_template_part('template-parts/catalog/product-rail', null, [
                'items' => $items,
                'settings' => ['title' => 'محصولات پیشنهادی', 'icon' => 'sparkles'],
            ]);
        }
        ?>
        <?php endif; ?>
    <?php endif; ?>
</main>
<?php get_footer(); ?>
