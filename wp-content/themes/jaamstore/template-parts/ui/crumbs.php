<?php
use JaamStore\UI\{Breadcrumbs, Icons};
$trail = Breadcrumbs::trail($args['term'] ?? get_queried_object(), $args['title'] ?? '');
?>
<nav class="crumbs" aria-label="مسیر صفحه">
    <?php foreach ($trail as $index => [$label, $url]): ?>
        <?php if ($index): ?><span><?php echo Icons::get('chevron-left', 14); ?><?php endif; ?>
        <?php if ($index === array_key_last($trail)): ?>
            <span aria-current="page"><?php echo esc_html($label); ?></span>
        <?php else: ?>
            <a href="<?php echo esc_url($url); ?>"><?php echo esc_html($label); ?></a>
        <?php endif; ?>
        <?php if ($index): ?></span><?php endif; ?>
    <?php endforeach; ?>
</nav>
