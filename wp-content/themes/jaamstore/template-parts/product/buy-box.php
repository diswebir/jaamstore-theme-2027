<?php
declare(strict_types=1);

/**
 * Buy box (JS-P5-T24, plan 05/04 §2.1/§2.3).
 * Price/stock/button come only from the state machine array the
 * caller built (VariationStateService or the simple-product twin).
 * Inquiry never renders a price or a buy form — only the inquiry
 * call action. The form is the classic Woo fallback; JS submits
 * the phase-6 REST body (no price) and shares one pending state
 * with the sticky bar.
 *
 * @param array{product_id:int,type:string,state:array<string,mixed>,
 *   selection:array<string,string>,groups:list<array{key:string}>,
 *   seller_name:string,consult_phone:string,permalink:string,
 *   endpoint:string,state_endpoint:string,nonce:string,
 *   grouped_children:list<array{title:string,url:string,
 *     price_toman:?int,is_inquiry:bool,in_stock:bool}>,
 *   external_url:string} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_state = (array) ($args['state'] ?? []);
$jaam_status = (string) ($jaam_state['status'] ?? 'unavailable');
$jaam_product_id = (int) ($args['product_id'] ?? 0);
$jaam_phone = preg_replace('/[^0-9+]/', '', (string) ($args['consult_phone'] ?? ''));
$jaam_price_text = static function () use ($jaam_state, $jaam_status): void {
    if ('inquiry' === $jaam_status) {
        echo esc_html__('نیاز به استعلام قیمت', 'jaamstore');
        return;
    }
    $price = $jaam_state['price_toman'] ?? null;
    $min = $jaam_state['price_min'] ?? null;
    $max = $jaam_state['price_max'] ?? null;
    if (is_numeric($price) && (int) $price > 0) {
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $price, 'currency' => 'toman', 'state' => 'price']);
        return;
    }
    if (is_numeric($min) && (int) $min > 0 && is_numeric($max) && (int) $max > (int) $min) {
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $min, 'currency' => 'toman', 'state' => 'price']);
        echo ' ' . esc_html__('تا', 'jaamstore') . ' ';
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $max, 'currency' => 'toman', 'state' => 'price']);
        return;
    }
    if (is_numeric($min) && (int) $min > 0) {
        get_template_part('template-parts/ui/money', null,
            ['amount' => (int) $min, 'currency' => 'toman', 'state' => 'price']);
        return;
    }
    echo esc_html('unavailable' === $jaam_status
        ? __('ناموجود', 'jaamstore') : __('نیاز به استعلام قیمت', 'jaamstore'));
};
?>
<aside class="single-product__buy-box" data-jaam-buy-box
       aria-label="<?php echo esc_attr__('باکس خرید', 'jaamstore'); ?>">
    <p class="single-product__seller">
        <?php echo esc_html((string) ($args['seller_name'] ?? '')); ?>
        <?php echo \JaamStore\UI\Icons::get('badge-check', 18); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- registry SVG. ?>
    </p>
    <ul class="single-product__trust">
        <li><?php echo esc_html__('تضمین اصالت کالا', 'jaamstore'); ?></li>
        <li><?php echo esc_html__('ارسال سراسری', 'jaamstore'); ?></li>
        <?php if ('' !== $jaam_phone) : ?>
            <li><a href="<?php echo esc_url('tel:' . $jaam_phone); ?>">
                <?php echo esc_html__('تماس برای مشاوره خرید', 'jaamstore'); ?></a></li>
        <?php endif; ?>
    </ul>
    <p class="single-product__stock" data-jaam-stock>
        <?php echo esc_html('inquiry' === $jaam_status
            ? __('استعلامی', 'jaamstore')
            : (!empty($jaam_state['in_stock'])
                ? __('موجود', 'jaamstore') : __('ناموجود', 'jaamstore'))); ?>
    </p>
    <p class="single-product__price" data-jaam-price><?php $jaam_price_text(); ?></p>

    <?php if ('inquiry' === $jaam_status) : ?>
        <?php if ('' !== $jaam_phone) : ?>
            <a class="single-product__buy" href="<?php echo esc_url('tel:' . $jaam_phone); ?>">
                <?php echo esc_html__('استعلام از فروشگاه', 'jaamstore'); ?></a>
        <?php else : ?>
            <span class="single-product__buy" aria-disabled="true">
                <?php echo esc_html__('استعلام از فروشگاه', 'jaamstore'); ?></span>
        <?php endif; ?>
    <?php elseif ('grouped' === (string) ($args['type'] ?? '')) : ?>
        <ul class="single-product__grouped">
            <?php foreach ((array) ($args['grouped_children'] ?? []) as $jaam_child) : ?>
                <li>
                    <a href="<?php echo esc_url((string) $jaam_child['url']); ?>">
                        <?php echo esc_html((string) $jaam_child['title']); ?></a>
                    <?php if (!empty($jaam_child['is_inquiry'])
                        || !is_numeric($jaam_child['price_toman'] ?? null)) : ?>
                        <span><?php echo esc_html__('استعلام قیمت', 'jaamstore'); ?></span>
                    <?php else :
                        get_template_part('template-parts/ui/money', null, [
                            'amount' => (int) $jaam_child['price_toman'],
                            'currency' => 'toman', 'state' => 'price']);
                    endif; ?>
                    <?php if (empty($jaam_child['in_stock'])) : ?>
                        <span><?php echo esc_html__('ناموجود', 'jaamstore'); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php elseif ('external' === (string) ($args['type'] ?? '')
        && '' !== (string) ($args['external_url'] ?? '')) : ?>
        <a class="single-product__buy" rel="nofollow sponsored"
           href="<?php echo esc_url((string) $args['external_url']); ?>">
            <?php echo esc_html__('خرید از فروشگاه', 'jaamstore'); ?></a>
    <?php else : ?>
        <form data-jaam-buy-form method="post"
              action="<?php echo esc_url((string) ($args['permalink'] ?? '')); ?>"
              data-product-id="<?php echo esc_attr((string) $jaam_product_id); ?>"
              data-endpoint="<?php echo esc_url((string) ($args['endpoint'] ?? '')); ?>"
              data-state-endpoint="<?php echo esc_url((string) ($args['state_endpoint'] ?? '')); ?>"
              data-nonce="<?php echo esc_attr((string) ($args['nonce'] ?? '')); ?>">
            <input type="hidden" name="add-to-cart"
                   value="<?php echo esc_attr((string) $jaam_product_id); ?>">
            <input type="hidden" name="variation_id"
                   value="<?php echo esc_attr((string) ($jaam_state['variation_id'] ?? '')); ?>">
            <?php foreach ((array) ($args['groups'] ?? []) as $jaam_group) :
                $jaam_key = (string) $jaam_group['key']; ?>
                <input type="hidden" name="attribute_<?php echo esc_attr($jaam_key); ?>"
                       value="<?php echo esc_attr((string) (($args['selection'] ?? [])[$jaam_key] ?? '')); ?>">
            <?php endforeach; ?>
            <label class="single-product__qty">
                <?php echo esc_html__('تعداد', 'jaamstore'); ?>
                <?php $jaam_qty_min = max(1, (int) ($jaam_state['qty_min'] ?? 1));
                $jaam_qty_max = isset($jaam_state['qty_max'])
                    && (int) $jaam_state['qty_max'] > 0
                    ? (int) $jaam_state['qty_max'] : null; ?>
                <input type="number" name="quantity"
                       value="<?php echo esc_attr((string) $jaam_qty_min); ?>"
                       min="<?php echo esc_attr((string) $jaam_qty_min); ?>"
                       <?php echo null !== $jaam_qty_max
                           ? 'max="' . esc_attr((string) $jaam_qty_max) . '"' : ''; ?>
                       inputmode="numeric">
            </label>
            <button type="submit" class="single-product__buy" data-jaam-buy
                    data-state="<?php echo esc_attr($jaam_status); ?>"
                    <?php echo in_array($jaam_status, ['unavailable', 'invalid'], true)
                        ? 'disabled' : ''; ?>>
                <?php echo esc_html(!empty($jaam_state['can_buy'])
                    ? __('افزودن به سبد خرید', 'jaamstore')
                    : ('unavailable' === $jaam_status
                        ? __('ناموجود', 'jaamstore')
                        : __('انتخاب گزینه‌ها', 'jaamstore'))); ?>
            </button>
        </form>
    <?php endif; ?>
    <button type="button" class="single-product__compare"
            data-jaam-compare="<?php echo esc_attr((string) $jaam_product_id); ?>"
            aria-pressed="false">
        <?php echo esc_html__('افزودن به مقایسه', 'jaamstore'); ?>
    </button>
</aside>
