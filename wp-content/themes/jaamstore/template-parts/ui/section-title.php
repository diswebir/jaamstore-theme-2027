<?php use JaamStore\UI\Icons; ?>
<div class="section-heading">
    <h2><?php echo Icons::get($args['icon'] ?? '', 24), esc_html($args['title'] ?? ''); ?></h2>
    <div class="section-actions">
        <?php if (($args['actions'] ?? null) instanceof Closure) { $args['actions'](); } ?>
        <?php if (!empty($args['url'])) : ?>
            <a class="all-link" href="<?php echo esc_url($args['url']); ?>">
                <?php echo esc_html($args['label'] ?? __('مشاهده همه','jaamstore')), Icons::get('arrow-left', 18); ?>
            </a>
        <?php endif; ?>
    </div>
</div>
