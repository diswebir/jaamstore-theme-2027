<?php
declare(strict_types=1);
/**
 * View order (JS-P6-T20): Woo verifies ownership before this
 * template; non-owner gets uniform not-found upstream (IDOR).
 * @version 10.6.0
 * @package JaamStore
 */
defined('ABSPATH') || exit;
$notes = $order->get_customer_order_notes();
?>
<p>سفارش <mark class="order-number">
    <?php echo esc_html($order->get_order_number()); ?></mark>
    در <mark class="order-date">
    <?php echo esc_html(wc_format_datetime($order->get_date_created())); ?></mark>
    ثبت شده و وضعیت آن <mark class="order-status">
    <?php echo esc_html(class_exists('JaamStoreCore\\Orders\\OrderStatusRegistrar')
            ? \JaamStoreCore\Orders\OrderStatusRegistrar::label(
                (string) $order->get_status())
            : (string) $order->get_status()); ?></mark>
    است.</p>
<?php if ($notes) : ?>
<h2>یادداشت‌های سفارش</h2>
<ol class="commentlist notes">
    <?php foreach ($notes as $note) : ?>
    <li><div class="comment-text">
        <p class="meta"><?php echo esc_html(wc_format_datetime($note->comment_date)); ?></p>
        <div class="description"><?php echo wp_kses_post(
            wpautop(wptexturize($note->comment_content))); ?></div>
    </div></li>
    <?php endforeach; ?>
</ol>
<?php endif; ?>
<?php do_action('woocommerce_view_order', $order_id); ?>
