<?php
declare(strict_types=1);

/**
 * Mobile sticky buy bar (JS-P5-T25, plan 05/04 §2.3).
 * Mirrors the buy-box state; variation-picker.js updates price and
 * button in both places from the one state machine, sticky-buy.js
 * toggles visibility, ui/bars.js owns stacking (data-jaam-bar).
 * Inquiry shows the inquiry action, never a buy button.
 *
 * @param array{state:array<string,mixed>,consult_phone:string} $args
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_state = (array) ($args['state'] ?? []);
$jaam_status = (string) ($jaam_state['status'] ?? 'unavailable');
$jaam_phone = preg_replace('/[^0-9+]/', '', (string) ($args['consult_phone'] ?? ''));
$jaam_price = $jaam_state['price_toman'] ?? null;
$jaam_min = $jaam_state['price_min'] ?? null;
$jaam_max = $jaam_state['price_max'] ?? null;
?>
<div class="single-product__sticky" data-jaam-sticky-buy data-jaam-bar="sticky-buy" hidden>
    <p class="single-product__price" data-jaam-price>
        <?php if ('inquiry' === $jaam_status) :
            echo esc_html__('نیاز به استعلام قیمت', 'jaamstore');
        elseif (is_numeric($jaam_price) && (int) $jaam_price > 0) :
            get_template_part('template-parts/ui/money', null,
                ['amount' => (int) $jaam_price, 'currency' => 'toman', 'state' => 'price']);
        elseif (is_numeric($jaam_min) && (int) $jaam_min > 0
            && is_numeric($jaam_max) && (int) $jaam_max > (int) $jaam_min) :
            get_template_part('template-parts/ui/money', null,
                ['amount' => (int) $jaam_min, 'currency' => 'toman', 'state' => 'price']);
            echo ' ' . esc_html__('تا', 'jaamstore') . ' ';
            get_template_part('template-parts/ui/money', null,
                ['amount' => (int) $jaam_max, 'currency' => 'toman', 'state' => 'price']);
        elseif (is_numeric($jaam_min) && (int) $jaam_min > 0) :
            get_template_part('template-parts/ui/money', null,
                ['amount' => (int) $jaam_min, 'currency' => 'toman', 'state' => 'price']);
        else :
            echo esc_html('unavailable' === $jaam_status
                ? __('ناموجود', 'jaamstore') : __('نیاز به استعلام قیمت', 'jaamstore'));
        endif; ?>
    </p>
    <?php if ('inquiry' === $jaam_status && '' !== $jaam_phone) : ?>
        <a class="single-product__buy" href="<?php echo esc_url('tel:' . $jaam_phone); ?>">
            <?php echo esc_html__('استعلام از فروشگاه', 'jaamstore'); ?></a>
    <?php elseif ('inquiry' !== $jaam_status) : ?>
        <button type="button" class="single-product__buy" data-jaam-buy
                data-state="<?php echo esc_attr($jaam_status); ?>"
                <?php echo in_array($jaam_status, ['unavailable', 'invalid'], true)
                    ? 'disabled' : ''; ?>>
            <?php echo esc_html(!empty($jaam_state['can_buy'])
                ? __('افزودن به سبد خرید', 'jaamstore')
                : ('unavailable' === $jaam_status
                    ? __('ناموجود', 'jaamstore')
                    : __('انتخاب گزینه‌ها', 'jaamstore'))); ?>
        </button>
    <?php endif; ?>
</div>
