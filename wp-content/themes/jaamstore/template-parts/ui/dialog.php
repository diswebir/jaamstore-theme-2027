<?php
use JaamStore\UI\Icons;
$dialogId = sanitize_html_class($args['id'] ?? 'jaam-modal', 'jaam-modal');
?>
<dialog class="modal <?php echo esc_attr($args['class'] ?? ''); ?>" id="<?php echo esc_attr($dialogId); ?>"
        aria-labelledby="<?php echo esc_attr($dialogId); ?>-title">
    <div class="modal-inside">
        <div class="modal-title">
            <h2 id="<?php echo esc_attr($dialogId); ?>-title"><?php echo esc_html($args['title'] ?? 'جزئیات'); ?></h2>
            <button type="button" class="icon-button" data-close aria-label="بستن پنجره">
                <?php echo Icons::get('x', 22); ?>
            </button>
        </div>
        <?php if (($args['render'] ?? null) instanceof Closure) $args['render'](); ?>
    </div>
</dialog>
