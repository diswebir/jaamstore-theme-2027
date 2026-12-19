<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\Store\Rest;
use JaamStore\Store\Session;
use JaamStore\UI\Icons;
use JaamStore\UI\Money;
$checkout = !empty($args['checkout']);
$state = Session::read();
$total = 0;
$count = 0;
$lines = [];
foreach ($state['cart'] as $entry) {
    $product = Rest::product((int) ($entry['id'] ?? 0));
    if ($product === null) {
        continue;
    }
    $quantity = max(1, min(20, (int) ($entry['quantity'] ?? 1)));
    $total += $product['price'] * $quantity;
    $count += $quantity;
    $lines[] = ['product' => $product, 'quantity' => $quantity];
}
?>
<aside class="summary-wrap" data-summary data-checkout="<?php echo $checkout ? '1' : '0'; ?>">
    <div class="summary-box">
        <h2>خلاصه سفارش</h2>
        <?php if ($checkout): ?>
            <div data-previews>
                <?php foreach ($lines as $line): ?>
                    <div class="order-preview" data-preview="<?php echo (int) $line['product']['id']; ?>">
                        <img src="<?php echo esc_url($line['product']['image']); ?>" alt="" width="46" height="46" loading="lazy">
                        <div>
                            <b><?php echo esc_html($line['product']['name']); ?></b>
                            <p><?php echo esc_html(Normalizer::fa((string) $line['quantity']) . ' عدد ـ ' . $line['product']['caption']); ?></p>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
        <div class="cost-line">
            <span>تعداد کالاها</span>
            <b data-summary-count><?php echo esc_html(Normalizer::fa((string) $count) . ' عدد'); ?></b>
        </div>
        <div class="cost-line">
            <span>هزینه ارسال</span>
            <b>پس از هماهنگی</b>
        </div>
        <div class="cost-line total-line">
            <span>جمع تقریبی</span>
            <span class="money"><b data-summary-total><?php echo Money::html($total, 'toman'); ?></b></span>
        </div>
        <p>
            <?php echo Icons::get('info', 17); ?>
            به دلیل تغییرات قیمت و موجودی، مبلغ نهایی پس از استعلام مشخص می‌شود.
        </p>
        <?php if ($checkout): ?>
            <button type="submit" form="order" class="button yellow" data-order-submit>
                ثبت درخواست سفارش <?php echo Icons::get('arrow-left', 19); ?>
            </button>
            <a class="back-cart" href="<?php echo esc_url(jaam_page_url('cart')); ?>">
                <?php echo Icons::get('arrow-right', 16); ?>
                بازگشت به سبد خرید
            </a>
        <?php else: ?>
            <a class="button yellow" href="<?php echo esc_url(jaam_page_url('checkout')); ?>">
                ادامه و ثبت درخواست <?php echo Icons::get('arrow-left', 19); ?>
            </a>
        <?php endif; ?>
    </div>
    <?php get_template_part('template-parts/orders/support'); ?>
</aside>
