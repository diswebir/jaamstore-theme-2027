<dialog aria-label="<?php echo esc_attr(
    $args['title'] ?? 'جزئیات',
); ?>" class="modal" id="<?php echo esc_attr(
    $args['id'] ?? 'jaam-modal',
); ?>"><div class="modal-inside"><button data-close aria-label="بستن">×</button><?php if (
    is_callable($args['render'] ?? null)
) {
    $args['render']();
} ?></div></dialog>
<?php if (empty($args['id'])): ?><div id="jaam-toast" class="toast" role="status" hidden></div><?php endif; ?>
