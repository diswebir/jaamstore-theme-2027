<?php
use JaamStore\Catalog\Normalizer;
use JaamStore\Catalog\Storefront;
use JaamStore\UI\Icons;
$raw = Storefront::phone();
if ($raw === '') {
    return;
}
$label = Normalizer::fa(preg_replace('/^(\d{4})(\d{3})(\d+)$/', '$1 $2 $3', ltrim($raw, '+')) ?? $raw);
?>
<a class="support-link" href="tel:<?php echo esc_attr($raw); ?>">
    <?php echo Icons::get('headset', 21); ?>
    <span>مشاوره خرید</span>
    <b dir="ltr"><?php echo esc_html($label); ?></b>
</a>
