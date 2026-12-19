<?php use JaamStore\UI\Icons; ?>
<div class="empty-state">
    <div class="empty-symbol"><?php echo Icons::get($args['icon'] ?? 'search-x', 32); ?></div>
    <h2><?php echo esc_html($args['title'] ?? 'نتیجه‌ای یافت نشد'); ?></h2>
    <?php if (!empty($args['description'])): ?><p><?php echo esc_html($args['description']); ?></p><?php endif; ?>
    <?php if (($args['actions'] ?? null) instanceof Closure): ?>
        <?php $args['actions'](); ?>
    <?php elseif ($args['url'] ?? true): ?>
        <a class="button yellow" href="<?php echo esc_url($args['url'] ?? home_url('/')); ?>">
            <?php echo esc_html($args['label'] ?? 'بازگشت به خانه'), Icons::get('arrow-left', 18); ?>
        </a>
    <?php endif; ?>
</div>
