<?php
declare(strict_types=1);

/**
 * Related rail (JS-P5-T26, plan 05/04 §2.4): max 8 same-category
 * in-stock products, no self, no duplicates; fewer than 1 removes
 * the rail. Cards are the doc-02 product card (builder B) fed by
 * ProductCardDTO — inquiry cards show the inquiry label, never a
 * price, and there is no second card markup here (phase 5 E).
 *
 * @param array{items:list<array<string,mixed>>} $args DTO cards
 * @package JaamStore
 */

if (!defined('ABSPATH')) {
    exit;
}
$jaam_seen = [];
$jaam_items = [];
foreach ((array) ($args['items'] ?? []) as $jaam_item) {
    $jaam_id = is_array($jaam_item) ? (int) ($jaam_item['id'] ?? 0) : 0;
    if ($jaam_id <= 0 || isset($jaam_seen[$jaam_id])) {
        continue;
    }
    $jaam_seen[$jaam_id] = true;
    $jaam_items[] = $jaam_item;
    if (count($jaam_items) >= 8) {
        break;
    }
}
if ([] === $jaam_items) {
    return;
}
?>
<section class="single-product__related-wrap" aria-labelledby="jaam-related-title">
    <h2 id="jaam-related-title"><?php echo esc_html__('محصولات مشابه', 'jaamstore'); ?></h2>
    <div class="single-product__related">
        <?php foreach ($jaam_items as $jaam_card) :
            get_template_part('template-parts/catalog/product-card', null, [
                'card' => $jaam_card, 'heading_level' => 3,
                'cart_url' => function_exists('wc_get_cart_url')
                    ? (string) wc_get_cart_url() : '',
            ]);
        endforeach; ?>
    </div>
</section>
