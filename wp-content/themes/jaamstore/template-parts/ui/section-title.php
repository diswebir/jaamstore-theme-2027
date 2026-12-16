<?php use JaamStore\UI\Icons; ?>
<div class="section-heading">
    <h2><?php echo Icons::get($args['icon'] ?? ''), esc_html($args['title'] ?? ''); ?></h2>
    <div class="section-actions">
        <?php if (($args['controls'] ?? null) instanceof Closure) $args['controls'](); ?>
        <?php if (!empty($args['url'])): ?>
            <a class="all-link" href="<?php echo esc_url($args['url']); ?>">
                <?php echo esc_html($args['label'] ?? 'مشاهده همه'), Icons::get('arrow-left', 18); ?>
            </a>
        <?php endif; ?>
    </div>
</div>
